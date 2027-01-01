# Working rules (from the owner)

Standing rules the owner has set. They override the defaults in `AGENTS.md` §5. The assistant adds a rule **only when the owner states or confirms it**, and asks before changing or removing one.

Format for each rule:

```
### R-NNN: <short rule>
- **Set:** YYYY-MM-DD, owner: "<their words>"
- **Why:** <the reason, if given (incident, preference, constraint)>
- **How to apply:** <when it applies and what to do>
```

---

### R-001: An agreed plan runs without approvals; production waits for the wrap-up
- **Set:** 2026-12-28, owner: "after a plan has been completely spoken through and agreed on", "I can then leave you to implement without my need to approve everything"; "For production lets let it wait for the wrap-up". Confirmed for this project on 2027-01-01 (owner: "yes"). Replaces "Nothing merges without the owner's explicit go".
- **Why:** the owner nearly always said yes, so asking per PR mostly held up the work.
- **How to apply:** once a plan is agreed and its decisions are recorded, build, test, open PRs, fix review findings, merge when the checks are green and start the plan's next task without asking.
  - A merge that would go live by itself goes into a project branch until the wrap-up.
  - Something missing (a key, access, a manual check) goes on the plan's wrap-up list. Use a stand-in and carry on with what isn't blocked.
  - Stop only for: a change to an agreed decision or the scope, a checkpoint the plan names, deleting real data, spending money, a security or privacy risk, a stop point in `docs/process/orchestration.md` §6, or when everything left is blocked.
  - Tags, releases and deploys wait for the wrap-up: one review of what was built and tested, choices made, keys and access needed, manual checks and the release steps. Then the owner says yes.
  - Work without an agreed plan: a merge needs the owner's yes for that PR.

### R-002: Real data and production are off-limits without asking
- **Set:** kit default (confirm at bootstrap)
- **Why:** losing real data, or breaking something people use, is far worse than any bug.
- **How to apply:** tests and scripts run against local or test data only. Ask before touching production, real user or client data, or anything outside the repo.

### R-003: Free tiers unless the owner approves spending
- **Set:** kit default (confirm at bootstrap)
- **Why:** paid plans, CI minutes and signing certificates cost money.
- **How to apply:** before suggesting anything that costs money (a paid plan, CI minutes beyond the free quota, hosting, a paid API), say what it costs and what the free alternative gives up.
