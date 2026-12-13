## What and why
<!-- 2–4 sentences: the behaviour change and the reason. -->

**Tracker:** T-…  **Decisions:** D-…  **Phase:** …

## Changes
<!-- Bullets per area. -->

## Verification
<!-- Quote real results. Say what was NOT covered and why. -->
- Static (build, typecheck, lint):
- Unit:
- Integration / end-to-end:
- Manual: ⏳ owner to run the checklist below
- Not covered:

## Manual checklist (owner)
<!-- From docs/templates/manual-test.md. Include where to check and what to expect. -->
| # | Step | Expected | Result |
|---|---|---|---|
| 1 | | | |

## Risk and rollback
<!-- What could break; how to undo (revert this PR? data migration?). -->

## Checklist
- [ ] Builds, typechecks and lints clean
- [ ] Tests added or updated for the behaviour change
- [ ] Docs updated (architecture, handover, README) if affected
- [ ] `bash scripts/check-context.sh` passes
- [ ] No secrets, build outputs or real data committed
- [ ] Tracker item set to `review` / `owner-test`
