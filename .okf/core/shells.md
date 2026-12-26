---
type: Module
title: Application shells
description: WindowedShell, ToolkitShell and ActorStageShell — how each picks its windowing library, brings it online, opens the primary window and releases it all.
resource: src/Surface/Core/Shells/
tags: [core, shells, windowing, toolkits]
status: draft
generated: { by: claude-code/claude-fable-5-2, at: 2026-12-14T19:30:00Z }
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
| `open()` | `putBridgeOnEventLoop()` (`WindowingEngine::addToEventLoop()`), then `window('main')` and the `primaryWindowProvisioned(NativeWindow $window)` hook; throws `WindowingException` when the bridge makes no window |
| `close()` | `closeWindows()` on the bridge, the `primaryWindowReleased()` hook, `WindowingEngine::removeFromEventLoop()`, `takeOffline()` |

`close()` throws nothing: it runs as the app ends, and an exception there would hide the one that ended it. A bridge that stays online logs why.[^windowed]

# ToolkitShell

- `bridgeOnline()` refuses a bridge that is not a `ToolkitWindowFactory`, and `primaryWindowProvisioned()` a window that is not a `MixedFunctionWindow`.
- `primaryWindowProvisioned()` opens `main` with `WindowOptions` from `ui-toolkits.window` (title, width and height in points, bordered, resizable; 1024 × 768 when unset), attaches the toolkit mailbox to the event loop, makes the window's `Kit` (which takes `ui-toolkits.menus.default`), gives it `ui-toolkits.window.appearance` (`system`, `light` or `dark`, or the `Appearance` case; any other name throws a `ToolkitException` before the window opens) and attaches the Kit to the `Navigator`.
- `primaryWindowReleased()` detaches the mailbox from the loop.[^toolkit]

`ToolkitShell` is a container singleton registered by `TopsideServiceProvider`, not by `ToolkitsServiceProvider`: the toolkits component is split, and a split component imports nothing from `Core/`.

# ActorStageShell

The shell of an app whose primary window is a stage: one [drawing surface](/drawing/surface.md) as its whole content. A container singleton registered by `TopsideServiceProvider`.[^actor]

`primaryWindowProvisioned()`, in order:

1. `makeSurface()` makes the surface: a `PixelSurface`. A shell for another kind of surface overrides this one method.
2. The surface is queued on `main` before the window exists.
3. `main` is staged. A window that is not `STAGED` afterwards has its surface unqueued and a `WindowingException` thrown.
4. A close request closes the window and dispatches `WindowClosed` on the app's signals.

| Setting | Read from |
|---|---|
| title | `main.title` |
| width, height (points) | `main.presentation.starting_resolution`; 1024 × 768 when unset |
| `bordered`, `resizable` | `window-stages.window`; true when unset |

`surface()` answers the hosted surface, null until opened and after `close()`. `primaryWindowReleased()` unqueues it.

[^windowed]: WindowedShell
[^toolkit]: ToolkitShell
[^actor]: ActorStageShell
[^agents]: Project instructions
