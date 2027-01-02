# The grill: agreeing the plan and the ranking

A focused round of questions to the owner, before the plan is written. It ends with two things the owner has said yes to: what will be built, and what comes first.

## When
**Required** for:
- **a new project:** it's the interview and ranking in [bootstrap.md](bootstrap.md);
- **a large plan:** one that is split into several tasks, or adds a component, a phase or a new direction. Record it in the plan's **Grill** line;
- **a project whose tasks get new IDs:** only the ranking part.

**Not for** a small task or a bug: that gets a priority and goes to the bottom of it.

It comes after the short idea check (AGENTS.md §2), which decides whether to do it at all. Don't ask those things again.

## How
1. **Look first.** Read the code, docs and decisions. Ask only what they don't answer.
2. **Ask a few questions at a time,** the ones that change the most first. Give each one your recommendation and what the alternatives result in, so that "yes" is a full answer.
3. **Cover:** the result and how we'll know it works; what it must not do; choices that are expensive to undo; what's missing or needed from others; what can wait.
4. **Push back** on vague answers and on clashes with accepted decisions. Name the D-number.
5. **Stop** when the answers no longer change the plan. Record decisions in the register, in the owner's words.

## The ranking
Show the tasks in one table, in the order you suggest, with a reason for each place. The owner confirms:
- the project code and the areas ([naming.md](naming.md));
- each task's **priority**, and what it **needs** first;
- the **order within a priority**.

Then write the rows in [../tracker.md](../tracker.md) in that order and put the date in **Ranking agreed**. Run `bash scripts/next-task.sh` and check that it names the task the owner expects.

What's stored is the priority, needs, dates and order, never a rank. The next task is worked out from them each time, so the ranking doesn't go stale when something is finished or blocked. Something urgent can go ahead of a higher priority; the script then says that it jumped, and why.

## Reviewing findings
`docs/findings.md` holds the bugs, gaps and issues that agents noticed and didn't fix ([orchestration.md](orchestration.md) §4). Review them with the owner when a run reaches its milestone, or when its session ends (`/grill findings`). If the owner has no time, they stay in the file, and every pickup mentions them.

1. **Prepare.** Merge duplicates, drop what has been fixed since, and group what belongs together: same area, same cause. A quick look to confirm a finding is fine; fixing isn't.
2. **Show one table,** the most harmful first: the findings, who notices and when, the size of the fix, and what you'd do: **fix**, **add to** an open task, **accept** as a known limit, or **drop**.
3. **Ask** about the ones where the owner's answer matters: what should happen instead, whether it's worth fixing, how soon. A few at a time, each with your recommendation. The clear ones get one yes together.
4. **Record it.**
   - **Fix:** one task for each group, not for each finding, so that one session can take it. A row in the tracker (type `fix`, an ID in its area, the agreed priority, at the bottom of it unless the owner says otherwise) and a note, `docs/tasks/<ID>.md`, with the evidence, what should happen and the **proof needed**.
   - **Accept** or **drop:** the reason. A known limit that people will meet also goes in the docs.
   - Move every reviewed finding to **Reviewed** with its outcome, so nobody reports it again.
5. **Stop there.** The fixes get their own session: `pick up <ID>`. What that session notices outside its task is logged the same way.

## Changing it later
The assistant suggests; **the owner decides**. Change an open task's priority, urgency, due date or place in the list only after a yes, then update **Ranking agreed**. A new task goes to the bottom of its priority until the owner says otherwise. Recording facts isn't re-ranking: a status, a branch, a need that turned up.

Ask what's behind the change, and use what fits:

| The owner means | Change |
|---|---|
| It matters more, or less, than other work | **Priority** |
| There's a deadline, or it's pressing now | **Due** or **Urgency** |
| It has to wait for something | **Needs** |
| I'd just rather have this one first | **Its row**: move it up within its priority |
| Only this one, next | **Pin** |
