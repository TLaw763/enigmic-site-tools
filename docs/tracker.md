# Tracker

Every work item lives here. The handoff points to items by ID and doesn't repeat them.

## How to use

- **ID:** `T-NNN`, never reused.
- **Type:** `feat` · `fix` · `spike` (research or prototype) · `docs` · `build` · `test` · `chore` · `decision` (an item whose output is a register entry).
- **Priority:** `P0` (blocks everything) · `P1` (this phase) · `P2` (next) · `P3` (someday).
- **Status:** `todo` · `in progress` · `blocked` (say on what) · `review` (PR open) · `owner-test` (waiting for the owner to check it) · `done`.
- **Who:** `AI` (the assistant can do it alone) · `Owner` (needs the owner: a decision, a manual check, accounts, money) · `Both`.
- **Link:** PR, D-number, or phase doc.
- When an item is done, move it to **Done** with the date and the merged PR or SHA.
- New ideas go in **Inbox / ideas** until they're triaged into a priority. Triaging is quick; ask the owner during `/whats-next` if it's unclear.

## Active

| ID | Item | Type | Pri | Status | Who | Link | Notes |
|---|---|---|---|---|---|---|---|
| T-001 | Install Site Tools on sites running the older plugins | chore | P1 | blocked | Both | D-006 | Waits on the owner to name the sites and give access |
| T-002 | Enigmic Monitor: UI strings for Site Tools, retire the companion plugin, mirror paths | feat | P1 | todo | AI | | A PR in the Monitor repo |
| T-003 | Self-updater 404: plugin header looked up at the repo root | fix | P3 | todo | AI | | Harmless; updates work |

## Inbox / ideas

| ID | Idea | Raised (date, by) | Notes |
|---|---|---|---|

## Done

| ID | Item | Done (date) | PR / SHA |
|---|---|---|---|
| T-100 | v1.0.0: rename, core, monitor, shared inventory, upgrade path, kept settings on swap, compatibility tests, docs | 2026-12-10 | `83a0dcf` |
