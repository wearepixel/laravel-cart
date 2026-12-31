#!/usr/bin/env bash
set -euo pipefail

# Builds the daily digest and posts it to Slack only when it says something
# new: a security item that was not open yesterday, listed on its own, or the
# Monday reminder, which lists everything still open. An item open more than
# ESCALATE_DAYS is marked in that list. Writes the security items it saw to
# STATE_FILE so tomorrow's run knows what is new and how long each has been open.
#
# Major Dependabot updates are listed too, but never cause a post on their own:
# they ride along with a security post or the Monday reminder. Public repos
# leave them out, as pixel-workflows lists every open-source package's majors
# in one Monday message to #opensource.
#
# Env: REPO, REF, RUN_URL, FINDINGS_DIR (audit-composer.json, audit-npm.json),
# COMPOSER_OUTCOME, NPM_OUTCOME, STATE_FILE, SEVERITY_SCRIPT, SLACK_WEBHOOK_URL,
# GITHUB_OUTPUT. TODAY, WEEKDAY and DRY_RUN override for testing.
# Synced from wearepixel/pixel-workflows.

ESCALATE_DAYS=14
MAX_LINES=15

today=${TODAY:-$(TZ=Australia/Brisbane date +%F)}
weekday=${WEEKDAY:-$(TZ=Australia/Brisbane date +%u)}

scripts_dir=$(dirname "$SEVERITY_SCRIPT")

state=$(cat "$STATE_FILE" 2> /dev/null || true)
jq -e 'type == "object"' <<< "$state" > /dev/null 2>&1 || state='{}'

items='[]'
add_item() { # key severity text action since
  items=$(jq -c --arg key "$1" --arg severity "$2" --arg text "$3" --arg action "$4" --arg since "$5" \
    '. + [{key: $key, severity: $severity, text: $text, action: $action, since: $since}]' <<< "$items")
}

prs_failed=false
if ! prs=$(gh pr list --repo "$REPO" --author app/dependabot --state open --limit 100 \
  --json number,url,title,body,createdAt,reviewDecision,mergeable,statusCheckRollup); then
  prs_failed=true
  prs='[]'
  add_item "prs" high "Could not list open Dependabot PRs" "check the run log" "$(jq -r --arg t "$today" '.prs // $t' <<< "$state")"
fi

security_prs='[]'
covering_prs='[]'
while read -r pr; do
  [ -z "$pr" ] && continue
  number=$(jq -r .number <<< "$pr")
  severity=$(bash "$SEVERITY_SCRIPT" "$REPO" "$number")
  case "$severity" in none | low) continue ;; esac
  security_prs=$(jq -c --argjson pr "$pr" '. + [$pr]' <<< "$security_prs")

  action=$(jq -r -f "$scripts_dir/dependabot-pr-action.jq" <<< "$pr")
  add_item "pr:$number" "$severity" "$(jq -r '"<\(.url)|#\(.number)> \(.title)"' <<< "$pr")" "$action" \
    "$(jq -r '.createdAt[:10]' <<< "$pr")"
done < <(jq -c '.[]' <<< "$prs")

