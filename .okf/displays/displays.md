---
type: Module
title: Displays with no window system
description: MappedDisplay and WiredPanel host a drawing surface on a display with no window system, in lent memory or over a bus; the shells, the one kernel and the config an application runs them with.
resource: src/Surface/Displays/
tags: [displays, framebuffer, drm, surface-host]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-15T08:00:00Z }
sources:
  - id: host
    resource: src/Surface/Displays/MappedDisplay.php
    title: MappedDisplay
  - id: shell
    resource: src/Surface/Core/Shells/MappedDisplayShell.php
    title: MappedDisplayShell
  - id: kernel
    resource: src/Surface/Core/Kernels/DisplayApplication.php
    title: DisplayApplication
  - id: design
    resource: designs/displays.md
    title: Displays design
---

# The hosts

Both extend `Display`, which keeps the surface: `queueSurface()`, `open()`, `close()`.

## MappedDisplay

`new MappedDisplay($app, $driver, $device, $scale)`, where `$driver` is a ScrapyardIO `MemoryDriver`. `queueSurface()`, then `open()`: the surface is attached with the display's size, its format from `PixelFormat::fromFourcc()`, and its memory as the backing. `close()` detaches the surface first, then disconnects the display.[^host]

`output()` copies the changed rectangles in by address, skips the copy for pixels already in the display's memory, and calls `present()` with them. Rectangles wholly outside the display show nothing.

## WiredPanel

`new WiredPanel($app, $panel, $name, $scale)`, where `$panel` is a booted ScrapyardIO `DisplayPanel`. Its `PanelLayout` is mapped to a `PixelFormat`: `RGB565_BE` or `R1_PAGES`; any other is refused. It lends no memory. Each changed rectangle goes to `transmitFrom()` as spans by address. The panel is turned on at `open()` and off at `close()`.

# Running an application on one

```php
class MainApplication extends DisplayApplication
{
    protected function displayed(DrawingSurface $surface): void
    {
        // prepare a painter for $surface->geometry(), and present it on $surface
    }
}
```

| Setting | Value |
|---|---|
| `main.presentation.mode` | `mapped` or `panel`, with the application's shell provider mapping them to `MappedDisplayShell` and `WiredPanelShell` |
| `displays.mapped.driver` | `MAPPED_DISPLAY_DRIVER`: a memory driver's name; null is `gpio.memory.default` |
| `displays.mapped.device` | `MAPPED_DISPLAY_DEVICE`: a connector's name or a framebuffer's number |
| `displays.panel.circuit`, `.config`, `.scale` | `WIRED_PANEL_CIRCUIT`, `WIRED_PANEL_CONFIG`, `WIRED_PANEL_SCALE`: the panel's name in the circuit catalog, which of its wirings, and pixels per point |
| `displays.mapped.scale` | `MAPPED_DISPLAY_SCALE`: pixels per point, 1.0 |

`DisplayKeeper` keeps the loop running while the display is open. `QuitRequested` or a stop signal ends the application, and the display is given back.[^shell][^kernel]

It needs `gpio/contracts` and `gpio/memory` `^0.12.0` and an adapter with memory drivers. A 16-bit display and every wired panel need a [muxer](/muxing/muxing.md) for a painter of `ARGB8888`: for `RGB565_BE`, one to `RGB565` and one that swaps its bytes, such as `pixman,lvgl`.[^design]

[^host]: MappedDisplay
[^shell]: MappedDisplayShell
[^kernel]: DisplayApplication
[^design]: Displays design
