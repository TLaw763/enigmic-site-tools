# inbox/

Put everything scattered about the project here before the bootstrap session: notes, chat exports, sketches, screenshots, old code, to-do lists, emails to yourself, links. Don't tidy it first; that's the assistant's job.

During the bootstrap session (and any time you drop something new in here), the assistant sorts each item into exactly one of these:

| Goes to | When |
|---|---|
| `docs/decision-register.md` | it's a choice that was made, or needs making |
| `docs/tracker.md` | it's something to do |
| `docs/product-scope.md` / `docs/architecture.md` / `docs/handover/` | it's a description, requirement or technical knowledge |
| `context/working-rules.md` | it's a rule for how you work (after you confirm it) |
| `context/gotchas.md` | it's a lesson learned |
| the codebase | it's code worth keeping (through a PR) |
| discard | it's out of date or duplicated. The assistant lists these for you to confirm before deleting |

When the inbox is processed, it should be empty apart from this README. Sorted files are deleted (with your OK) or moved, so the inbox never becomes a second source of truth.

**Don't put secrets here** (keys, passwords, tokens). The repo goes to GitHub.
