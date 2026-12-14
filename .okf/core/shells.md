---
type: Module
title: Application shells
description: WindowedShell, ToolkitShell and ActorStageShell — how each picks its windowing library, brings it online, opens the primary window and releases it all.
resource: src/Surface/Core/Shells/
tags: [core, shells, windowing, toolkits]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-12T05:00:53Z }
sources:
  - id: windowed
    resource: src/Surface/Core/Shells/WindowedShell.php
    title: WindowedShell
  - id: toolkit
    resource: src/Surface/Core/Shells/ToolkitShell.php
    title: ToolkitShell
  - id: actor
    resource: src/Surface/Core/Shells/ActorStageShell.php
    title: ActorStageShell
  - id: agents
    resource: AGENTS.md
    title: Project instructions
---

# Overview

A shell implements Voyager's `ApplicationShell` through `Surface\NutsAndBolts\TopsideApplicationShell`. A shell can be made outside any kernel (in a `computer probe` session or a `rocket` sketch); a kernel is what registers the ones an app uses.[^agents]

# Which library

`getEngine()` names the library; `WindowingEngine::bridge($name)` looks it up, and a null name falls back to `windowing.default` inside the repository.[^agents]

| Shell | `getEngine()` reads |
|---|---|
| `ToolkitShell` | `ui-toolkits.default` |
| `ActorStageShell` | `window-stages.default` |

# WindowedShell

| Step | Call |
|---|---|
| construct | `bringWindowingEngineOnline()`: `bringOnline()` on the bridge, then the `bridgeOnline($bridge)` hook; throws `WindowingException` when it cannot |
| `open()` | `putBridgeOnEventLoop()` (`WindowingEngine::addToEventLoop()`), then `window('main')` and the `primaryWindowProvisioned($window)` hook |
| `close()` | `closeWindows()` on the bridge, the `primaryWindowReleased()` hook, `WindowingEngine::removeFromEventLoop()`, `takeOffline()` |

`close()` throws nothing: it runs as the app ends, and an exception there would hide the one that ended it. A bridge that stays online logs why.[^windowed]

# ToolkitShell

- `bridgeOnline()` refuses a bridge that is not a `ToolkitWindowFactory`.
- `primaryWindowProvisioned()` opens `main` with `WindowOptions` from `ui-toolkits.window` (title, width and height in points, bordered, resizable; 1024 × 768 when unset), attaches the toolkit mailbox to the event loop, makes the window's `Kit` (which takes `ui-toolkits.menus.default`) and attaches the Kit to the `Navigator`.
- `primaryWindowReleased()` detaches the mailbox from the loop.[^toolkit]

`ToolkitShell` is a container singleton registered by `ToolkitsServiceProvider`.

# ActorStageShell

Only `getEngine()`. Its `primaryWindowProvisioned()` hook is typed `MixedFunctionWindow`, which a stage-only window is not; the staged flavour of the kernel is not written.[^actor]

[^windowed]: WindowedShell
[^toolkit]: ToolkitShell
[^actor]: ActorStageShell
[^agents]: Project instructions
