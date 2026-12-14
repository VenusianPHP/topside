---
type: Convention
title: Design pages and commits
description: How work is planned in designs/ before it is built, what a design page and a completion page hold, and how commits are written and kept.
tags: [conventions, designs, git, workflow]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-12T05:00:53Z }
sources:
  - id: designs
    resource: designs/
    title: Design pages
  - id: history
    resource: git log of venusian/topside
    title: Commit history
---

# Design first

Each phase is designed in `designs/` before code is written, then built in the order the page gives. The pages are implementation designs, not documentation: they are judged by what they ask to be built.[^designs]

| Page kind | Example | Holds |
|---|---|---|
| a phase plan | `painting.md`, `toolkits.md` | scope in and out, mandates, what the research found, contracts, stages in order, tests |
| a component design | `drawing-surface.md`, `command-buffer.md` | mandates, the trace, the contracts and classes, refusals, what is built, tests |
| a library page | `painting-cairo.md` | that library's target and lifecycle, each of the fifteen commands traced to its source, what it cannot do |
| a completion page | `painting-completion.md`, `toolkits-completion.md` | numbered findings, the fixes, gates or "finished means", order of work, and a dated "Where it stands" |

Conventions inside a page:

- **"Mandates this design is checked against"** lists the standing rules first.
- **"What the trace found"** cites file and line in the library or reference app, because a design claim is traced through source before it is written.
- A design covers its whole stage: nothing is left to "a later stage", and decisions are stated as decisions.
- A gate is a check a stand-in cannot pass.

The reference for toolkit work is Stargazer 0.11 (`apps/stargazer/stargazer0_11`). Older topside trees are not a reference.

# Commits

One line, `<area>: <what is now true>`, written as a sentence about the result:[^history]

```
Toolkits: a canvas hosts a drawing surface in a widget, as a staged window does for its whole content
Core: topside's console commands are bound, so the console can load them
designs/painting: where a painter runs: a thread worker, a worker process on shared memory, or the calling process, chosen once for each painter
```

- The area is a component (`Core`, `Windowing`, `Drawing`, `Painting`, `Toolkits`), `designs/<page>`, or `editors`.
- Every repository touched is committed at the end of a stage, design pages included. Commits stay local; pushing is the owner's call.
- Changes the owner has staged are not folded into another commit.

[^designs]: Design pages
[^history]: Commit history
