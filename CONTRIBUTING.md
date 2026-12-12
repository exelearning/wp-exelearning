# Contributing

## External contributions

External contributions are welcome. Pull requests may be submitted without prior approval only for focused fixes to existing bugs or issues labeled `good first issue`, within their defined scope.

New features, enhancements, refactoring, architectural changes, public API changes, and new dependencies must first be proposed in an issue, discussed with the maintainers, and explicitly approved before implementation. An open issue is not approval.

Keep pull requests within the agreed scope and avoid unrelated changes. Maintainers may close pull requests that do not comply with this policy without detailed technical review. Approval of a proposal does not guarantee that its implementation will be merged. Existing contribution, testing and security requirements still apply.

## JavaScript mutation testing

Use Node 22.18+ or 24 and run `npm ci`. Start with a focused run:

```sh
npm run test:mutation:js -- --mutate assets/js/wp-exe-download.js
```

Omit `-- --mutate ...` to exercise all sources in `stryker.config.json`.
The Vitest runner discovers the whole suite because some scripts load dynamically.
Per-test coverage then selects tests for each mutation. Open
`reports/mutation/mutation.html` to review survivors. Add assertions for observable
changes and investigate timeouts separately. This is an opt-in check with no CI score gate.
