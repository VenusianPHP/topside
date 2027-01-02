---
type: Module
title: Painters
description: A painter plays a finished recording into memory through one library; the Painter and PaintsMemory contracts, the abstract Painter, its two concerns, the seven library packages and the shared scenes they are tested with.
resource: src/Surface/Painting/Painter.php
tags: [painting, painter, scenes]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-12T05:00:53Z }
sources:
  - id: contracts
    resource: src/Surface/Contracts/Painting/
    title: Painting contracts
  - id: painter
    resource: src/Surface/Painting/Painter.php
    title: Abstract Painter
  - id: design
    resource: designs/painting.md
    title: Painting design
  - id: completion
    resource: designs/painting-completion.md
    title: Painting completion
  - id: scenes
    resource: src/Surface/Painting/Testing/
    title: PaintingScenes and SceneCheck
---

# Scope

A painter takes a finished [recording](/drawing/command-buffer.md) and has its library draw it into pixels in memory. Nothing is shown: presenting is the next phase. Audio, video, setting text and image processing are not a painter's: it draws the `GlyphRun` and `Image` it is handed. Text is set through [Fonts and text](/fonts/fonts.md).[^design]

# Contracts

| Contract | Calls |
|---|---|
| `Painter extends DrawingCommands` | `status()` (`UNPREPARED`, `READY`, `PAINTING`), `prepare(geometry, format, ?into)`, `begin(Rect ...$changed)`, `end()`, `render(buffer, Rect ...$changed)`, `release()` |
| `PaintsMemory` | `memory()`, `geometry()`, `formats()`, `repainted()` |
| `PaintingBridge` | `bringOnline()`, `takeOffline()`, `online()`, `painter($name)`, `leavesMainThread()`, `leavesProcess()` |

- `prepare()` paints into memory the library allocates or into the `PixelMemory` given; a change of geometry, format or memory replaces the target.
- `begin()` with no rectangles clears the whole target; with some, in points, only they are cleared and drawing is clipped to them. `repainted()` answers what changed, in pixels.
- `render()` of the same buffer object with nothing named as changed paints nothing.[^contracts]

# The abstract Painter

It is two classes. `CommandPainter` holds what every painter does whatever its target is, and promises no memory. `Painter` extends it for a library whose result is pixels in memory: `prepare()`, the given memory, `memory()`, `formats()` and the `allocateTarget()` hook. The seven libraries extend `Painter`; a painter with another target extends `CommandPainter`.

Keeps the state machine, the base transform (points to pixels), `WeakMap` caches keyed by `Path`, `Stroke`, `Source`, `Image` and `GlyphRun`, nested-buffer play, and its own copy of the transform and clip bounds. It also covers what a library cannot: a rotated clip rectangle as a path, `REPEAT`/`REFLECT` gradients through `GradientSpreader`, dashes through `PathDasher` (by the library's `DashSupport`).[^painter]

A cache entry must never hold its own key, or neither is let go. The base keeps nothing for an object a painter draws as it is, and what a painter builds must not hold the recorded object either.

Two concerns a library's painter takes when it needs them:

- `PaintsThroughSecondTarget`: offscreen second targets for a library with no native layer or path clip.
- `TracksDrawingState`: the transform and clip stack in PHP for a library that sets them per item.

# The seven libraries

| Package | Layer | Path clip | Glyphs | Linux checked |
|---|---|---|---|---|
| `topside-blend2d` | second target | second target | by id | yes |
| `topside-thorvg` | a scene | a shape as clipper | outline | yes |
| `topside-plutovg` | second target | library | outline | yes |
| `topside-lvgl` | `lv_draw_layer_create()` | second target | outline | yes |
| `topside-cairo` | `cairo_push_group()` | library | outline | yes |
| `topside-appkit` (Core Graphics) | transparency layer | library | outline | Mac only |
| `topside-mindbrix` | second target | per draw | outline | Mac only |

Each has its own design page, `designs/painting-<library>.md`. No painter opens a window.[^design][^completion]

# The Painting front

`Surface\Painting\Painting::painter($name)` hands an application a routed painter of the `painting.default` library, made once for each name by the application's `PaintingRouter` on its event loop. `open()` readies the router at boot through `ConnectPaintingLibraries`; `close()` releases every painter and shuts the workers down, and runs first in `WindowedMVCApplication::shutdown()`. `Surface\Images\Images::image($path)` does the same for decoded images of the `images.default` library. See `designs/presenting.md`.

# Shared scenes

`Surface\Painting\Testing\PaintingScenes` ships the scenes every painter is tested against, with their expected pixels; `SceneCheck` paints them inline and through a route. The suite owns the memory and hands over four closures over ext-posi, so topside's own code makes no memory call. A library that cannot draw something declares a fallback and the log line it writes; a warning with no declared fallback fails.[^scenes]

# Status

Finished as of 2026-12-11: every shared scene passes on all seven painters on the Mac, and on the five portable ones on Linux, inline and through each route the bridge allows.[^completion]

[^contracts]: Painting contracts
[^painter]: Abstract Painter
[^design]: Painting design
[^completion]: Painting completion
[^scenes]: PaintingScenes and SceneCheck
