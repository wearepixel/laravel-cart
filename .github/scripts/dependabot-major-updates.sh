#!/usr/bin/env bash
set -euo pipefail

# Prints the open Dependabot PRs that include a major version update, as
# [{number, url, title, createdAt, action, majors: ["pkg 1.0 → 2.0", ...]}].
# Reads the PRs from stdin, as `gh pr list --json number,url,title,body,
# createdAt,mergeable,reviewDecision,statusCheckRollup` prints them.
#
# Usage: dependabot-major-updates.sh <owner/repo> < prs.json
# Synced from wearepixel/pixel-workflows.

repo="${1:?Usage: $0 <owner/repo> < prs.json}"
dir=$(dirname "$0")

# gh pr list cannot include commits for many PRs at once (GraphQL node limit),
# so each PR's last commit, which carries Dependabot's update-type metadata,
# is fetched on its own.
enriched='[]'
while read -r pr; do
  [ -z "$pr" ] && continue
  number=$(jq -r .number <<< "$pr")
  message=$(gh api "repos/$repo/pulls/$number/commits?per_page=100" --jq 'last.commit.message')
  enriched=$(jq -c --argjson pr "$pr" --arg m "$message" '. + [$pr + {commits: [{messageBody: $m}]}]' <<< "$enriched")
done < <(jq -c '.[]' 2> /dev/null)

jq -c -f "$dir/dependabot-major-updates.jq" <<< "$enriched" \
  | jq -c --slurpfile prs <(echo "$enriched") \
    "map(. as \$m | (\$prs[0][] | select(.number == \$m.number) | $(grep -v '^#' "$dir/dependabot-pr-action.jq")) as \$action | . + {action: \$action})"
