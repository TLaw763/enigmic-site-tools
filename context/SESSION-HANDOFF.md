# Session handoff

**Last updated:** 2026-12-25

> Rules for this file (assistant):
> - A short summary of the **project** for whoever comes next, whatever their task. Rewrite it; it isn't a log. Limit: 8 KB.
> - Where a **task** stands goes in `docs/tasks/T-NNN.md`. What's next comes from `bash scripts/next-task.sh`. Don't repeat either here.
> - Use absolute dates, PR numbers and commit SHAs. The owner's decisions go in the decision register, in their words.

## First thing next session

1. Say "pick up" (Claude Code: `/pickup`). `bash scripts/next-task.sh` names the task.

<!-- Add a step here only if every session must do or know it before picking a task, e.g. "main is red: see PR #12". Remove it when it's no longer true. -->

## Where the project stands
- v1.0.0 was released on 2026-12-10. The current phase is the rollout to the maintained sites ([roadmap](../docs/roadmap.md)): the older plugins are replaced site by site (T-001), and Enigmic Monitor learns to read Site Tools (T-002, a PR in the Monitor repo).
- T-001 waits on the owner: which sites still run the older plugins, and access to them.
- The repo has been on the project kit since 2026-12-13 (#1, `8dc0b30`, D-007). No plugin code has changed since 1.0.0 (`83a0dcf`).

## Archive
- [Session of 2026-12-13 (project kit adopted)](../docs/archive/2026-12-13-handoff.md)
