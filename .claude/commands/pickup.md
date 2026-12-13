---
description: Start of session. Read the context, check git and PRs, report where things stand and the recommended next step
---
Run the start-of-session protocol in AGENTS.md §2:

1. Read `PROJECT_STATUS.md`, `context/SESSION-HANDOFF.md` (the "First thing next session" list first), `context/working-rules.md`, `context/lessons.md`, and the open rows of `docs/tracker.md` and `docs/decision-register.md`.
2. Check reality: `git status`, `git log --oneline -10`, `git fetch` plus whether `main` is behind `origin/main`, `gh pr list`, and CI status for open PRs. If the handoff disagrees with reality, say what differs and fix the handoff.
3. Reply in about 10 lines: **Where we are** · **In flight** · **Needs you** · **Recommended next step** (one, with a reason; one alternative at most).
4. Wait for the owner's go unless the handoff records that the next step was already approved.

$ARGUMENTS
