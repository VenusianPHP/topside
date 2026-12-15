---
type: Module
title: Drawing surface
description: DrawingSurface and SurfaceHost — a rectangle of pixels a host claims, attaches with geometry and backing, and reshapes; PixelSurface and ShaderSurface; the generation a drawer compares.
resource: src/Surface/Contracts/Drawing/DrawingSurface.php
tags: [drawing, surface, surface-host]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-12T05:00:53Z }
sources:
  - id: surface
    resource: src/Surface/Contracts/Drawing/DrawingSurface.php
    title: DrawingSurface
  - id: host
    resource: src/Surface/Contracts/Drawing/SurfaceHost.php
    title: SurfaceHost
  - id: values
    resource: src/Surface/Contracts/Drawing/
    title: SurfaceGeometry, SurfaceBacking, NativeHandle, PixelFormat
  - id: kinds
    resource: src/Surface/Drawing/
    title: PixelSurface, ShaderSurface
  - id: design
    resource: designs/drawing-surface.md
    title: Drawing surface design
---

# The surface

A rectangle of pixels that does not know where it will be shown.[^surface]

| For | Calls |
|---|---|
| whoever draws | `status()`, `host()`, `geometry()`, `backing()`, `drawable()`, `generation()` |
| the host (each takes the host; any other host is answered false) | `claim()`, `release()`, `attach()`, `reshape()`, `detach()` |

`generation()` goes up at each attach, detach and change of geometry or backing. A drawer keeps the number it last saw and compares it to learn of a resize or a loss.

# The host

`SurfaceHost`: `queueSurface()`, `unqueueSurface()`, `drawingSurface()`, `showPixels()`, `logFailure()`. A surface is queued before the host comes up, because a host can fix at creation what depends on what will draw. A refusal is logged and leaves things as they were.[^host]

| Host | Built | Concept |
|---|---|---|
| a staged window | yes | [windows](/windowing/window.md) |
| a toolkit canvas | yes | [canvas](/toolkits/canvas.md) |
| a [mapped display](/displays/displays.md): a connector or a framebuffer device | yes | [mapped display](/displays/displays.md) |
| a wired panel, such as a round TFT over SPI | yes | [wired panel](/displays/displays.md) |

All four fit the same two contracts with no change to them.[^design]

# Presenting

`$surface->present($painter)` hands what a painter last painted to the surface's host: the painter's memory and the rectangles it repainted go to `showPixels()`. The surface refuses, through the host's `logFailure()`, when it is not attached, is a `ShaderSurface`, its host states no pixel format, the painter holds no pixels, or the painter was prepared for another size, or nothing converts its format to the host's. `ARGB8888` passes on a host of `XRGB8888` as it is, and `ABGR8888` on `XBGR8888`; any other pair goes through the surface's [muxer](/muxing/muxing.md).

`Window` and `TKCanvas` answer `showPixels()`: they refuse a surface not their own, then call `output()` on a library class that implements `OutputsPixels`. A class that does not is refused: its library shows no pixel memory. A `RoutedPainter` is a `PaintsMemory` too, and its `onPainted()` closure runs before its waiting frame is sent, which is where it is presented. See `designs/presenting.md`.

# What a host gives

- **`SurfaceGeometry`**: width and height in pixels, `scale` (pixels per point, 1.0 with no points), an optional `PixelFormat`, a `Rotation`.
- **`SurfaceBacking`**: a `NativeHandle`, `PixelMemory`, both or neither. Geometry alone is still a complete attach: it says how large a frame must be.
- **`NativeHandleKind`**: `COCOA_WINDOW`, `COCOA_VIEW`, `COCOA_LAYER`, `X11_WINDOW`, `WAYLAND_SURFACE`.
- **`PixelFormat`**: DRM fourcc names — `R1`, `R8`, `RGB565`, `RGB888`, `XRGB8888`, `ARGB8888`, `XBGR8888`, `ABGR8888` — and three layouts DRM has no name of its own for: `R1_PAGES`, `RGB565_BE`, `ABGR8888_STRAIGHT`.[^values]

# The two kinds

- **`PixelSurface`**: drawn into as memory. A host lends memory where it has it, and attaches with its handle alone where it has none.
- **`ShaderSurface(?string $api)`**: drawn through a graphics API from the host's handle. With an API named, the host prepares for it as it comes up and refuses one it has no switch for. Topside defines no API names; the host's package reads them.[^kinds]

[^surface]: DrawingSurface
[^host]: SurfaceHost
[^values]: SurfaceGeometry, SurfaceBacking, NativeHandle, PixelFormat
[^kinds]: PixelSurface, ShaderSurface
[^design]: Drawing surface design
