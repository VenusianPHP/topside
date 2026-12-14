---
type: Decision
title: The surface kind picks the canvas path
description: A PixelSurface gets the toolkit's composited widget, a ShaderSurface a native child and its handle; canvas mail exists for the app while generation() serves the drawer; GTK on Linux refuses a shader surface with no API named.
tags: [decisions, toolkits, canvas, drawing]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-12T05:00:53Z }
sources:
  - id: base
    resource: src/Surface/Toolkits/UI/TKCanvas.php
    title: TKCanvas base class
  - id: packages
    resource: ../../jovian/
    title: AppkitCanvas, GTKCanvas, QtCanvas, RavenCanvas
  - id: commit
    resource: 9c1de78
    title: "Toolkits: a canvas hosts a drawing surface in a widget, as a staged window does for its whole content"
---

# Decision

Made 2026-12-11, built in `9c1de78` and the four toolkit packages.[^commit]

| Surface | Path | Why |
|---|---|---|
| `PixelSurface` | the toolkit's own composited widget (`GtkPicture`, `QLabel`, Raven texture mode, an AppKit layer) | it clips in a scroll view and sits under overlays like any widget, and needs no new bindings on any toolkit |
| `ShaderSurface` | a native child with a handle, as a stage gives | a graphics API needs a handle; on Qt and Raven nothing clips or draws over that child, and on Qt inside a scroll area every parent becomes native |

[^packages]

- **Canvas mail exists.** `CanvasAttached` and `CanvasResized` are for the app, which has no other way to learn a canvas attached a turn after mounting; `generation()` is still what a drawer compares.
- **The surface is taken at build.** Qt fixes a surface type when its native window is made, so a canvas cannot swap surfaces; a different surface object rebuilds the canvas.
- **Attach waits for a window.** Raven's native viewport needs the widget in a window first, and every package's `realized()` says when.[^base]

# GTK

GTK 4 makes no child surfaces. On macOS a shader surface with no API is given the layer of an AppKit view laid over the widget (ext-appkit is already optional there). On Linux it is refused: a handle would need `XCreateWindow` and Wayland subsurface calls, and each extension binds only its own library. `opengl` uses GTK's own `GtkGLArea` everywhere.

[^base]: TKCanvas base class
[^packages]: AppkitCanvas, GTKCanvas, QtCanvas, RavenCanvas
[^commit]: "Toolkits: a canvas hosts a drawing surface in a widget, as a staged window does for its whole content"
