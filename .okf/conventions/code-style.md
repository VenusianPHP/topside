---
type: Convention
title: Code style and house patterns
description: How topside's PHP is written — Laravel's contribution style, where contracts live, the loop import, null checks, enums over constants, no gaps, comments that say why, and the patterns every component repeats.
tags: [conventions, style, php]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-12T05:00:53Z }
sources:
  - id: agents
    resource: AGENTS.md
    title: Project instructions
  - id: hook
    resource: process:jev-rule-enforcer
    title: The edit rules the project's hook enforces
  - id: code
    resource: src/Surface/
    title: Topside source
---

# Formatting

Laravel's contribution style (PSR-12 with Laravel's choices).[^agents]

# Rules every edit is checked against

| Rule | Write | Not |
|---|---|---|
| Null checks | `is_null($x)`, `!is_null($x)` | `=== null`, `!== null` |
| Enum cases | `case ARGB8888;`, `case HIDE_OTHERS = 'hide-others';` | `case Argb8888;` |
| Named values | an enum, or a global C constant from an extension | a class constant (`const NAME = …` in a class, interface or trait) |
| Finished code | every body does its work; a known trap is handled | `TODO`, `FIXME`, a stub body, a comment warning of a trap |
| Event loop import | `use Voyager\Contracts\IOPools\Loop as LoopInterface;` | the concrete loop class |

A `*.stub.php` file is a declaration file and is exempt from the gap rule. An empty hook method meant for a subclass (`startup()`) is a hook, and its doc comment says what goes there.[^hook][^agents]

# Where a class goes

- **`Surface\Contracts`**: interfaces, enums, exceptions, and DTOs generic enough to share (`SurfaceGeometry`, `WindowOptions`, mail classes). Each component has its own folder in it.
- **`Surface\NutsAndBolts`**: small shared pieces that are not contracts (`Color`, `TopsideApplicationShell`).
- **`Surface\<Component>`**: the implementation. A split component never imports from `Surface\Core`.
- **No library names in topside.** A library, graphics API, toolkit or engine is named only in its `jovian/topside-*` package. OS-family checks are generic and belong in topside.[^agents][^code]

# Patterns the components repeat

- **Bridge, API, repository.** A library is reached through a `*LibraryConnectionBridge` (online mark, resources, factory), a `*API` class holding the library's calls, and a `*BridgeRepository` that looks up `<kind>-bridge:<name>` in the container.
- **State objects.** A lifecycle is a `ProvisioningStatus`-style enum held in small readonly state classes under `Contracts\<Component>\StateMachines`.
- **Refuse and log.** A call that cannot be done logs a warning through `logFailure()` and leaves things as they were; it throws only for a fault in the calling code (`CommandBufferException`) or when nothing could continue (the shell's online check).
- **Settle callbacks.** Per-turn work hangs off the bridge's `afterCommit` or the Kit's `onSettle`, and is removed with `forgetAfterCommit` / `forgetSettle` when its owner goes.
- **The process owns a library once.** Online marks and loop resources are static per bridge class, because a native library is started once per process.

# Comments

A doc comment says what a thing is for and why, in plain sentences (`/** The library's one loop resource. Asking again with the same descriptor… */`). Inline comments explain a choice the code cannot show, never restate the code.[^code]

[^agents]: Project instructions
[^hook]: The edit rules the project's hook enforces
[^code]: Topside source
