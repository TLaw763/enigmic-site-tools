# Phases

Per-phase plans and gate records. Phase list and exit gates: [../roadmap.md](../roadmap.md).

- `NN-<phase-name>.md`: the plan for a phase, shared by several tasks. Slices are written with [../templates/slice-plan.md](../templates/slice-plan.md).
- `T-NNN-<name>.md`: the slice plan for one task. `scripts/archive.sh` finds it by its number and moves it to [../archive/](../archive/README.md) when the task is finished.
- `NN-phase-gate.md`: the evidence that a phase's exit gate is met, from [../templates/phase-gate.md](../templates/phase-gate.md), with the owner's acceptance.
