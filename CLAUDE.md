# CLAUDE.md

@AGENTS.md

## Claude Code specifics

- **Session start:** `.claude/hooks/session-start.sh` runs on startup, resume, `/clear` and compaction. It prints the top of `PROJECT_STATUS.md`, the next task, the handoff's "First thing next session" list, git state and open PRs into your context. Treat that as a head start, not a substitute: still follow AGENTS.md §2.
- **Task reminder:** `.claude/hooks/task-reminder.sh` adds one line to each prompt with the task this branch is for. It's a reminder, not a lock; the rule is in AGENTS.md §2.
- **Slash commands** (`.claude/commands/`): `/pickup`, `/whats-next`, `/attention`, `/decide`, `/ready`, `/wrap-up`, `/bootstrap`. When the owner says the same thing in plain words, do the same thing.
- **Auto-memory:** don't treat it as the record. Anything durable goes into the repo files in AGENTS.md §1. A memory entry may point to the file.
- **Plan mode:** use it for anything that needs a slice plan (AGENTS.md §5). Save the approved plan to `docs/phases/` or the tracker item, not only to `~/.claude/plans/`.
- **Permissions:** project defaults are in `.claude/settings.json`. Personal overrides go in `.claude/settings.local.json`, which is git-ignored. If a permission prompt keeps interrupting routine work, suggest a narrow allow rule. Don't suggest broad bypass modes.
- **Code review:** run `/code-review` on your branch before telling the owner a PR is ready.
