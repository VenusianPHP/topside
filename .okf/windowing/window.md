---
type: Module
title: Windows
description: NativeWindow and MixedFunctionWindow, staged versus open (hybrid) windows, their provisioning states, the surface a staged window hosts and the notices a window raises.
resource: src/Surface/Windowing/Window.php
tags: [windowing, window, surface-host, state]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-12T05:00:53Z }
sources:
  - id: window
    resource: src/Surface/Windowing/Window.php
    title: Window
  - id: native
    resource: src/Surface/Contracts/Windowing/NativeWindow.php
    title: NativeWindow
  - id: mixed
    resource: src/Surface/Contracts/Windowing/MixedFunctionWindow.php
    title: MixedFunctionWindow
  - id: states
    resource: src/Surface/Contracts/Windowing/StateMachines/
    title: Window states
  - id: design
    resource: designs/drawing-surface.md
    title: Drawing surface design
---

# Two kinds of window

| Contract | Comes up with | For |
|---|---|---|
| `NativeWindow` | `stage(WindowOptions)` | a window whose whole content is one [drawing surface](/drawing/surface.md); every windowing library |
| `MixedFunctionWindow extends NativeWindow` | `open(WindowOptions)` | a window that holds toolkit widgets; adds `toolkit()` and `nativeWindow()`. Only toolkit libraries make one |

`WindowOptions::$place` is where a window opens: the upper-left corner of its frame, in points from that of the main display. A library that can place a window moves it to lie within the display that shows most of it, and within the main one when none does. `place()` is where it is, null while it fills a display of its own or when the library does not say, and `onMoved()` hears of each other place. `Window::refresh()` finds a move, as it finds a new size; a library's window answers `readPlace()`.

A `NativeWindow` is a `SurfaceHost`. It also has `close()`, `status()`, `title()`/`setTitle()`, `focused()`, and the callbacks `beforeClose`, `onCloseRequested`, `onFocusChanged`, `onResized`.[^native][^mixed]

# States

`ProvisioningStatus`: `UNPROVISIONED`, `STAGED`, `HYBRID`. Each is a `WindowState` object (`WindowUnprovisioned`, `StagedWindowState`, `HybridWindowState`) carrying the surface it has, if any.[^states]

# Surface hosting

`Surface\Windowing\Window` keeps the books; a library's window makes the native window and answers `measure()` (size in pixels, scale) and `back($surface)` (handle and any memory).[^window]

- A surface is queued only while unprovisioned. `open()` refuses while one is queued: a surface is for a stage.
- `stage()` attaches the queued surface with `measure()` and `back()`. When the library cannot back it, the stage is refused and the native window closed.[^design]
- Each commit turn `refresh()` reshapes the surface when the geometry changed, raising its generation.
- On close the surface is detached and stays queued for the next stage.
- A stage or open is refused when the library is offline, the window is already up, or the size is not positive.

# Notices

`refresh()` also raises them: `onResized(width, height)` in points when the point size changes (the size a window opens at is not a resize), and `onFocusChanged(bool)`. A close button calls `closeRequested()`; `beforeClose` callbacks run while the native window is still alive.[^window]

[^window]: Window
[^native]: NativeWindow
[^mixed]: MixedFunctionWindow
[^states]: Window states
[^design]: Drawing surface design
