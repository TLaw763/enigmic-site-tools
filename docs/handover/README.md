# Handover

Docs for someone who didn't build this project and has to run, change or take it over: a developer, a client's team, or a fresh assistant session with no memory. Who that is, and how deep this goes, is D-009.

**Rule:** a handover doc is updated in the same PR as the change that makes it wrong. A stale handover doc is worse than none.

## What goes here

Start with the files the audience needs; not every project needs all of them.

| File | Answers |
|---|---|
| `overview.md` | What is this, who uses it, what are the main parts, where does it run? One page, links to the rest. |
| `getting-started.md` | From a clean machine to running it locally and running the tests. Every command copy-pasteable. |
| `operations.md` | Deploying, rolling back, backups and restore, secrets (*where* they live, who holds them), monitoring, scheduled jobs, renewals (domains, certificates, accounts). |
| `integration.md` | For APIs or libraries: how another app uses it (auth, endpoints or functions, errors, limits, versioning). |
| `decisions-digest.md` | The 5–10 decisions a newcomer must not undo by accident, linking to the register. |
| `known-issues.md` | What's broken or fragile, and the workaround. |

`docs/architecture.md`, `docs/decision-register.md` and `context/environment.md` stay the sources of truth. Handover docs summarise and link to them rather than copy them.

## The clean-room check

Proves the docs are enough, before the handover and at each release.

1. Start a fresh session (a new assistant session with no memory, or a person who hasn't worked on it), on a clean checkout.
2. Give them **only** `docs/handover/` and the repo. No chat history, no help from the owner.
3. Give them a small, realistic task from [the check template](../templates/handover-check.md): get it running, run the tests, make a small change and ship it as a PR, or answer three operations questions ("how do I restore yesterday's backup?").
4. Record every place they got stuck, guessed, or had to read code that the docs should have explained.
5. Fix the docs (and anything wrong in the code they exposed), then run the check again on what failed.

Record the result as a session note (`docs/session-notes/YYYY-MM-DD-clean-room-check.md`) and link it from the phase-gate record. The release phase's exit gate needs a passed check (see the roadmap).
