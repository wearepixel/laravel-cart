# Dependabot PRs that include a major version update, from
# `gh pr list --json number,url,title,body,createdAt,commits`:
# [{number, url, title, createdAt, majors: ["pkg 1.0 → 2.0", ...]}].
# Synced from wearepixel/pixel-workflows.

# Dependabot's commit metadata gives each dependency's update-type; a rebased
# PR keeps the metadata on its last commit.
def deps:
  (.commits | last | .messageBody // "")
  | split("\n- dependency-name: ")[1:]
  | map({name: (split("\n")[0]), major: contains("update-type: version-update:semver-major")});

def versions($name):
  [(.body // "") | split("\n")[]
    | select(startswith("Updates `\($name)` from ") or startswith("Bumps [\($name)]("))][0] // ""
  | capture(" from (?<from>\\S+) to (?<to>\\S+?)\\.?$")? // null;

map(. as $pr
  | [deps[] | select(.major) | .name] as $names
  | select($names | length > 0)
  | {number, url, title, createdAt,
     majors: [$names[] | . as $n | ($pr | versions($n)) as $v
       | if $v then "\($n) \($v.from) → \($v.to)" else $n end]})
