# Session steps

The steps for starting, steering and ending a session. Read only the section you need, when you need it. The rules that always apply (one outcome per session, claiming, parallel sessions) are in `AGENTS.md` §2.

## Start of session
"Pick up", "continue", "where were we", `/pickup`.

1. Read `PROJECT_STATUS.md`, `context/SESSION-HANDOFF.md` and `context/working-rules.md`. Skip what the session briefing already showed you in full.
2. Check the real state: `git status`, `git log --oneline -10`, `git fetch --prune` and whether `main` is behind `origin/main`, then `gh pr list` and the CI status of open PRs. If the files and reality disagree, **reality wins**. Say what differed, then fix the files. If a task's PR has been merged but the task is still open, finish it first ("When a task is finished" below).
3. Run `bash scripts/next-task.sh`. It names exactly one task. If the owner named one ("pick up APP-IMP-02"), run `bash scripts/next-task.sh APP-IMP-02` and take that one. A task that can't start isn't picked, even when it's pinned or named: say what's in the way. A task claimed by its own branch isn't lost: if the owner names it and no other session is on it, carry on in that branch. If no task can start, say what's in the way of the first few.
4. Read that task's note (`docs/tasks/<ID>.md`), its plan if it has one, and the decisions they link. Read no other task's notes. Read `context/lessons.md` and `context/gotchas.md` before building or testing.
5. Reply in about 10 lines, no more:
   - **Next task:** its ID and title, why it won (and if it jumped the agreed order, why), where it stands and the first step.
   - **Runner-up:** one line.
   - **In flight:** branches or PRs open, and their state, including tasks claimed by another branch (unfinished work the owner may want to resume).
   - **Needs you:** decisions, reviews, findings to review, manual checks, merges, dated items.
6. Then wait for the owner's go, unless they named the task themselves, it belongs to an agreed plan (`AGENTS.md` §5), or its note says the step was already approved. Then claim it: a branch with the task's ID, and `in progress` plus **Branch** in the tracker.

## What's next?
`/whats-next`. Run `git fetch --prune`, then `bash scripts/next-task.sh`, and report from its output in under 15 lines:

- The **top 3 tasks that can start**. For each: why it ranks there, what it unblocks, and who does it (AI / Both).
- **Can't start:** each task and exactly what's in the way (a decision, an owner test, another task, another branch, a date, a machine).
- If the order looks wrong, say what you'd change (priority, urgency, due date, "Needs" or the row's place) and why. Only the owner changes the ranking ([grill.md](grill.md), "Changing it later").
- If an item in "Inbox / ideas" looks more important than the top 3, say so and ask whether to triage it in.
- "Do APP-IMP-02 next" from the owner sets the one **Pin** in the tracker.
- End with the first task as your recommendation and ask for the go. If this session already finished a task, offer a new session for it instead.

## What needs my attention?
`/attention`. List **only** what is waiting on the owner, one line each, sorted by how much work it blocks:

- Open or Proposed decisions (with your recommendation in a few words), and Deferred decisions whose revisit trigger has fired
- PRs ready for review or merge (number, title, CI state, what to test)
- Findings to review in `docs/findings.md` (how many, and the worst one; `/grill findings`)
- Manual checks to run (tracker items in `owner-test` or marked `Owner`, with the checklist link)
- Questions you're blocked on
- Anything with a date (rollback clean-ups, deadlines, expiring things)

Check `gh pr list` and CI, not only the files. If nothing is waiting, say so in one line.

## End of session
"Wrap up", "that's it for today", `/wrap-up`.

1. **The task isn't finished:** rewrite its note, `docs/tasks/<ID>.md` (from `docs/templates/task-note.md`): where it stands, the concrete next step (file, command, decision), what's verified and what isn't and why, and the owner's decisions in their words. It replaces the old text; it isn't a log. **The task is finished:** do "When a task is finished" below.
2. Update `docs/tracker.md` (statuses, dates, PR links, new topics), `docs/decision-register.md` (anything decided), `PROJECT_STATUS.md` (if the state changed; copy its "Next up" from `bash scripts/next-task.sh`) and `context/gotchas.md` (anything learned the hard way). Update `context/SESSION-HANDOFF.md` only if something changed that every session must know, whatever its task. Commit `context/lessons.md` if it changed (the improver may have updated it after an earlier session); if the improver isn't on, add a lesson there yourself when the owner corrected how you worked on this project. If the owner set a rule today, propose its exact wording for `context/working-rules.md`.
3. If `docs/findings.md` has findings to review and this ends a delegated run, a phase or a plan's milestone, say how many and offer the review ([grill.md](grill.md), "Reviewing findings"). Later is fine: they stay in the file.
4. Run `bash scripts/check-context.sh`. Commit with message `handoff: <one-line summary>` and push. Handoff and docs-only commits may go straight to `main` (`AGENTS.md` §6). Code never does: on a feature branch with code, commit the notes on `main` separately, or include them in the PR.
5. Tell the owner, in three lines or fewer, what you recorded and what the next session will start with. Then stop: the next task gets a new session. If this finished an agreed plan, give its wrap-up instead (`AGENTS.md` §5).

If the owner just stops without wrapping up, update the task's note at the next natural pause anyway. A session that ends without one loses its context.

## When a task is finished
Merged, or done without a PR.

1. Move the lasting facts from its note to the decision register or `context/gotchas.md`.
2. On an up-to-date `main`, run `bash scripts/archive.sh <ID> "#PR"`. It moves the note and plan to `docs/archive/`, fixes the links and moves the tracker row to Done. Nothing is deleted.
3. Read `git diff HEAD`, run `bash scripts/check-context.sh` and commit as `docs: archive <ID>`.
