# Task notes

One file per open task that has something to remember: `T-NNN.md`, written from [../templates/task-note.md](../templates/task-note.md). A small task that starts and finishes in one session doesn't need one.

- A session reads the note of the task it's working on and no others.
- The note says where the task stands *now*. Rewrite it at wrap-up; don't append a log. Limit: 8 KB (`check-context.sh` fails above that).
- **Proof needed** is agreed when the task starts ([levels](../process/testing-and-verification.md#proof-levels)). Name one level, the highest it needs. `archive.sh` refuses the task until **Proof reached** gets there, with evidence. Don't lower the level to get through: only the owner waives it, as `**Proof waived:** owner, YYYY-MM-DD: "<their reason>"`. A note without these lines, or with `none`, isn't checked.
- When the task is finished, its lasting facts go to the decision register or `context/gotchas.md`. Then `bash scripts/archive.sh T-NNN "#PR"` moves the note to [../archive/](../archive/README.md).
