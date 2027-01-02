---
description: End of session ("wrap up"). Update the task's note or archive it, then the tracker, decisions and status; commit and push
---
Run the end-of-session protocol in AGENTS.md §2:

1. **The task isn't finished:** rewrite `docs/tasks/<ID>.md` (template: `docs/templates/task-note.md`) with where it stands, the concrete next step (file, command, decision), what's verified and what isn't and why, and owner decisions in their words. **The task is finished** (merged, or done without a PR): move its lasting facts to `docs/decision-register.md` or `context/gotchas.md`, then on an up-to-date `main` run `bash scripts/archive.sh <ID> "#PR"` and read `git diff HEAD`.
2. Update `docs/tracker.md` (including topics parked this session), `docs/decision-register.md`, `PROJECT_STATUS.md` ("Next up" comes from `bash scripts/next-task.sh`) and `context/gotchas.md` as needed, and commit `context/lessons.md` if it changed. Update `context/SESSION-HANDOFF.md` only with what every session must know. If the owner set a rule today, propose its exact wording for `context/working-rules.md`.
3. `bash scripts/check-context.sh`, then commit `handoff: <summary>` and push. If you're on a feature branch with code, commit the notes on `main` separately, or include them in the PR. Never mix unreviewed code into `main`.
4. Tell the owner, in 3 lines or fewer, what was recorded and what the next session starts with. Then stop: the next task gets a new session. If this finished an agreed plan, give its wrap-up instead (AGENTS.md §5): built and tested, choices made, keys and access needed, manual checks, release steps, what can't be rolled back. If `docs/findings.md` has findings to review after a plan, a phase or a delegated run, say how many and offer to go through them now (`docs/process/grill.md`, "Reviewing findings").

$ARGUMENTS
