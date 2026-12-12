#!/usr/bin/env bash
# Run locally with EVENT=pull_request BASE_REF=main bash scripts/mutation-scope.sh
set -eo pipefail
set -f  # paths are split into words below, never globbed
smoke=true
paths=$INPUT_PATHS
if [ "$EVENT" = "pull_request" ]; then
  base="origin/${BASE_REF}...HEAD"
  # Same exclusions as infection.json5.
  paths=$(git diff --no-renames --name-only --diff-filter=AM "$base" -- \
    'admin/*.php' 'includes/*.php' 'public/*.php' \
    ':!*/views/*' ':!includes/class-cli-command.php')
  tooling=$(git diff --name-only "$base" -- infection.json5 phpunit.xml.dist \
    tests/bootstrap.php scripts/mutation-scope.sh .github/workflows/mutation.yml)
  # The Makefile only counts when its mutation target changed.
  target=$(git diff -U0 "$base" -- Makefile | grep -iE '^[-+].*(infection|mutation)' || true)
  if [ -z "$tooling" ] && [ -z "$target" ]; then
    smoke=false
  fi
fi
# make expands the paths into a shell command: accept only plain
# relative paths, never options or shell syntax.
clean=
for p in $paths; do
  case "$p" in
    -* | *[!A-Za-z0-9_./-]*)
      echo "::error::Unsupported path: $p"
      exit 1
      ;;
  esac
  clean="${clean:+$clean }$p"
done
run=true
if [ "$EVENT" = "pull_request" ] && [ -z "$clean" ] && [ "$smoke" = false ]; then
  run=false
  echo "No mutable PHP source or mutation tooling changed: nothing to mutate." >&2
fi
{
  echo "run=$run"
  echo "paths=$clean"
  echo "smoke=$smoke"
}
