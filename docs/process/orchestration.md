# Orchestration: who does the work, on which model

Read this before you start another agent (subagent, delegate, reviewer, extra session), and when you plan work that might need one. You are the **coordinator**: you own scope, decisions, sequence and acceptance.

The aim is the most correctly finished work from the owner's existing subscriptions. Quality comes first: never drop a check or a review to save usage. `context/working-rules.md` and stricter project rules on review, merging, security and releases win over this file. Three limits are defaults that an owner can change there: see §6.

## 1. Choose a mode

Delegation is not the default. Look at scope, complexity, risk, the components touched, the knowledge needed and how the result will be verified. Then pick the simplest mode that fits, and say which in one line.

| Mode | For | Who |
|---|---|---|
| **A. Direct** | Admin, docs, tracker, simple investigation, small mechanical changes, CI and repo status, isolated fixes | You. No builder |
| **B. Bounded delegation** | A clearly scoped feature or PR with acceptance criteria that gains from its own context | One builder, then one independent reviewer |
| **C. Specialists** | Complex architecture, security, sign-in and permissions, data integrity, hard cross-repo dependencies, a defect that has resisted a real attempt | B, plus only the specialists you can justify |

- If a command or an existing script answers it, run that. Don't start an agent for it.
- Don't create a planner, researcher, builder, tester and reviewer for every task.
- Work in sequence: one active delegate at a time. Run delegates in parallel only when the work is truly independent, there's a clear benefit and the owner agreed, for this work or with a standing yes (§6).
- Some tools let you delegate only when the owner asks. Then ask once, naming the mode, the agents and their models. An agreed plan that names them is already the go.

## 2. Choose the model and the effort

They are two separate controls. Use the lowest of each that suits the work.

| Work | Tier | Effort |
|---|---|---|
| Lookups, simple research, simple docs | small | low |
| Mechanical changes, simple isolated fixes | light | low |
| Coordination, bounded implementation, mechanical or narrow review | standard | low |
| Changes to behaviour, parsers, complex interactions, cross-package work, and reviews of these | standard | medium |
| Security, sign-in, permissions, identity, destructive operations, data integrity, other truly high-risk work | flagship | medium |

| Tier | Claude | OpenAI | Gemini |
|---|---|---|---|
| small | Haiku 5.5 | GPT-6 Luna | Gemini Hydrogen or Carbon |
| light | Sonnet 5.6 | GPT-6.1 Terra | Gemini Hydrogen or Carbon |
| standard | Sonnet 5.6 | GPT-6.2 Sol | Gemini Neon |
| flagship | Opus 5.6 | GPT-6.3 Astra | Gemini Neon |

Gemini Neon fills two tiers. For flagship work, use it at high effort where the owner's limits allow that (§6), otherwise at medium.

Model names as of 2027-01-01. The tiers are the rule; the names go out of date. Check what the machine offers before the first delegation (T3 Code: `orchestrator_capabilities`). When a newer model replaces one here, tell the owner and update this table.

- **Name the model and the effort in every delegation.** Left out, many tools use your own model or a default that's higher than the work needs. An agent that always inherits your model (a Claude Code `fork`) is wrong for cheaper work.
- If a tool can't set one of them, say so before you start the agent.
- **Flagship is never the default, and never a silent substitute.** If the model you chose isn't available, use another one in the same tier if the owner already uses that provider. Otherwise stop and ask.
- **Never send work to a provider that is signed out, switched off or known to be out of its allowance.** Known means the tool's list, an error or the owner said so. One quick look before you delegate is fine; don't keep checking.
- Effort above medium needs the owner's explicit yes, unless their delegation limits allow it (§6).
- You usually can't change your own model mid-session. Recommend standard tier, low effort, for the next coordinator session.

**Escalate** for a shown capability limit, a specific unsolved problem, unexpected architectural complexity, a substantive review finding or a real safety risk. Slow progress alone isn't a reason. From low, raise the effort to medium first and keep the model. When medium isn't enough and their delegation limits don't cover it, ask the owner: higher effort, or the next tier up? Say which you'd pick and why. Pass on what's already been found. Once the hard part is solved, go back down.

**Two failed attempts at the same problem: stop.** Get a fresh diagnosis from the evidence, by someone who didn't make the attempts if you can. Try once more, based on it. If that fails too, go to the owner with the evidence and a recommendation. On a delegated PR the limit on corrections (§6) comes first: a second round of corrections stops for the owner, unless their delegation limits say otherwise.

## 3. Brief, then leave it alone

A brief holds only what the agent needs, written compactly:

```
<ID> <title> | builder / reviewer / specialist
OUT: <what is true when it's done>
AC: <testable list, one per line, every condition and number in full>
READ: <files and docs, with sections or lines; no more>
RULES: <D-NNN, R-NNN and what each means here; what not to touch>
NOT: <out of scope>. Other bugs/gaps: report, don't fix or investigate
VERIFY: <exact commands and checks>
REPORT: compact, in the form below. No transcript
```

The report comes back the same way:

```
DONE / BLOCKED / PARTLY <ID>
CHG: <file: what changed>
PASS / FAIL: <command: result, the key output quoted>
UNVERIFIED: <what, why>
Q: <open questions, and what you assumed>
SEEN: <outside the scope: file:line, what; confirmed or not>
```

**Compact means fewer words, not a code.** Use fragments; drop filler, politeness and anything the files already say. Keep paths, IDs, commands, numbers, error text and words like "not", "only" and "unless" in full. No invented abbreviations or symbols: a brief that's misread costs a whole correction round, far more than the words saved. If a line could be read two ways, write the sentence.

This is for briefs, reports and follow-ups between agents only. **Whatever a person reads stays in plain English:** results to the owner, task notes, plans, the tracker, findings, decisions, commits, PRs and docs. You turn an agent's report into that; don't paste it in.