for ecosystem in composer npm; do
  outcome_var="$(tr '[:lower:]' '[:upper:]' <<< "$ecosystem")_OUTCOME"
  file="$FINDINGS_DIR/audit-$ecosystem.json"
  if [ "${!outcome_var:-}" = "failure" ] && [ ! -s "$file" ]; then
    add_item "$ecosystem:audit" high "$ecosystem audit could not run" "check the run log" \
      "$(jq -r --arg k "$ecosystem:audit" --arg t "$today" '.[$k] // $t' <<< "$state")"
    continue
  fi
  [ -s "$file" ] || continue

  while read -r finding; do
    [ -z "$finding" ] && continue
    package=$(jq -r .package <<< "$finding")
    # A single-package title reads "bump <package> from"; a grouped PR lists
    # each package in its body's table as "| [<package>](" and, unless the body
    # was cut at GitHub's length limit, as "Updates `<package>` from".
    covering=$(jq -r --arg p "$package" '[.[] | select((.title | contains("bump \($p) from"))
      or ((.body // "") | contains("Updates `\($p)` from") or contains("| [\($p)](")))][0].number // empty' <<< "$prs")
    if [ -n "$covering" ] && jq -e --argjson n "$covering" 'any(.[]; .number == $n)' <<< "$security_prs" > /dev/null; then
      continue
    fi
    if [ -n "$covering" ]; then
      covering_prs=$(jq -c --argjson n "$covering" '. + [$n]' <<< "$covering_prs")
      action="merge Dependabot #$covering"
    else
      action="no Dependabot PR, update it manually"
    fi
    key="$ecosystem:$package"
    add_item "$key" "$(jq -r .severity <<< "$finding")" \
      "\`$package\` $(jq -r .installed <<< "$finding") ($ecosystem)" "$action" \
      "$(jq -r --arg k "$key" --arg t "$today" '.[$k] // $t' <<< "$state")"
  done < <(jq -c '.[]' "$file")
done

majors='[]'
if [ "$prs_failed" = false ] && [ "$(gh api "repos/$REPO" --jq .private 2> /dev/null || echo true)" != false ]; then
  # A PR already listed as the fix for a security item is not repeated.
  if ! majors=$(jq -c --argjson security "$security_prs" --argjson covering "$covering_prs" \
    '[.[] | select(.number as $n | (($security | any(.number == $n)) or ($covering | index($n) != null)) | not)]' <<< "$prs" \
    | bash "$scripts_dir/dependabot-major-updates.sh" "$REPO"); then
    echo "::warning::Could not read major updates from the Dependabot PRs"
    majors='[]'
  fi
fi
majors=$(jq -c --arg today "$today" '
  def day: strptime("%Y-%m-%d") | mktime;
  map(.age = ((($today | day) - (.createdAt[:10] | day)) / 86400 | floor)) | sort_by(-.age)
' <<< "$majors")

items=$(jq -c --arg today "$today" --argjson state "$state" '
  def day: strptime("%Y-%m-%d") | mktime;
  def rank: {critical: 4, high: 3, unknown: 3, medium: 2}[.] // 2;
  map(.severity = (if .severity == "moderate" then "medium" else .severity end)
    | .rank = (.severity | rank)
    | .age = ((($today | day) - (.since | day)) / 86400 | floor)
    | .new = ($state[.key] == null))
  | sort_by(-.rank, -.age)
' <<< "$items")

{
  echo "prs_failed=$prs_failed"
  echo "count=$(jq length <<< "$items")"
} >> "${GITHUB_OUTPUT:-/dev/null}"

jq -c 'map({key: .key, value: .since}) | from_entries' <<< "$items" > "$STATE_FILE"

summary=${GITHUB_STEP_SUMMARY:-/dev/null}
if [ "$(jq length <<< "$majors")" -gt 0 ]; then
  {
    echo "### Major updates to review"
    echo
    echo "| PR | Updates | Next action | Open |"
    echo "| --- | --- | --- | --- |"
    jq -r '.[] | "| [#\(.number)](\(.url)) | \(.majors | join(", ")) | \(.action) | \(if .age <= 0 then "new" else "\(.age) days" end) |"' <<< "$majors"
    echo
  } >> "$summary"
fi

if [ "$(jq length <<< "$items")" -gt 0 ]; then
  {
    echo "### Outstanding security items"
    echo
    echo "| Item | Severity | Next action | Open |"
    echo "| --- | --- | --- | --- |"
    jq -r '.[]
      | (.text | gsub("<(?<u>[^|>]+)\\|(?<l>[^>]+)>"; "[\(.l)](\(.u))") | gsub("\\|"; "\\|")) as $item
      | "| \($item) | \(.severity) | \(.action) | \(if .age <= 0 then "new" else "\(.age) days" end) |"' <<< "$items"
    echo
  } >> "$summary"
fi

reason=$(jq -r --arg weekday "$weekday" --argjson majors "$majors" '
  if length == 0 and ($majors | length) == 0 then empty
  elif $weekday == "1" then "weekly"
  elif any(.[]; .new) then "new"
  else empty end
' <<< "$items")

if [ -z "$reason" ]; then
  echo "Nothing to post today ($(jq length <<< "$items") security items, none new; $(jq length <<< "$majors") major updates; all wait for Monday)"
  [ "$(jq length <<< "$items") $(jq length <<< "$majors")" != "0 0" ] && echo "Slack: not posted today, nothing new since yesterday." >> "$summary"
  exit 0
fi

# Between Mondays only what is new is listed; the rest is a count.
if [ "$reason" = "new" ]; then
  still_open=$(jq '[.[] | select(.new | not)] | length' <<< "$items")
  items=$(jq -c '[.[] | select(.new)]' <<< "$items")
  majors='[]'
fi

lines=$(jq -r --argjson max "$MAX_LINES" --argjson escalate "$ESCALATE_DAYS" '
  def age: if .age <= 0 then "new" elif .age == 1 then "open 1 day" else "open \(.age) days" end;
  def line: "• \(.text) (*\(.severity)*) - \(.action) - \(age)"
    + (if .rank < 3 and .age > $escalate then " :warning:" else "" end);
  def group($title; $items): if ($items | length) > 0 then ["*\($title)*"] + ($items | map(line)) else [] end;
  (group("Critical and high"; map(select(.rank >= 3))) + group("Medium"; map(select(.rank < 3)))) as $all
  | if ($all | length) > $max then $all[:$max] + ["…and \(($all | length) - $max) more"] else $all end
  | join("\n")
' <<< "$items")
if [ "${still_open:-0}" -gt 0 ]; then
  lines+=$'\n'"Plus $still_open still open from before, listed on Monday."
fi

# A separate Slack block, as one section is capped at 3000 characters.
major_lines=$(jq -r --argjson max "$MAX_LINES" '
  def age: if .age <= 0 then "new" elif .age == 1 then "open 1 day" else "open \(.age) days" end;
  if length == 0 then empty else
    (["*Major updates to review*"] + map("• <\(.url)|#\(.number)> \(.majors | join(", ")) - \(.action) - \(age)")) as $all
    | if ($all | length) > $max then $all[:$max] + ["…and \(($all | length) - $max) more"] else $all end
    | join("\n")
  end
' <<< "$majors")

if [ "$reason" = "new" ]; then
  heading=":rotating_light: *New security issues* in \`$REPO\` on \`$REF\`"
  button="View vulnerabilities"
  url=$RUN_URL
elif [ "$(jq length <<< "$items")" -gt 0 ]; then
  heading=":calendar: *Weekly security review* for \`$REPO\` on \`$REF\`"
  button="View vulnerabilities"
  url=$RUN_URL
else
  heading=":package: *Weekly dependency review* for \`$REPO\`"
  button="View pull requests"
  url="https://github.com/$REPO/pulls?q=is%3Apr+is%3Aopen+author%3Aapp%2Fdependabot"
fi

payload=$(jq -n --arg heading "$heading" --arg lines "$lines" --arg major_lines "$major_lines" \
  --arg url "$url" --arg button "$button" '{
  text: $heading,
  blocks: [
    {type: "section", text: {type: "mrkdwn", text: $heading}}
  ] + ([$lines, $major_lines] | map(select(. != "") | {type: "section", text: {type: "mrkdwn", text: .}})) + [
    {type: "actions", elements: [{type: "button", text: {type: "plain_text", text: $button}, url: $url}]}
  ]
}')

if [ -n "${DRY_RUN:-}" ]; then
  echo "WOULD POST ($reason):"
  jq -r '.blocks[] | .text.text // empty' <<< "$payload"
  exit 0
fi

if [ -z "${SLACK_WEBHOOK_URL:-}" ]; then
  echo "::error::SLACK_WEBHOOK_URL is not set on this repo, so the security digest was not delivered."
  exit 1
fi

status=$(curl -s -o /dev/null -w "%{http_code}" -X POST "$SLACK_WEBHOOK_URL" \
  -H "Content-type: application/json" --data "$payload")
[ "$status" = "200" ] || { echo "::error::Slack returned HTTP $status"; exit 1; }
echo "Posted ($reason)"
echo "Slack: posted ($reason)." >> "$summary"
