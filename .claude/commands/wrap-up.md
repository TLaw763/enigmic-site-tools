---
description: End of session ("wrap up"). Update the handoff, tracker, decisions and status, then commit and push
---
Run the end-of-session protocol in AGENTS.md §2:

1. `context/SESSION-HANDOFF.md`: rewrite **First thing next session** as concrete, ordered steps (file, command, decision). Add today's session block at the top (date, machine, shipped with PR/SHA, verified, not verified and why, owner decisions in their words, open items with T-ids). Keep only the latest two session blocks and move older ones to `docs/session-notes/`. Update "Last updated".
2. Update `docs/tracker.md`, `docs/decision-register.md`, `PROJECT_STATUS.md` and `context/gotchas.md` as needed, and commit `context/lessons.md` if it changed. If the owner set a rule today, propose its exact wording for `context/working-rules.md`.
3. `bash scripts/check-context.sh`, then commit `handoff: <summary>` and push. If you're on a feature branch with code, commit the handoff on `main` separately, or include it in the PR. Never mix unreviewed code into `main`.
4. Tell the owner, in 3 lines or fewer, what was recorded and what next session starts with.

$ARGUMENTS
