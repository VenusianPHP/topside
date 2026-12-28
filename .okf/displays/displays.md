---
type: Module
title: Displays with no window system
description: MappedDisplay and WiredPanel host a drawing surface on a display with no window system, in lent memory or over a bus; the shells, the one kernel and the config an application runs them with.
resource: src/Surface/Displays/
tags: [displays, framebuffer, drm, surface-host]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-15T08:00:00Z }
revised: { by: claude-fable-5-2/claude-code, at: 2026-12-27T23:00:00Z, note: "WiredPanel sends off the calling thread to a panel that can take it" }
sources:
  - id: host
    resource: src/Surface/Displays/MappedDisplay.php
    title: MappedDisplay
  - id: wired
    resource: src/Surface/Displays/WiredPanel.php
    title: WiredPanel
  - id: wired-tests
    resource: tests/Unit/Displays/WiredPanelTest.php
    title: WiredPanel on panels that keep what they are sent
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

`new WiredPanel($app, $panel, $name, $scale)`, where `$panel` is a booted ScrapyardIO `DisplayPanel`. Its `PanelLayout` is mapped to a `PixelFormat`: `RGB565_BE` or `R1_PAGES`; any other is refused. It lends no memory. Each changed rectangle goes to `transmitFrom()` as spans by address, and the panel has it when `output()` returns. The panel is turned on at `open()` and off at `close()`.[^wired]

### Off the calling thread

A panel that is a ScrapyardIO `TransmitsOffThread` and answers `transmitsOffThread()` true is sent its pixels by a worker, so `output()` does not wait for the bus:[^wired][^wired-tests]

- `output()` copies the changed rectangles into a frame of the display's own (a `SharedPixelBuffer` the size of the panel's picture), queues each with `transmitFromOffThread()`, and returns true. The worker reads that frame, never the painter's or the muxer's memory.
- **One frame is on its way at a time.** What `output()` is given meanwhile waits, its rectangles added together, and goes as one frame from the newest memory when the one before has arrived. More than eight waiting rectangles become all of the display. A bus slower than its frames shows the newest picture and skips the ones between.
- **A send a worker refused** is delivered on the calling thread from the staged frame, logged once, and the display sends with `transmitFrom()` from then on. The usual cause is a worker pool that runs processes: the job reads this process's memory, so an application turns on `io-pools.pool_workers.threads.enabled`.
- With no memory to stage in, it logs and sends on the calling thread.
- `close()` drops what waited, waits for the frame on its way, frees the staged frame, then turns the panel off.

Measured on a Pi 5 with an SSD1306 on I2C at 1 MHz, around `present()` on the caller's loop: 4.3 ms to 15.4 ms with `transmitFrom()`, by how much of the panel changed, and 0.7 ms to 1.3 ms off the thread, most of that the muxer.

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
[^wired]: WiredPanel
[^wired-tests]: WiredPanel on panels that keep what they are sent
[^shell]: MappedDisplayShell
[^kernel]: DisplayApplication
[^design]: Displays design
