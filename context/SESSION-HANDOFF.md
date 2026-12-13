# Session handoff

**Last updated:** 2026-12-13 · **Latest session:** _none yet_

> Rules for this file (assistant):
> - **First thing next session** always holds concrete, ordered steps (file, command, decision), never "continue the work".
> - Session blocks go newest first. Keep only the latest **two** here; move older ones to `docs/session-notes/YYYY-MM-DD-<topic>.md` and add a link under **Archive**.
> - Use absolute dates, PR numbers and commit SHAs. Record the owner's decisions in their own words (short quotes) *and* in the decision register.
> - Mark each item as **verified**, **not verified (why)** or **not done**.

## First thing next session

1. Ask the owner which sites still run the older plugins (T-001).
2. Otherwise start T-002 (Enigmic Monitor change) on a branch in the Monitor repo.

## Sessions

<!-- Copy this block to the top of this section at the end of each session.

### YYYY-MM-DD: <topic> (<machine>)

**Shipped**
- PR #N `<title>`: merged `<sha>` / open, waiting for review / draft

**Verified**
- <what ran and its result, e.g. "Build and typecheck clean; 14/14 unit tests passed">

**Not verified**
- <what didn't run and why, e.g. "Not checked on a phone: the owner will test tomorrow, checklist in PR #N">

**Owner decisions** (also in the register)
- D-0NN: "<owner's words>"

**Open / next**
- <items, with T-ids>

-->

### 2026-12-13: project kit adopted

**Shipped**
- Branch `docs/project-kit`: status, handoff, decisions D-001 to D-007, tracker T-001 to T-003. PR open.

**Verified**
- `bash scripts/check-context.sh` passes.

**Not verified**
- No plugin code changed; CI runs on the PR.

**Owner decisions**
- D-007: put the repo on the project kit.

**Open / next**
- T-001 to T-003.

## Archive
- _none yet_
