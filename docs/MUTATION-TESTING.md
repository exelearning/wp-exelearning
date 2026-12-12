# Mutation testing

[Infection](https://infection.github.io/) changes the plugin's PHP in small
ways (a `<` becomes `<=`, a condition is negated, a call is removed) and runs
the tests that cover each change. A *mutant* that makes a test fail is
**killed**; one that leaves every test green has **escaped**. Line coverage says
the code ran; mutation testing says whether a test would notice if it broke.

## Running it

```sh
npx wp-env start --xdebug=coverage   # once, as for make test-coverage
make test-mutation                   # the whole scope
make test-mutation ARGS=includes/class-content-proxy.php
```

`ARGS` takes source paths and Infection options. The first run downloads the
pinned Infection PHAR into `vendor/`; every run checks its SHA-256. Infection
is not a Composer dependency: it needs PHP 8.3, and the dev dependencies must
still install on the plugin's PHP 8.0 minimum. Infection itself runs inside
wp-env's `tests-cli` container (PHP 8.3, Xdebug).

The WordPress test bootstrap reinstalls the test site in every PHPUnit
process, and Infection starts one per mutant. `make test-mutation` installs it
once, then runs Infection with `WP_TESTS_SKIP_INSTALL=1`; each test still rolls
the database back. In alternating runs over the same 217 mutants, that halved
the time spent on mutants (251 s to 119 s, and 564 s to 273 s). The results
matched, except that the slower run without it hit 14 timeouts under load.

Reports go to `artifacts/mutation/`: `infection.html` (diffs, per file),
`infection.log`, `infection.json`, `summary.json` and `per-mutator.md`.

## Scope and configuration

`infection.json5` mutates `includes/`, `admin/` and `public/`, without the
templates under `views/` and `class-cli-command.php` (WP-CLI only, as in the
coverage exclusions). The main plugin file and `uninstall.php` are outside
these directories on purpose.

- **One thread.** The WordPress test suite runs against one database, and every
  test rolls it back. Parallel PHPUnit processes would interfere, so `threads`
  is 1.
- **Covering tests only.** `--only-covering-test-cases` runs, for each mutant,
  only the test methods whose coverage includes the mutated line.
- **Timeouts are escapes.** `timeoutsAsEscaped` keeps a mutant that only ran out
  of time visible, instead of counting it as detected.

## CI

`.github/workflows/mutation.yml` starts wp-env with Xdebug, like the coverage
job in `ci.yml`, and builds the runtime translations (MO, PHP and JS JSON)
first, because some tests load them and they are not committed.

A first, light job reads the diff before anything is installed:

- **Pull requests** that change PHP under `includes/`, `admin/` or `public/`
  mutate the changed files, with the exclusions of `infection.json5`. wp-env's
  container has no git, so Infection's own `--git-diff-*` options can't run
  there; the runner lists the files instead, and accepts only plain relative
  paths. A pull request that changes neither mutable code nor the mutation
  tooling skips the job.
- **Smoke check.** When a pull request changes the tooling (`infection.json5`,
  `phpunit.xml.dist`, `tests/bootstrap.php`, the mutation target of the
  `Makefile` or the workflow), and on every manual run, a `--noop` run over
  `includes/class-filesystem.php` must run every mutant and detect none
  (timeouts allowed, as they depend on the runner), and a real run of the same
  file must kill some.
- **Manual dispatch** mutates the whole scope, or the space-separated paths
  given to it. There is no scheduled run: code only reaches `main` through
  pull requests, which are already mutated, so a full run is worth its cost
  only to take a new baseline.
- **Pull requests that only change tests** do not trigger the workflow. To see
  whether they kill the mutants they target, run it on their branch with the
  source files those tests cover, from the Actions tab or with
  `gh workflow run mutation.yml --ref <branch> -f paths="includes/class-content-proxy.php"`.
  This needs the branch in this repository; for a fork, run
  `make test-mutation` locally on the same paths.

Escaped mutants are annotated on the changed lines. The job summary shows the
metrics, and the reports are uploaded as the `infection-report` artifact. No
minimum score gates anything. The job fails when Infection fails, when the
smoke check fails, or when a run writes no report. If no test executes the
selected code, Infection writes no report and exits successfully: the job
reports that as a notice, not as a pass.

## Reading the results

| Metric | Meaning |
| --- | --- |
| Killed | A test failed with the mutant: the behaviour is checked. |
| Escaped | Every covering test passed: a missing assertion, or an equivalent mutant. |
| Not covered | No test runs the line. Write a test; it is not a mutation problem. |
| Timed out | Counted as escaped here; check whether a test really fails. |
| MSI | Detected / all mutants. |
| Covered-code MSI | Detected / covered mutants: how good the existing assertions are. |

Quote both scores. Review escaped mutants in this order: security controls
(`current_user_can`, nonces, `permission_callback`, sanitising, path and ZIP
checks), then stored data (options, post meta, files), then hook wiring, then
the rest. For each one, ask what a user, an attacker or another component
would see if the mutant were the real code, and assert that in a test. If
nothing observable changes, as with a redundant cast or a
`ZipArchive::close()` before the object goes out of scope, the mutant is
equivalent: leave it, or mark it with `@infection-ignore-all` and a reason.
Never assert whatever the code happens to return just to kill a mutant.

Rerun one file with `make test-mutation ARGS=<file>` to confirm.

## Keeping the harness honest

A score is evidence only while the harness applies mutants and judges them by
assertions:

- `make test-mutation ARGS="--noop <file>"` applies no change: every mutant
  must escape. A *killed* one means something other than an assertion is
  failing the tests.
- Tests must clean up in `tear_down()`, never inline after their assertions.
  A mutant that fails an assertion skips the inline cleanup, and what it
  leaves behind (a half-extracted folder, say) fails the same test for every
  later mutant, which then count as killed.
- Mutants can write files outside the paths the tests expect, or delete
  them. `tests/bootstrap.php` therefore gives the tests an uploads directory
  of their own (through the `upload_dir` filter), created with a random name for each
  PHPUnit process and removed at shutdown. Even after a timeout, whatever one mutant leaves behind never reaches the next
  one, and the test site's own uploads are never touched. In mutation runs
  the tests also run from a subdirectory of it, so a mutant that turns a path
  into a relative one writes there and not into the plugin tree.
- Infection's initial run shuffles the tests. A test that passes only after
  another one (because that one created a directory, or left a script
  enqueued) fails there: give each test its own setup.
- A failing bootstrap makes PHPUnit exit with an error, which Infection counts
  as a killed mutant. The `--noop` smoke check in CI catches that.

## Cost and baseline

Measured locally (wp-env on macOS, Infection 0.35.15, PHP 8.3 with Xdebug)
over the whole scope. The host's load decides the time more than anything
else: the current setup took 9 min on a quiet host and 29 min 31 s while
another virtual machine kept it busy, with the same results. The two runs
below ran back to back under similar load:

| Setup | Mutants | Killed | Escaped | Timed out | MSI / covered-code MSI | Time |
| --- | --- | --- | --- | --- | --- | --- |
| Shared uploads, test site reinstalled per mutant | 3284 | 2960 | 322 | 2 | 90.1% / 90.1% | 21 min 19 s |
| Current: per-process uploads, `WP_TESTS_SKIP_INSTALL=1` | 3284 | 2961 | 321 | 2 | 90.2% / 90.2% | 12 min 39 s |

The two timeouts are real: removing or loosening the `ob_end_clean()` loop
of the editor page never ends. The first setup also left a `reprocess-*.elpx`
file in the plugin root, and three mutants changed status:

- Two mutants that turn a path into a relative one (`glob( '*' )` in the ELP
  file service, the editor's `include` of its bootstrap view) behaved like the
  original code while the tests ran from the plugin root. They are killed now.
- A mutant that offers a preview URL without a preview was killed only because
  its test failed to create its ZIP, after an earlier mutant had broken the
  shared uploads. It escaped with the current setup, and a test added after
  this run kills it.

One file costs from seconds to a few minutes. The smoke check's `--noop` run
over `class-filesystem.php` killed none of its mutants, and a real run killed
19 of 20. Earlier full runs, before uploads were isolated and before
`ELPParserTest` moved its cleanup to `tear_down()`, took over an hour:
leftovers made tests fail for unrelated mutants (false kills) or hang (79
timeouts in one run). The CI duration has not been measured yet; the job
allows 240 minutes.

Escaped mutants by file in the last run: REST API 72, style packages 70,
reprocessor 59, ELP file service 52, editor 27, content URL rewriter 22, and
fewer than ten elsewhere.

To raise the score: review the escaped mutants of the files a pull request
touches (CI annotates them), start with the security controls, and introduce
`minCoveredMsi` only once a few full manual runs give a stable figure, slightly
below it so that it catches regressions.
