#!/usr/bin/env bash
# Prints a compact project briefing into the assistant's context at session start.
# Keep the output short (well under ~8 KB). Read-only: never modifies anything.

cd "${CLAUDE_PROJECT_DIR:-$(dirname "$0")/../..}" 2>/dev/null || exit 0

echo "=== Session briefing ($(date '+%Y-%m-%d %H:%M %Z') on $(hostname 2>/dev/null || echo unknown-host)) ==="
echo "Follow AGENTS.md section 2 (session protocol). This briefing is a head start, not a substitute. Mid-task (after a summary or a resume): read the task's note again, then carry on."
echo

if [ -f PROJECT_STATUS.md ]; then
  echo "--- PROJECT_STATUS.md (top) ---"
  head -n 40 PROJECT_STATUS.md
  echo
fi

if [ -f scripts/next-task.sh ]; then
  echo "--- Next task (scripts/next-task.sh; one outcome per session) ---"
  bash scripts/next-task.sh --brief 2>&1 | head -n 20
  echo
fi

found="$(awk '/^## /{p = /^## To review/} p && /^[|] *F-[0-9]/{n++} END{print n + 0}' docs/findings.md 2>/dev/null)"
if [ "${found:-0}" -gt 0 ]; then
  echo "--- Findings waiting for the owner's review: $found (docs/findings.md, /grill findings) ---"
  echo
fi

if [ -f context/SESSION-HANDOFF.md ]; then
  echo "--- SESSION-HANDOFF.md: First thing next session ---"
  awk '/^## First thing next session/{p=1; next} /^## /{if(p) exit} p' context/SESSION-HANDOFF.md | head -n 40
  echo
fi

if grep -q '^- ' context/lessons.md 2>/dev/null; then
  echo "--- context/lessons.md (how to work on this project) ---"
  grep '^- ' context/lessons.md | head -n 25
  echo
fi

if git rev-parse --is-inside-work-tree >/dev/null 2>&1; then
  echo "--- git ---"
  echo "branch: $(git branch --show-current 2>/dev/null)"
  git status --short --branch 2>/dev/null | head -n 20
  echo "recent commits:"
  git log --oneline -5 2>/dev/null
  echo
fi

if command -v gh >/dev/null 2>&1 && gh auth status >/dev/null 2>&1; then
  echo "--- open PRs ---"
  gh pr list --limit 10 2>/dev/null || echo "(could not list PRs)"
fi

exit 0
