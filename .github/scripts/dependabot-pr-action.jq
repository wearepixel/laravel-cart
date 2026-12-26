# The next step for an open PR, from `gh pr list --json mergeable,reviewDecision,statusCheckRollup`.
# Synced from wearepixel/pixel-workflows.
[.statusCheckRollup[]? | (.conclusion // .state // "") | ascii_upcase] as $checks
| [.statusCheckRollup[]? | select((.status // "COMPLETED") != "COMPLETED" or .state == "PENDING")] as $pending
| if .mergeable == "CONFLICTING" then "has conflicts"
  elif any($checks[]; IN("FAILURE", "ERROR", "TIMED_OUT", "CANCELLED", "ACTION_REQUIRED")) then "checks failing"
  elif ($pending | length) > 0 then "checks running"
  elif .reviewDecision == "APPROVED" then "approved, ready to merge"
  else "checks pass, needs 1 approval" end
