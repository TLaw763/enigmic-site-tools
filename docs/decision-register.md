# Decision register

One row per decision. This is the project's memory of *why*. Read it at the start of every session; check it before suggesting anything that might contradict a past choice.

## How to use

- **Status:** `Open` (needs deciding) · `Proposed` (assistant's recommendation, not yet accepted) · `Accepted` · `Deferred` (on purpose, with a revisit trigger) · `Superseded by D-NNN` · `Amended` (keep the old text and add the amendment with its date).
- **Proposed is not permission.** Don't build on a decision until it's `Accepted`.
- **Owner's words:** record a short quote of what the owner said when deciding, with the date.
- **Consequences:** what the choice results in. What it enables, what it rules out, its cost to reverse, and which phases or files it affects.
- **Revisit when:** the concrete trigger that should reopen it (for example "a second user signs up", "the free tier runs out").
- Big or hard-to-reverse decisions also get an ADR in `adrs/`; link it in the last column.
- Never delete a row. Supersede or amend it.

Drafted 2026-12-13 from the release plan and the repo history (plan decisions D1 to D4 of 2026-12-09 are D-001 to D-004 here). "owner, date" means the owner chose it in that session.

## Register

| ID | Decision | Status | Chosen option | Owner's words (date) | Consequences | Revisit when | ADR / link |
|---|---|---|---|---|---|---|---|
| D-001 | Visibility | Accepted | Public repo | owner, 2026-12-09 | Releases and the updater work without a token | | |
| D-002 | Licence | Accepted | GPL | owner, 2026-12-09 | [LICENSE](../LICENSE) | | |
| D-003 | Scope of 1.0 | Accepted | Monitoring and migration modules, plus the extras, in 1.0 | owner, 2026-12-09 | | | [SPEC §0](SPEC.md) |
| D-004 | Migration module default | Accepted | Off by default; README documents how to switch it on | owner, 2026-12-09 | A site can't be migrated by accident | | [SPEC §0](SPEC.md) |
| D-005 | Stack and minimum versions | Accepted | PHP 8.0+, WordPress 6.4+, single site; separate PHP 7.4 build per release | project history | | A host drops PHP 7.4 | [RELEASING](RELEASING.md) |
| D-006 | Replaces the two older plugins | Accepted | Site Tools takes over Audit Helper and Migration: activating it deactivates them and keeps their settings | owner, 2026-12-09 | Older plugins are retired; their repos stay as history | | [SPEC §0](SPEC.md) |
| D-007 | Project system | Accepted | Run this repo on the project kit | owner, 2026-12-13 | | | |
