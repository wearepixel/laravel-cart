#!/usr/bin/env bash
set -euo pipefail

# Prints the highest severity among the advisories a Dependabot PR fixes:
# critical, high, medium or low. Prints "none" when the PR is not a security
# update or fixes no known advisory, and "unknown" when the versions cannot be
# read or an advisory lookup fails.
#
# Usage: dependabot-security-severity.sh <owner/repo> <pr-number>
# Synced from wearepixel/pixel-workflows.

repo="${1:?Usage: $0 <owner/repo> <pr-number>}"
number="${2:?Usage: $0 <owner/repo> <pr-number>}"

pr=$(gh pr view "$number" --repo "$repo" --json headRefName,body,commits)

# Version updates carry an update-type per dependency; security updates do not.
bodies=$(jq -r '.commits[].messageBody' <<< "$pr")
dependency_count=$(grep -c 'dependency-name:' <<< "$bodies" || true)
typed_count=$(grep -c 'update-type:' <<< "$bodies" || true)

if [ "$dependency_count" -eq 0 ] || [ "$typed_count" -ge "$dependency_count" ]; then
  echo none
  exit 0
fi

case "$(jq -r '.headRefName' <<< "$pr")" in
  dependabot/composer/*) ecosystem=composer ;;
  dependabot/npm_and_yarn/*) ecosystem=npm ;;
  dependabot/github_actions/*) ecosystem=actions ;;
  dependabot/go_modules/*) ecosystem=go ;;
  *) echo unknown; exit 0 ;;
esac

updates=$(jq -r '.body' <<< "$pr" \
  | sed -nE 's/^(Bumps \[([^]]+)\]\([^)]*\)|Updates `([^`]+)`) from ([^ ]+) to ([^ ]+[^. ])\.?$/\2\3 \4 \5/p')

# A library's requirement update ("Updates the requirements on [pkg] to permit
# the latest version") has no update-type either, and gives its versions only
# in the commit's compare link.
if [ -z "$updates" ] && [ "$dependency_count" -eq 1 ]; then
  package=$(sed -nE 's/^Updates the requirements on \[([^]]+)\].*/\1/p' <<< "$bodies" | head -1)
  versions=$(grep -oE '/compare/[^)]+' <<< "$bodies" | head -1 \
    | sed -E 's#^/compare/##; s#\.\.\.# #; s#^v##; s# v# #')
  [ -n "$package" ] && [ -n "$versions" ] && updates="$package $versions"
fi

if [ -z "$updates" ]; then
  echo unknown
  exit 0
fi

# The advisories a PR fixes affect the old version but not the new one.
severities=""
lookup_failed=false
while read -r package from to; do
  [ -z "$package" ] && continue
  # On an HTTP error gh prints the error body to stdout, so a failed lookup
  # must be discarded, not parsed.
  before=$(gh api "advisories?ecosystem=$ecosystem&affects=$package@$from&per_page=100" \
    --jq '[.[] | {ghsa_id, severity}]' 2> /dev/null) || before=failed
  after=$(gh api "advisories?ecosystem=$ecosystem&affects=$package@$to&per_page=100" \
    --jq '[.[].ghsa_id]' 2> /dev/null) || after=failed
  if ! jq -e 'type == "array"' <<< "$before" > /dev/null 2>&1 \
    || ! jq -e 'type == "array"' <<< "$after" > /dev/null 2>&1; then
    lookup_failed=true
    continue
  fi
  severities+=$(jq -r --argjson after "$after" \
    '.[] | select(.ghsa_id as $id | $after | index($id) | not) | .severity' <<< "$before")$'\n'
done <<< "$updates"

worst=none
[ "$lookup_failed" = true ] && worst=unknown
for level in low medium high critical; do
  grep -qx "$level" <<< "$severities" && worst=$level
done
echo "$worst"
