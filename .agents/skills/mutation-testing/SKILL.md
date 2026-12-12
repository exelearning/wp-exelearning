---
name: mutation-testing
description: Run Infection mutation testing on the eXeLearning WordPress plugin, locally or as a manual CI run, and triage the escaped mutants. Use to check that new or changed tests catch behaviour changes, for a pull request that only changes tests, after changing the Infection tooling, or to take a new full baseline.
---

# Mutation testing

CI mutates the PHP files that a pull request changes under `admin/`, `includes/` or
`public/`. Nothing runs on a schedule; everything else is started by hand.
[docs/MUTATION-TESTING.md](../../../docs/MUTATION-TESTING.md) is the reference for
scope, harness, metrics and measured costs.

## Pick where to run

| Need | Run |
|---|---|
| A few source files while writing tests | Locally: `make test-mutation ARGS=includes/class-content-proxy.php` (wp-env started with `--xdebug=coverage`) |
| A pull request that only changes tests | CI on its branch, with the source files those tests cover |
| The whole scope, or a new baseline | CI without paths |
| Infection version, `tests/bootstrap.php`, `phpunit.xml.dist` or `infection.json5` changed | Locally `make test-mutation ARGS="--noop includes/class-filesystem.php"`, then a pull request runs the smoke check |

Local runs share the wp-env test database: never run `make test` or a second
mutation run at the same time.

A manual CI run uses shared runners: confirm with the user unless they already asked
for it. The branch must be in this repository.

```bash
R=exelearning/wp-exelearning
gh workflow run mutation.yml -R "$R" --ref <branch> -f paths="includes/class-content-proxy.php"
gh run list -R "$R" --workflow mutation.yml --branch <branch> -L 1   # run id
gh run watch <id> -R "$R" --exit-status
gh run download <id> -R "$R" -n infection-report -D artifacts/mutation-ci
```

Leave `paths` empty for the full run. Paths are plain relative paths, space-separated.

## Read the result

```bash
jq .stats artifacts/mutation/summary.json
jq -r '.escaped[] | "\(.mutator.originalFilePath):\(.mutator.originalStartLine) \(.mutator.mutatorName)"' artifacts/mutation/infection.json
```

For each escaped mutant, read its diff (`infection.log` or `.escaped[].diff`) and ask
whether a visitor, an editor or the stored data would see a difference:

- **Yes:** add a test that asserts that observable behaviour (boundary, error path,
  capability or nonce check, other branch), then rerun the same paths.
- **No** (equivalent: redundant cast, unreachable default, message wording): leave
  it. Do not assert internals or disable mutators to raise the score.
- **The code is wrong**, not the test: report it as a production bug for its own
  pull request; do not fix it inside test work.

## Traps

- No report and exit 0: no test executes the selected code. Check the paths.
- A `--noop` mutant killed or errored: the harness, not an assertion, failed the
  tests. Fix that before trusting any score.
- A kill that depends on test order (leftover uploads, options) is not a kill:
  tests must clean up in `tear_down`.
- Timeouts count as escaped and grow with host load: rerun before writing a test.
- Report the command, the counts and the time; an interrupted run is not a result.
