# Git and GitHub workflow

How every change gets from an idea to `main`. Inside an agreed plan (AGENTS.md §5) the assistant runs all of it, merges included. Releases, manual checks and merges outside a plan belong to the owner.

## Branches

- `main` always builds and holds only reviewed work.
- One branch per slice: `<type>/<ID>-short-name`, for example `feat/APP-IMP-02-csv-import` or `fix/APP-AUTH-04-login-redirect`.
- The number in the name claims the task: `scripts/next-task.sh` won't offer it to another session while the branch exists. Delete branches you no longer need.
- Types: `feat`, `fix`, `refactor`, `docs`, `test`, `build`, `chore`, `spike`.
- Spike branches are throwaway. Their *findings* go into docs, the register or gotchas through a docs commit; their code is rewritten properly in a real slice.

## Before every commit

1. Build, typecheck and lint (commands in `context/environment.md`).
2. Run the tests.
3. Run `bash scripts/check-context.sh`.
4. Read `git diff --staged`. Check for stray debug code, secrets, build outputs, changes outside the slice, and docs that no longer match.

## Commits

```
Add CSV import for transactions

Parses the upload in core/import, validates each row and writes them
in one transaction so a bad row leaves nothing half-imported. Fixture
sample-bank.csv covers quoted fields and blank lines.

APP-IMP-02, D-005
```

- Summary: imperative mood, 72 characters or fewer, describes the change, not the process.
- Body: *why*, and anything a reviewer wouldn't see from the diff.
- Reference the tracker and decision IDs.
- Commit identity: the owner's chosen name and email (for a public repo, their GitHub **noreply** email keeps a private address out of the history).

## Pull requests

1. `git push -u origin HEAD`
2. Open the PR with the template: `gh pr create --base main --title "<summary>" --body-file <filled template>`. **Fill in every section.**
3. Self-review: read the PR diff top to bottom as a reviewer would (Claude Code: `/code-review`). Fix what you find before asking the owner. In an agreed plan or a delegated run, fix what blocks and log the rest ([orchestration.md](orchestration.md) §4).
4. Wait for CI. If it fails, fix it. Don't ask the owner to review a red PR.
5. Tell the owner: PR number, 3-line summary, what's verified, and **exactly what they need to check** (link to the checklist in the PR).
6. Set the tracker item to `review` or `owner-test`.

## Merging

- **Part of an agreed plan:** merge when CI is green (R-001). If merging deploys, merge into a project branch and bring it to `main` at the wrap-up.
- **Anything else: only when the owner says "merge" for that specific PR.** "Looks good" isn't "merge"; if it's ambiguous, ask "merge #N?".
- `gh pr merge N --squash --delete-branch -R owner/repo` (give the owner this exact line when CI is green; they may run it themselves), then `git switch main && git pull --ff-only`.
- When the owner says a PR is merged, check `gh pr view N --json state` first. Pushing to a branch that was deleted on merge re-creates it.
- Finish the task ([sessions.md](sessions.md), "When a task is finished"): lasting facts to the register or gotchas, then `bash scripts/archive.sh <ID> "#N"` on an up-to-date `main`.
- If `main` moved since the PR was opened: `git fetch && git rebase origin/main`, rebuild and retest, then `git push --force-with-lease` **on your own branch only**.
- If merging deploys (a platform that deploys from `main`), merging *is* a production change: say so when asking.

## What may skip a PR

Only context and docs bookkeeping: `context/`, `docs/`, `PROJECT_STATUS.md`. Commit these straight to `main` with the prefix `handoff:` or `docs:`. Anything that changes code, build files, CI, `.claude/settings.json` or `AGENTS.md` goes through a PR, so the owner can see and veto behaviour changes.

## Never

- Force-push `main`, or rewrite pushed history on `main`.
- Commit build outputs, dependency folders, IDE state, secrets or real data.
- Merge your own PR without an agreed plan or the owner's go.
- Delete a branch that you or the plan didn't create, or one with unmerged work, without asking.

## Releases

1. All PRs for the release are merged and the manual checklist has passed.
2. Update `CHANGELOG.md` (create it at the first release) and bump the version where the project declares it.
3. With the owner's go (for a plan, given once at its wrap-up): `git tag -a v1.2.0 -m "v1.2.0"`, then `git push origin v1.2.0`, then `gh release create v1.2.0 --notes-file <notes>` (attach build artefacts if the project ships any).
4. Record the release in the handoff and the tracker.

## GitHub free-tier notes

- Branch protection and rulesets aren't available for private repos on GitHub Free, so "PR only" and the merge rule are enforced by these rules and the assistant's permissions, not by GitHub.
- Private repos get a monthly quota of Actions minutes. CI runs on PRs only (not every push) to save them. See `.github/workflows/ci.yml`.
