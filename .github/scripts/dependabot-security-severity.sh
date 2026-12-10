#!/usr/bin/env bash
set -euo pipefail

# Prints the highest severity among the advisories a Dependabot PR fixes:
# critical, high, medium, low, or unknown when the lookup finds nothing.
# Prints "none" when the PR is not a security update.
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

# The advisories a PR fixes affect the old version but not the new one.
severities=""
while read -r package from to; do
  [ -z "$package" ] && continue
  # On an HTTP error gh prints the error body to stdout, so a failed lookup
  # must be discarded, not parsed.
  before=$(gh api "advisories?ecosystem=$ecosystem&affects=$package@$from&per_page=100" \
    --jq '[.[] | {ghsa_id, severity}]' 2> /dev/null) || before='[]'
  after=$(gh api "advisories?ecosystem=$ecosystem&affects=$package@$to&per_page=100" \
    --jq '[.[].ghsa_id]' 2> /dev/null) || after='[]'
  jq -e 'type == "array"' <<< "$before" > /dev/null 2>&1 || before='[]'
  jq -e 'type == "array"' <<< "$after" > /dev/null 2>&1 || after='[]'
  severities+=$(jq -r --argjson after "$after" \
    '.[] | select(.ghsa_id as $id | $after | index($id) | not) | .severity' <<< "$before")$'\n'
done < <(jq -r '.body' <<< "$pr" \
  | sed -nE 's/^(Bumps \[([^]]+)\]\([^)]*\)|Updates `([^`]+)`) from ([^ ]+) to ([^ ]+[^. ])\.?$/\2\3 \4 \5/p')

worst=unknown
for level in low medium high critical; do
  grep -qx "$level" <<< "$severities" && worst=$level
done
echo "$worst"
