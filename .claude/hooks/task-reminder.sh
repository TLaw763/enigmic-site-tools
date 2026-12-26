#!/usr/bin/env bash
# Adds one short line to every prompt: the task this session is on. The task comes
# from the branch name (feat/T-012-csv-import); on any other branch it prints nothing.
# Read-only. To turn it off, remove "UserPromptSubmit" from .claude/settings.json.

cd "${CLAUDE_PROJECT_DIR:-$(dirname "$0")/../..}" 2>/dev/null || exit 0
branch="$(git branch --show-current 2>/dev/null)" || exit 0
pattern='(^|/)[Tt]-([0-9]+)'
[[ "$branch" =~ $pattern ]] || exit 0
echo "Current task: T-${BASH_REMATCH[2]} (branch $branch). New topic: log it in docs/tracker.md and offer a new session, unless the owner says to stay here."
exit 0
