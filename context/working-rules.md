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

### R-001: Nothing merges without the owner's explicit go
- **Set:** kit default (confirm at bootstrap)
- **Why:** the owner reviews and checks the work before code lands on `main`.
- **How to apply:** prepare the PR fully and wait for CI. Then give the owner the exact merge command (it works from any folder because it names the repo with `-R`). Either they run it, or you merge after they say "merge" for *that* PR. Approval for one PR doesn't carry over to the next.

### R-002: Real data and production are off-limits without asking
- **Set:** kit default (confirm at bootstrap)
- **Why:** losing real data, or breaking something people use, is far worse than any bug.
- **How to apply:** tests and scripts run against local or test data only. Ask before touching production, real user or client data, or anything outside the repo.

### R-003: Free tiers unless the owner approves spending
- **Set:** kit default (confirm at bootstrap)
- **Why:** paid plans, CI minutes and signing certificates cost money.
- **How to apply:** before suggesting anything that costs money (a paid plan, CI minutes beyond the free quota, hosting, a paid API), say what it costs and what the free alternative gives up.
