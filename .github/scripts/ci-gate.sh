#!/usr/bin/env bash
# Decides whether the checks must run (see the `gate` job of .github/workflows/ci.yml).
#
# Writes `tree` and `run` to $GITHUB_OUTPUT. `run=false` when:
#   - a run of this repository already passed on the same tree (an unexpired artifact `ci-pass-<tree>` uploaded by
#     ci.yml, directly or called by release.yml), or
#   - every file that differs from the base is documentation.
# Anything unexpected (API error, unknown base) falls back to `run=true`: the gate may only save work, never skip a
# check by mistake.
#
# Inputs (environment): REPOSITORY, EVENT, SHA, PR_NUMBER (pull requests), BASE (`before` of a push), GH_TOKEN.
# Optional: GATE_KEY_SUFFIX, appended to the tree to form the key (the modules repository adds the Core commits);
# GATE_DOCS (paths that are documentation) and GATE_SHIPPED (documentation paths that still count as code), as
# extended regular expressions. The defaults are those of the Core.
set -uo pipefail

out=${GITHUB_OUTPUT:-/dev/stdout}
tree=$(git rev-parse 'HEAD^{tree}')
key="${tree}${GATE_KEY_SUFFIX:+-$GATE_KEY_SUFFIX}"
echo "tree=$key" >> "$out"

decide() {
    echo "run=$1" >> "$out"
    echo "$2"
    exit 0
}

# 1. The same tree already passed.
if runs=$(gh api "repos/$REPOSITORY/actions/artifacts?name=ci-pass-$key&per_page=20" \
    --jq '.artifacts[] | select(.expired == false) | .workflow_run.id' 2>/dev/null); then
    for id in $runs; do
        path=$(gh api "repos/$REPOSITORY/actions/runs/$id" --jq '.path' 2>/dev/null || true)
        case "$path" in
            .github/workflows/ci.yml | .github/workflows/release.yml)
                decide false "Tree $key already passed in run $id: nothing to test again." ;;
        esac
    done
fi

# 2. Only documentation changed. Root files shipped in the release archive (README.md, LICENSING.md,
# MODULE-EXCEPTION.md, LICENSE) are checked by the distribution tests, so they count as code. The list comes from the
# API (a pull request lists up to 3,000 files, a comparison up to 300: a longer list counts as code).
files=""
if [[ "$EVENT" == pull_request && -n "${PR_NUMBER:-}" ]]; then
    files=$(gh api --paginate "repos/$REPOSITORY/pulls/$PR_NUMBER/files?per_page=100" --jq '.[].filename' 2>/dev/null) || files=""
    count=$(gh api "repos/$REPOSITORY/pulls/$PR_NUMBER" --jq '.changed_files' 2>/dev/null || echo 0)
    [[ $(grep -c . <<< "$files") -eq "$count" ]] || files=""
elif [[ -n "${BASE:-}" && ! "$BASE" =~ ^0+$ ]]; then
    files=$(gh api "repos/$REPOSITORY/compare/$BASE...$SHA" --jq 'if (.files | length) < 300 then .files[].filename else empty end' 2>/dev/null) || files=""
fi
if [[ -n "$files" ]]; then
    code=$(grep -vE "${GATE_DOCS:-^docs/|^\.github/ISSUE_TEMPLATE/|\.md\$}" <<< "$files")
    shipped=$(grep -E "${GATE_SHIPPED:-^(README|LICENSING|MODULE-EXCEPTION)\.md\$}" <<< "$files")
    if [[ -z "$code" && -z "$shipped" ]]; then
        decide false "Only documentation changed: the matrix does not run."
    fi
fi

decide true "Tree $key has not passed yet: running the checks."
