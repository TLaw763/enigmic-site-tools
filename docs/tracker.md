# Tracker

Every work item lives here. Notes and the handoff point to items by ID and don't repeat them.

## How to use

- **ID:** project code, area and number: `APP-PAY-05`; a step of it is `APP-PAY-05.1`. Never changed or reused ([naming](process/naming.md)).
- **Item:** a short title, about 60 characters. The detail goes under **Notes**.
- **Order of the rows:** the order the owner agreed, which decides between tasks that rank the same. A new task goes below the others of its priority. Changing a priority, urgency, due date or the order needs the owner's yes ([grill](process/grill.md)).
- **Type:** `feat` · `fix` · `spike` (research or prototype) · `docs` · `build` · `test` · `chore` · `decision` (an item whose output is a register entry).
- **Priority:** `P0` (blocks everything) · `P1` (this phase) · `P2` (next) · `P3` (someday).
- **Urgency:** `now` · `soon` · `whenever` (or empty). The assistant suggests it when it logs a task; the owner can overrule it.
- **Due:** `YYYY-MM-DD`, only for a real deadline. It counts as `soon` from 14 days before and as `now` from 3 days before.
- **Status:** `todo` · `in progress` · `blocked` (something outside the tracker is in the way: say what) · `review` (PR open) · `owner-test` (waiting for the owner to check it) · `done`.
- **Who:** `AI` (the assistant can do it alone) · `Owner` (needs the owner: a decision, a manual check, accounts, money) · `Both`.
- **Needs:** what must be true before it can start, separated by commas: `APP-IMP-02` (that task is done) · `D-007` (that decision is accepted) · `from 2027-01-10` (not before that date) · `machine: macos` (a hostname, or `macos`, `linux` or `windows`). Anything else counts as unmet until you remove it. A task waiting on another one stays `todo`: it frees up by itself.
- **Branch:** the branch that has claimed the task. A branch with the task's ID in its name (`feat/APP-IMP-02-csv-import`) counts as a claim too.
- **Link:** PR, D-number, or phase doc. The task's own note is `docs/tasks/<ID>.md`.
- **What's next** isn't written here: `bash scripts/next-task.sh` works it out. "Do APP-IMP-02 next" goes in the **Pin** line, one task at most.
- When an item is done, `bash scripts/archive.sh APP-IMP-02 "#34"` moves it to **Done** and its note and plan to `archive/`.
- New ideas go in **Inbox / ideas** until they're triaged into a priority. Triaging is quick; ask the owner during `/whats-next` if it's unclear.

## Project code and areas

**Project code:** EST

**Ranking agreed:** _not yet_

| Code | Area |
|---|---|
| FND | Foundation: setup, tools, project-wide work |

## Active

**Pin:** _none_

| ID | Item | Type | Pri | Urgency | Due | Status | Who | Needs | Branch | Link | Notes |
|---|---|---|---|---|---|---|---|---|---|---|---|
| T-001 | Install Site Tools on sites running the older plugins | chore | P1 | | | blocked | Both | | | D-006 | Waits on the owner to name the sites and give access |
| T-002 | Enigmic Monitor: UI strings for Site Tools, retire the companion plugin, mirror paths | feat | P1 | | | todo | AI | | | | A PR in the Monitor repo |
| T-003 | Self-updater 404: plugin header looked up at the repo root | fix | P3 | | | todo | AI | | | | Harmless; updates work |

## Inbox / ideas

| ID | Idea | Raised (date, by) | Notes |
|---|---|---|---|

## Done

| ID | Item | Done (date) | PR / SHA |
|---|---|---|---|
| T-100 | v1.0.0: rename, core, monitor, shared inventory, upgrade path, kept settings on swap, compatibility tests, docs | 2026-12-10 | `83a0dcf` |
