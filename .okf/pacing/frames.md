---
type: Module
title: Frame pacing
description: A frame source says when to draw; the timer driver that ships with Topside, the limit on frames a second, and the manager that has no default.
resource: src/Surface/Pacing/
tags: [pacing, frames, timer]
status: draft
generated: { by: claude-fable/5.2, at: 2026-12-28T00:00:00Z }
sources:
  - id: source
    resource: src/Surface/Contracts/Pacing/FrameSource.php
    title: FrameSource
  - id: timer
    resource: src/Surface/Pacing/TimerFrameSource.php
    title: TimerFrameSource
  - id: front
    resource: src/Surface/Pacing/Pacing.php
    title: Pacing
---

# What it is

A frame source says when to draw a frame. It does not look at who draws: an application still owed a frame reads `RoutedPainter::inFlight()` and decides.[^source] Whether a shown frame waits for the display is apart from this, and is the painter's.

| Type | Holds |
|---|---|
| `FrameTick` | the tick's number from 1, its time in seconds, the seconds since the tick before, and when a frame drawn now is expected to be shown, from a source that knows |
| `FrameSource` | `start($each)`, `stop()`, `rate()`, `limit($frames_a_second)` |
| `FrameSourceDriver` | `source($window)`: a source for a window, or for the application's display |

# Asking for one

`Pacing::source($window)` answers the source for a window, the same one each time, with `config.pacing.limit` set on it.[^front] `config.pacing.default` (env `FRAME_SOURCE`) names the driver and has no default: with none named, no source is handed out. A driver config names that no package added is logged.

# The timer driver

`timer` ships with Topside, as it needs no library.[^timer]

- **Its rate** is the refresh rate of the display the window is on, where the windowing bridge is a `ListsDisplays` and reports one, and 60 where it does not.
- **One deadline at a time.** It asks the loop with `at()`, each deadline set from the due time of the tick before, so its ticks keep their own beat and are not held to a recurring timer's grid.
- **A late tick is delivered once,** with the interval it really had. A tick a little late leaves the next on its beat; one late by more than a beat puts the next a beat from now, and what was missed is not made up.
- **A limit** drops a tick that follows the last delivered one too closely, so a limit of 30 on a rate of 60 delivers every second tick.
- **It holds no loop and no clock:** it is given how to ask for a call and how to read the time, which is how its tests move the clock themselves.
