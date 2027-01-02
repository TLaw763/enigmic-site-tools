---
description: Only the items waiting on the owner: decisions, reviews, manual checks, merges
---
List **only** what is waiting on the owner, one line each, sorted by how much work it blocks:

- Open or Proposed decisions (with your recommendation in a few words), and Deferred decisions whose revisit trigger has fired
- PRs ready for review or merge (number, title, CI state, what to test)
- Findings to review in `docs/findings.md` (how many, and the worst one; `/grill findings`)
- Manual checks to run (tracker items in `owner-test` or marked `Owner`, with the checklist link)
- Questions you're blocked on
- Anything with a date (rollback clean-ups, deadlines, expiring things)

Check `gh pr list` and CI, not only the files. If nothing is waiting, say so in one line. $ARGUMENTS
