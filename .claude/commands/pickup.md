---
description: Start of session. Check reality, take the one task that ranks first (or the <ID> you name), read its note and wait for the go
---
Run the start-of-session protocol in AGENTS.md §2. Task named by the owner, if any: $ARGUMENTS

1. Read `PROJECT_STATUS.md`, `context/SESSION-HANDOFF.md` and `context/working-rules.md`.
2. Check reality: `git status`, `git log --oneline -10`, `git fetch --prune` plus whether `main` is behind `origin/main`, `gh pr list`, and CI status for open PRs. If the files disagree with reality, say what differs and fix them. A task whose PR is merged but is still open in the tracker gets finished first (AGENTS.md §2, "When a task is finished").
3. Run `bash scripts/next-task.sh`, or `bash scripts/next-task.sh <ID>` if the owner named a task. Take exactly that one task. If it can't start, say what's in the way; don't pick it anyway. If it says the task can be resumed on its branch, check that no other session is on it, then carry on there.
4. Read its note `docs/tasks/<ID>.md`, its plan if it has one, the decisions they link, `context/lessons.md` and `context/gotchas.md`. Don't read other tasks' notes.
5. Reply in about 10 lines: **Next task** (why it won, and why it jumped the agreed order if it did, where it stands, first step) · **Runner-up** · **In flight** (including tasks claimed by another branch) · **Needs you**.
6. Wait for the owner's go, unless they named the task, it belongs to an agreed plan (AGENTS.md §5), or its note records that the step was already approved. Then claim it: a branch with the task's ID, and `in progress` plus **Branch** in the tracker.

This session stays on that one outcome. Log a new topic in the tracker and offer a new session for it.
