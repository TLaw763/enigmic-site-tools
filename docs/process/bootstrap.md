# The bootstrap session

Turns a freshly installed kit into **this** project. About an hour; it can stop and resume, because results are committed after each step. Start it with `/bootstrap` in Claude Code, or tell any assistant: "Read AGENTS.md and docs/process/bootstrap.md, then run the bootstrap session with me."

**For an existing codebase**, read before you ask at every step: the README, existing docs, `git log --oneline -30`, open issues and PRs, the package or build files. Draft from what you find and ask the owner only to confirm or correct.

**If planning already started before the kit was installed** (an earlier conversation, a plan document, notes), draft every step from that first and ask only to confirm, fill gaps or correct. Don't make the owner say it twice.

Write results into the files as you go. Commit after each step with `docs: bootstrap step N: …`. If the session was interrupted, check the bootstrap task's note in `docs/tasks/` (if there is one) and `git log` to see which steps are done, and continue from there.

## Step 1: Machine check
Run read-only version checks for the tools this project needs (`git`, `gh auth status` showing the account name only, language runtimes, package manager, Docker if used) and fill in `context/environment.md`. Report anything missing with the exact install command. **Don't install anything without asking.**

## Step 2: Interview (the grill, part 1)
Required, and done the way [grill.md](grill.md) describes. The idea check before setup already covered whether to build it; use those answers.

Ask a few at a time and write the answers into `docs/product-scope.md` in the owner's words:
1. What is it, in one sentence? What problem does it solve, and for whom?
2. Walk me through using it, start to finish.
3. What do people do today instead, and what goes wrong?
4. Who uses it: just you, a client, a team, the public?
5. What must it **not** do (non-goals)? What's tempting but out of scope?
6. How will you know it's working and worth it?
7. Constraints: deadline, budget (free tiers only?), hosting, licensing, client rules?
8. What are the lasting parts of the work? They become the areas in task IDs ([naming.md](naming.md)). Confirm the project code from `docs/tracker.md` too. To change it, replace it there, in `PROJECT_STATUS.md` and in `context/SESSION-HANDOFF.md` now, before more tasks exist.
9. What exists already: code, designs, notes, older projects this builds on? (Check `inbox/`.) For each older project: is it a **feature reference only** (write new code) or a **code source**? Record that as a decision.

Push vague answers until they're testable: "make budgeting easier" becomes "see what's left to spend this month in one screen, with no charts".

## Step 3: Sort the inbox
For each item in `inbox/`, propose where it goes (`inbox/README.md`) in a short table. The owner confirms, then move the content. Delete only on the owner's OK. For an existing repo, also bring existing TODO lists, issue backlogs and decision notes into the tracker and register, with links back.

## Step 4: Starter decisions
Go through [starter-decisions.md](starter-decisions.md) one at a time in the format from [decisions.md](decisions.md). Record each in the register as soon as it's decided, with the owner's words and today's date. Write ADRs for D-001 and, if anything persists, D-003. Confirm or adjust working rules R-001 to R-003, then ask: "Any other standing rules for how I work?"

## Step 5: Plan and ranking (the grill, part 2)
- Draft `docs/architecture.md` from the decisions.
- Adjust `docs/roadmap.md` phases and gates to this project.
- Break Phase 0 and the start of Phase 1 into tracker items, each with an area, priority, urgency, who does it and what it needs first.
- **Agree the ranking with the owner; don't skip this.** Show the tasks in your suggested order, with reasons, and let the owner confirm or change it ([grill.md](grill.md), "The ranking"). Write the rows in that order, put the date in **Ranking agreed**, and check the result with `bash scripts/next-task.sh`.
- Fill in `PROJECT_STATUS.md` and the project's `README.md`.
- Put the real build and test commands into `context/environment.md`, `testing-and-verification.md`, `.claude/settings.json` (allow list) and `.github/workflows/ci.yml`.

## Step 6: First handoff
Run the end-of-session steps ([sessions.md](sessions.md)): archive the bootstrap task (`bash scripts/archive.sh <ID> -`), rewrite the handoff as a short project summary, tracker, status, `bash scripts/check-context.sh`, commit, push. Tell the owner:

> "Next time, open a session in this folder and say 'pick up where we left off'."

## Check it worked
Open a fresh session and say only **"pick up where we left off"**. The reply should name the phase, the last thing done, what's in flight, what needs the owner and exactly one next task, with nothing explained again. If something's missing, fix the file that should have held it.
