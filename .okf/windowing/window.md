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

# Modes and displays

A window opens windowed. `WindowMode` has three: `WINDOWED`, `BORDERLESS` (no border, covering one display, which keeps its own mode) and `FULL_SCREEN` (the library's own).

- **A window that can change its mode is a `ChangesWindowMode`:** `mode()`, `setMode($mode, ?Display)`, `resize($width, $height)` for a windowed window, and `onModeChanged()`. A window that is not one stays windowed.
- **Asked is not reported.** A library takes a window into full screen over more than one turn. `mode()` is what the library last reported, read in `refresh()` through the package's `readMode()`, and the notice is raised there. So a person leaving full screen with the window's own button reaches the caller the same way as a call does.
- **A bridge that lists displays is a `ListsDisplays`:** `displays()`, the main one first, and `displayOf($window)`. A `Display` has an id that is stable while it is attached, a name, its place and size in points, its scale and its refresh rate, 0 when the library does not say.
- **A window is never created in a mode,** since not every library can. The shell opens it as it always did, then asks for `window-stages.window.mode` on `window-stages.window.display`, a display's id or name; a toolkit's primary window takes `ui-toolkits.window.mode` and `.display`. With `windowed`, the default, nothing is asked. A library that cannot leaves the window windowed and says so in the log, as does a mode or a display config names that there is not.
- **`WindowModeChanged(window, mode)`** is mailed once the library reports the change: as a signal for a staged window, through the Kit for a toolkit's.
- **The standard full screen menu item** takes its window between `WINDOWED` and `FULL_SCREEN`.

# Notices

`refresh()` also raises them: `onResized(width, height)` in points when the point size changes (the size a window opens at is not a resize), and `onFocusChanged(bool)`. A close button calls `closeRequested()`; `beforeClose` callbacks run while the native window is still alive.[^window]

[^window]: Window
[^native]: NativeWindow
[^mixed]: MixedFunctionWindow
[^states]: Window states
[^design]: Drawing surface design

# Closing a window a painter draws on

A painter prepared on a window's surface by its native handle holds something made on that window: a swapchain, a layer, a context. A window is closed once every such painter has let the surface go.

| Call | Does |
|---|---|
| `closeWhenLeft(?Closure $closed)` | tells the painters on the surface, and closes the window when each has answered, then calls `$closed`. It never waits. With no painter on the surface the window is closed in the call |
| `closing(): Promise<bool>` | the same, answered by promise; a second call while the first waits answers the same promise |
| `close()` | unchanged for a caller: it returns with the window closed. A package's `close()` calls `waitForPainters()` before its native close, which waits for each painter as releasing a painter waits |

- **The shells use `closeWhenLeft()`.** The staged shell dispatches `WindowClosed` once the window has closed; the toolkit kit closes its window the same way.
- **A package that has not adopted `waitForPainters()`** closes at once from its own `close()`, as before. Asked through `closeWhenLeft()` or `closing()`, its painters still leave first.
- **The surface says it is going.** `Surface` is an `AnnouncesLeaving`: `onLeaving($leave)` registers what to do, and `leaving()` tells everyone once and answers the promises of those not done. From `leaving()` until the surface next changes state, `drawable()` is false.
- **A painting side that was lost** answers its promise with the lost value, and the window closes.

