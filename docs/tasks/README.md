# Task notes

One file per open task that has something to remember: `T-NNN.md`, written from [../templates/task-note.md](../templates/task-note.md). A small task that starts and finishes in one session doesn't need one.

- A session reads the note of the task it's working on and no others.
- The note says where the task stands *now*. Rewrite it at wrap-up; don't append a log. Limit: 8 KB (`check-context.sh` fails above that).
- When the task is finished, its lasting facts go to the decision register or `context/gotchas.md`. Then `bash scripts/archive.sh T-NNN "#PR"` moves the note to [../archive/](../archive/README.md).
