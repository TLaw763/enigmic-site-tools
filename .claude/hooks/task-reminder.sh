#!/usr/bin/env bash
# Adds one short line to every prompt: the task this session is on. The task comes
# from the branch name (feat/APP-IMP-02-csv-import); on any other branch it prints nothing.
# Read-only. To turn it off, remove "UserPromptSubmit" from .claude/settings.json.

cd "${CLAUDE_PROJECT_DIR:-$(dirname "$0")/../..}" 2>/dev/null || exit 0
branch="$(git branch --show-current 2>/dev/null)" || exit 0
id=""
# The last part of the name that starts with an ID. Small letters count if the tracker has the ID.
new='[A-Z][A-Z0-9]+-[A-Z]+-[0-9][0-9]+[a-z]?([.][0-9]+[a-z]?)?'
IFS=/ read -ra parts <<<"$branch"
for part in "${parts[@]}"; do
  if [[ "$part" =~ ^($new|[Tt]-[0-9]+)([^A-Za-z0-9]|$) ]]; then id="${BASH_REMATCH[1]}"
  else
    low="$(tr '[:lower:]' '[:upper:]' <<<"$part")"
    [[ "$low" =~ ^($new)([^A-Za-z0-9]|$) ]] && grep -qE "^[|][ *]*${BASH_REMATCH[1]}[ *]*([|]|[(])" docs/tracker.md 2>/dev/null && id="${BASH_REMATCH[1]}"
  fi
done
[ -n "$id" ] || exit 0
case "$id" in t-*) id="T${id#t}" ;; esac
echo "Current task: $id (branch $branch). New topic: log it in docs/tracker.md and offer a new session, unless the owner says to stay here."
exit 0
