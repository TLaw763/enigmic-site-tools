# Slice plan: T-NNN <title>

> Save as `docs/phases/T-NNN-<name>.md`. Required for work bigger than about a day, or anything touching several components. The owner approves it before code starts. That approval covers its merges too (AGENTS.md §5); releases wait for the wrap-up.

- **Tracker item / phase:** T-NNN · Phase N
- **Decisions it depends on:** D-… (all must be `Accepted`)
- **Branch:** `<type>/T-NNN-short-name`
- **Mode:** A direct · B builder + reviewer · C specialists; for B and C, each agent's model and effort (`docs/process/orchestration.md`)

## Behaviour
- **Before:** what happens today
- **After:** what happens when this ships (user-visible, testable)

## Changes
| Area | Files or components | What changes |
|---|---|---|
| | | |
| tests | | |
| docs | | |

## Checks
- Data or schema changes, and migration of existing data:
- Security (auth, input, secrets):
- Platforms or environments affected:
- Effect on existing users:

## Risks
- What could go wrong, and how we'd notice

## Verification plan
- Unit:
- Integration / end-to-end:
- Manual checklist (owner):

## Rollback
How to undo it if it's bad after merging (revert the PR? data migration?).

## Wrap-up list
Filled in while building, reviewed once at the end: choices made, keys and access needed (and the stand-in used), manual checks, release steps, what can't be rolled back.

## Out of scope
What this slice deliberately doesn't do.
