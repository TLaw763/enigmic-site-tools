---
description: Take the current work through build, test, self-review and a ready-for-review PR. Merges only inside an agreed plan
---
Take the current slice to a ready-for-review PR, following `docs/process/git-workflow.md`:

1. Make sure you're on a `<type>/<ID>-…` branch, not `main`.
2. Build, typecheck, lint and run the tests (commands in `context/environment.md`); run `bash scripts/check-context.sh`. Fix failures. Don't continue while anything is red.
3. If behaviour changed that needs an environment you don't have (a running service, a device, a test account), ask the owner whether it's available, or list it under "Not covered".
4. Review `git diff main...HEAD` as a reviewer would (Claude Code: `/code-review`) and fix findings. In an agreed plan or a delegated run, fix only what blocks and log the rest in `docs/findings.md` (`docs/process/orchestration.md` §4).
5. Commit (imperative summary, why in the body, T-/D- refs), push, and open the PR with **every** section of `.github/pull_request_template.md` filled in, including real test output, what isn't covered, and the manual checklist.
6. Set the tracker item to `review` or `owner-test`, and bring the task's note up to date if it has one.
7. Wait for CI to pass. If the work is part of an agreed plan (AGENTS.md §5), merge it and go on to the plan's next task. Otherwise tell the owner: PR number, 3-line summary, what's verified, exactly what to check, and the merge command that works from any folder (`gh pr merge N --squash --delete-branch -R owner/repo`). **Don't merge.** Merge only when the owner says "merge" for this PR.

$ARGUMENTS
