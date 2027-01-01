# Testing and verification

What the assistant can verify alone, what needs the owner, and how results are reported, so "it works" always means the same thing. Fill in the real commands and layers at bootstrap (D-005).

## Layers

| Layer | What | Who runs it | When |
|---|---|---|---|
| 1. Static | Build, typecheck, lint, formatting | AI (+ CI) | Every commit |
| 2. Unit | Tests for the core logic, no network or database | AI (+ CI) | Every commit |
| 3. Integration / end-to-end | Tests against a real database, a local server, a browser, a test account | AI, if the environment is available; otherwise say so | Every PR that touches behaviour |
| 4. Manual | Checklist in the PR (from `docs/templates/manual-test.md`): real devices, visual results, third-party flows, judgement calls | Owner | Every PR with user-visible change; every release |

Write down, per layer, the exact command and what the assistant needs to run it (a Docker service, a test account, a `.env` the owner provides). Anything the assistant can't run on its own machine is layer 3 or 4: say so in the PR instead of skipping it quietly.

## Proof levels

How far a task has really got. Each level includes the ones before it. The task's note says which one it needs and which it has reached; `scripts/archive.sh` compares them.

| In the note | Means |
|---|---|
| `built` | It exists and builds |
| `tested` | Its own tests pass (layers 1 and 2) |
| `integrated` | It works with the parts around it (layer 3) |
| `real use` | It works where it's really used: the real device, data or service |
| `accepted` | The owner has checked it and said yes |

Use the lowest level that would catch a real failure. Admin and docs tasks need none.

## Test data

- Tests use fixtures and throwaway databases, never real user or client data (R-002).
- Keep fixtures small and describe each one: what's in it and which tests use it.

## Reporting results (in the PR and the task's note)

```
Verification
- Static: build + typecheck + lint ✅ (0 warnings)
- Unit: 31/31 passed (output in the CI log)
- Integration: 4/4 passed against a local Postgres 17 in Docker, run 2026-11-20 14:05 SAST
- Manual: ⏳ owner to run the checklist below
- Not covered: Safari on iOS (no device here), the email provider's live sandbox
```

Rules:
- Quote real output. Never paraphrase a failure as a pass.
- Say what *wasn't* covered and why.
- "Works" requires the relevant layer to have actually run, with versions noted.
- When the owner reports a manual check result, record it in the PR (a comment) and the task's note, in their words.

## When something fails that the assistant can't reproduce

Ask the owner for:
1. Where it happened: device, OS, browser or app version, environment (local, preview, production).
2. The exact steps, from the start.
3. A screenshot of any error, and any log or request ID.

Write the reproduction steps into the tracker item before fixing. Add a gotcha if the cause was surprising.
