---
description: Lay out a decision with options, consequences and a recommendation, then record the owner's choice
---
The owner wants to decide: $ARGUMENTS

1. Check `docs/decision-register.md` first. If this is already decided, show the existing entry and ask whether to amend it.
2. Present it in the format from `docs/process/decisions.md`: why now · options (3 at most, each with **results in**, **cost to reverse**, **affects**) · your recommendation tied to this project's goals and constraints · what happens if deferred.
3. When the owner answers, record it immediately: register row (status, choice, owner's words with today's date, consequences, revisit trigger); an ADR if it's architectural or hard to reverse; update affected tracker items and docs.
4. Confirm in one line: "Recorded as D-0NN (Accepted). <what is unblocked>."
