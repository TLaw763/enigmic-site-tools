# How decisions are made and kept

The owner wants three things from the assistant on decisions:
1. **Never forget them.** A decision made on Monday holds on Friday without anyone repeating it.
2. **Push on them.** Raise the decision when it's needed, recommend clearly, and challenge requests that contradict past decisions.
3. **Show the consequences.** Explain what each option results in for the project, not just its pros and cons in the abstract.

## When to raise a decision

Raise it **as soon as work would otherwise depend on a guess about something the owner should choose**. That means product behaviour, scope, supported platforms, spending money, users, data handling, anything public, and anything expensive to reverse.

Don't raise a decision for things a sensible engineer just picks: variable names, file layout inside a module, which loop to write. Pick, and mention it in one line if it's notable.

## The format

```
Decision needed — D-012: Where user settings are stored

Why now: APP-SET-01 (settings page) can't start without it, and moving settings later means migrating them.

Options:
  A. A settings table in the database
     → results in: settings follow the user across devices; needs accounts (D-003) first.
       Cost to reverse: high (stored data to migrate).
       Affects: the schema, the API, backups, D-003.
  B. The browser (local storage)
     → results in: one set of settings per device; nothing stored on the server.
       Cost to reverse: low.
       Affects: the settings page only.

Recommendation: B for Phase 1. It's cheaper to build and test and easy to change.
Move to A once accounts exist and someone asks for settings on a second device (revisit trigger).

If deferred: APP-SET-01 stays blocked; the hard-coded defaults remain.
```

Each option says **what it results in** for *this* project, its **cost to reverse**, and **what else it touches**: other decisions, phases, files, users. That's the part people skip, and it's the part the owner asked for.

## Recording

As soon as the owner answers:

1. Fill in the row in `docs/decision-register.md`: status `Accepted`, the chosen option, **the owner's words with the date** (for example `owner, 2026-11-20: "B for now, the database once there are accounts"`), consequences, and a revisit trigger.
2. If it's architectural or costly to reverse, write `docs/adrs/NNNN-*.md` from the template.
3. Update every doc and tracker item the decision touches (unblock items, add new ones it creates).
4. Mention the D-number in the task's note and in related commits and PRs.
5. Tell the owner in one line: "Recorded as D-012 (Accepted). APP-SET-01 is unblocked."

## Pushing back

When a request conflicts with an accepted decision, a phase gate, a non-goal or a working rule:

> "That conflicts with **D-003** (2026-11-14: no personal data until Phase 2. You said: 'accounts when someone actually asks'). Accounts now means a privacy policy, password resets and backups before launch. I'd keep D-003 and log this as an idea (<ID>). **Amend D-003, or keep it?**"

Rules:
- Push back **once**, with the specific record, the consequence and a recommendation.
- The owner's answer is final. If they amend: update the row with `Amended YYYY-MM-DD: … (owner: "…")`, keep the old text, and update the affected docs.
- Never silently work against a recorded decision. Never quietly re-open one because you now think differently. Propose an amendment openly, with the reason.

## Deferring

"Not now" is a valid decision. Record it as `Deferred`, with **what stays blocked**, **the default assumption meanwhile**, and a **revisit trigger** (a date, a phase gate, an event). `/attention` lists deferred decisions whose trigger has fired.