Start the agent's name with the task and role (`APP-IMP-02 builder`, `APP-IMP-02 reviewer`), so the owner can find its usage later.

Save your own context:
- Don't redo a delegate's investigation, implementation or review, and don't routinely read its whole transcript.
- Don't poll, and don't repeat a summary when nothing changed.
- Step in for a decision, an exception, a blocker or acceptance.
- Load a long or historical document only when the task needs it.
- Pick an agent type that starts small where the tool has one. For read-only searches in Claude Code that's `Explore`: it doesn't load the instruction files, so put any rule it needs in the brief.

## 4. Independent review

- **When you coordinate delegates, every code PR gets an independent reviewer**, including code you wrote yourself. So does any high-risk change (flagship row above), in every mode. Other work you do alone follows AGENTS.md §6.
- Independent means the reviewer didn't write or design the change.
- The reviewer checks the acceptance criteria, the diff, behaviour, regressions, security and data integrity, test coverage and the evidence. They may read more wherever correctness depends on it.
- Findings come back as **one** list, each marked **blocks** or **log** (below). Only what blocks goes back: to the same builder, and the same reviewer checks it. Don't start new agents for small corrections.
- All required checks pass on the **final** commit. Any later change needs the affected checks and the acceptance again.

### Found along the way: fix it or log it

Agents notice bugs, gaps and issues in everything they read. Fixing them as they turn up is how a run loses its time. This applies to delegates, and to you when you build an agreed plan yourself.

**It blocks, so fix it now,** only when one of these is true:
- an acceptance criterion isn't met, or a required check fails because of this change;
- this change itself loses data, opens a security or privacy hole, breaks something that worked, or gives wrong results in normal use;
- the task can't be finished without it. Then make the smallest fix that unblocks it, and log the rest.

**Everything else is logged, not fixed:** faults that were there before, gaps in other parts, a wrong result only in a rare case the criteria don't name, small polish, better ways to do it. When the PR goes back for something that blocks anyway, a small fault in the lines it changed can go along. A finding never adds an acceptance criterion.

- **You write it down, in `docs/findings.md`.** Delegates only report. Write what they saw and where; don't investigate further, and don't start an agent for it. Say so if it isn't confirmed. Commit it to `main` as `docs:`, so it doesn't wait for a PR.
- **Don't make tracker tasks of them yet.** The owner reviews them first.
- **Can't wait:** live data being lost, or a security or privacy hole people are exposed to now. Tell the owner straight away. They decide whether it interrupts the work.
- **The review** comes when the run reaches its milestone (the plan's wrap-up or the end of a phase), or when the session ends before that: `docs/process/grill.md`, "Reviewing findings". What the owner wants fixed becomes tasks, and a separate session fixes them.

## 5. Sessions

- Start a fresh coordinator session for a new, independent piece of work, or when the context has grown out of proportion. If your tool shows the size, past about 150k tokens a finished task is the moment to hand over; don't measure it yourself (§7). Don't load old conversations: the repo files are the record.
- In Claude Code, `.claude/settings.json` makes long sessions summarise themselves earlier (`CLAUDE_CODE_AUTO_COMPACT_WINDOW`, in tokens; it acts about 30k below the number). An agreed plan can therefore run on in one session. Keep the task's note current, and read it again after a summary.
- A change of session doesn't mean starting over. Hand over through the task's note: decisions, current state, what's left, blockers.

## 6. Stop and ask the owner

These also stop an agreed plan (AGENTS.md §5). Save finished work first (commit, push the branch, update the task's note), and start no new delegates.

- A provider reaches its usage limit (*default*). Don't switch provider to get around it, and don't treat a reset as the go to resume paused work.
- Something still blocks after one round of corrections on the same PR (*default*). What doesn't block is logged and never needs a second round (§4).
- The attempt after a fresh diagnosis failed too (§2).
- High-risk work turns up that the plan didn't expect.
- Medium effort isn't enough (*default*, §2).
- The right model or effort can't be selected (§2).
- A blocker prevents finishing safely, or the agreed scope is done.

**Changing a default.** The three limits marked *default* are the owner's to set, in one place: a rule called "Delegation limits" in `context/working-rules.md`. An owner who wants the same everywhere can put that rule in their own instructions for all projects; a project's rule wins over it. Follow what it says instead of the default. It can also hold a standing yes to parallel delegates (§1). A limit it doesn't mention keeps its default, and nothing else in this file changes. Keep the rule to these named points: a general "my rules win" would also switch off later improvements to this file. For example:

```
### R-NNN: Delegation limits
- **Set:** YYYY-MM-DD, owner: "<their words>"
- **Provider out of allowance:** move to the next available provider the owner already uses, same tier, and carry on.
- **Effort above medium:** high effort, or the next tier up, is allowed for substantial planning and hard problems.
- **Second round of corrections:** fix only unsafe or wrong results, log the rest in `docs/findings.md` and carry on.
- **Parallel delegates:** yes, for independent parts, when it clearly saves time.
```

## 7. Usage is checked afterwards, not during

No token counting, usage polling, ledgers, monitoring scripts or usage reports during the work, apart from the one look in §2. The owner reviews usage later from the records the tools already keep; leave those alone. Such a review looks at usage per accepted PR and the number of correction rounds, not at the coordinator's share of tokens: direct work raises that share and extra delegation lowers it. Count cached input separately, because it dominates raw totals. No usage figure outranks the engineering.

A trial period may add temporary limits. Write them in `context/working-rules.md` with an end date, not here.

## What enforces this

Nothing technical: these are instructions, and an agent can miss them. The actual barriers are the ones the project already has (permissions in `.claude/settings.json`, CI, protected branches where the plan allows them).
