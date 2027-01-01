# Task IDs

A task's ID says which project and area it belongs to. It doesn't say when it's done: that's the ranking ([grill.md](grill.md)), which `bash scripts/next-task.sh` works out.

| Part | Form | Example |
|---|---|---|
| Project code | two or more capitals, different from every other project's | `APP` |
| Area | capitals, from the **Areas** table in [../tracker.md](../tracker.md) | `PAY` |
| Task | `<project>-<area>-NN`, two digits or more | `APP-PAY-05` |
| Step of a task | `.N` | `APP-PAY-05.3` |
| Fitted in later | a letter after the number | `APP-PAY-05b`, `APP-PAY-05.3d` |

- **An ID never changes and is never reused**, also when the ranking changes, or when the task turns out to belong to another area. Gaps and numbers out of order are fine.
- **A new task** takes the next free number in its area. Look under Active, Inbox and Done.
- **A task with steps is a milestone.** Each step has its own row. The task itself can't start or be archived while a step is open. Use steps when the parts can be finished one at a time; otherwise one row is enough.
- **Areas** are the project's lasting parts or workstreams: about three to eight. A few codes worth reusing: `FND` foundation and setup, `UI` interface, `API`, `DATA`, `OPS` hosting and operations, `DOC` documentation. Add one when several tasks need it, not for a single task.
- **Titles** are short: about 60 characters, starting with a verb. The detail goes under Notes or in the task's note.
- **Branches** carry the ID: `feat/APP-PAY-05-card-refunds`. So do notes (`docs/tasks/APP-PAY-05.md`) and plans.
- **Decisions stay `D-NNN`.** Outside the project, put its code in front: `APP D-012`.

## Older numbers
Tasks used to be numbered `T-012`. A renamed task keeps its old number in the ID column: `APP-PAY-05 (was T-012)`. Old branches, commits and PRs still lead to it, and the scripts accept either one. Decisions and archived notes keep the numbers they were written with.
