---
type: Module
title: Canvas
description: TKCanvas hosts a drawing surface in a widget as a staged window does for its whole content — taken at build, attached once in a window, refreshed each settle, released on removal — and what each toolkit gives a pixel or shader surface.
resource: src/Surface/Toolkits/UI/TKCanvas.php
tags: [toolkits, canvas, surface-host, drawing]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-12T05:00:53Z }
sources:
  - id: contract
    resource: src/Surface/Contracts/Toolkits/UI/TKCanvas.php
    title: TKCanvas contract
  - id: base
    resource: src/Surface/Toolkits/UI/TKCanvas.php
    title: TKCanvas base class
  - id: emitter
    resource: src/Surface/Toolkits/Views/Sharp/ElementEmitter.php
    title: ElementEmitter
  - id: packages
    resource: ../../jovian/
    title: AppkitCanvas, GTKCanvas, QtCanvas, RavenCanvas
  - id: topside-dev
    resource: ../../apps/topside-dev/resources/hello/world.sharp.php
    title: topside-dev hello view
---

# What it is

`TKCanvas extends TKPrimitive, SurfaceHost`: target output 2, at parity with a staged window. Nothing is drawn or presented by it.[^contract]

| Moment | What happens |
|---|---|
| built (`canvas($name, $surface)` on a group) | the surface is claimed; the package checks `unsuited()` |
| first settle with the widget in a window (`realized()`) | attached with `measure()` and `back()`; `CanvasAttached` mail |
| each settle | re-measured; a change reshapes the surface and posts `CanvasResized` |
| removed | detached and released; its settle callback is forgotten with `Kit::forgetSettle()` |

`queueSurface()` and `unqueueSurface()` always refuse on a built canvas, and log why. A view that hands it another surface gets a new canvas.[^base]

# In Sharp

```
<Canvas name="stage" :surface="$surface" fill @attached="attached" @resized="resized" />
```

`:surface` is required. Both handlers get width and height in pixels and the scale. Keep the surface in a property so each render passes the same object and the widget is kept.[^emitter][^topside-dev]

# Each toolkit

| Toolkit | `PixelSurface` | `ShaderSurface` | Named API |
|---|---|---|---|
| AppKit | the view's layer | the view's layer | refused |
| GTK | `GtkPicture`, no handle | macOS: the layer of a view laid over the widget (through ext-appkit); Linux: refused | `opengl`, on a `GtkGLArea` |
| Qt | `QLabel`, no handle | a `QWindow` in a window container, its handle | `opengl`, `vulkan`, `metal` |
| Raven | texture mode, told RGBA byte order, no handle | a native child window's handle | refused |

A pixel surface is composited by the toolkit, so it clips and overlays like any widget. A shader surface on Qt and Raven is a native child that nothing clips or draws over. See [the decision](/decisions/canvas-paths.md).[^packages]

# Status

All four have a canvas and a one-window feature test that passes on the Mac; GTK and Qt also on gamingpc (X11) and fnk (Wayland), Raven on gamingpc. topside-dev's hello view shows one on each toolkit.

[^contract]: TKCanvas contract
[^base]: TKCanvas base class
[^emitter]: ElementEmitter
[^packages]: AppkitCanvas, GTKCanvas, QtCanvas, RavenCanvas
[^topside-dev]: topside-dev hello view
