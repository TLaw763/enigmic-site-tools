---
description: The top 3 work items that can start now, why, and what is blocked
---
Run `git fetch --prune`, then `bash scripts/next-task.sh`, and report from its output:

- The **top 3 tasks that can start**. For each: one line on why it ranks there and what it unblocks, and who does it (AI / Both).
- Then **Can't start**: each task and exactly what's in the way (a decision, an owner test, another task, another branch, a date, a machine).
- If the order looks wrong, name what you'd change (priority, urgency, due date, "Needs" or the row's place) and ask. Only the owner changes the ranking (`docs/process/grill.md`, "Changing it later").
- If an item in "Inbox / ideas" looks more important than the top 3, say so and ask whether to triage it in.
- If the owner says "do <ID> next", set `**Pin:** <ID>` in `docs/tracker.md`. There is only one pin.
- End with the first task as your recommendation and ask for the go. If this session already finished a task, offer a new session for it instead.

Keep it under 15 lines. $ARGUMENTS
