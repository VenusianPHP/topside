---
type: Package
title: venusian/topside
description: The Venusian visual output framework at 0.12.0 — its split components, requirements, provider, config files, target outputs and the jovian packages that plug into it.
resource: composer.json
tags: [orientation, composer, components, config]
status: draft
generated: { by: claude-code/claude-fable-5-2, at: 2026-12-14T19:30:00Z }
sources:
  - id: composer
    resource: composer.json
    title: Package manifest
  - id: agents
    resource: AGENTS.md
    title: Project instructions
  - id: provider
    resource: src/Surface/Core/Providers/TopsideServiceProvider.php
    title: TopsideServiceProvider
  - id: repositories
    resource: src/Surface/Windowing/WindowBridgeRepository.php
    title: WindowBridgeRepository and its toolkit and painting twins
  - id: split
    resource: .github/split.sh
    title: The split script
  - id: jovian
    resource: ../../jovian/
    title: The jovian topside-* packages
---

# Identity

`venusian/topside` 0.12.0, MIT, PHP `~8.4.27||^8.5.12`, namespace `Surface\` from `src/Surface/`. It conflicts with `venusian/framework` below 0.11.2 and requires only Voyager split components (console, contracts, filesystem, io-pools, nuts-and-bolts, pipeline) and `gpio/contracts`, each at `^0.12.0`.[^composer]

# Split components

Each folder under `src/Surface/` with a `composer.json` is split to its own package, which the root `replace`s at `self.version`. A `vX.Y.Z` tag runs `.github/split.sh`, which pushes each split to the repository of its name in the `venusian-surface` organization, on the `X.Y.x` branch, on `main` when the tag is main's head, and tags it. From 0.12.0 topside is what publishes `venusian-surface/*`.[^composer][^split]

A component requires every other component it uses, at `^X.Y.0` of the line; the split refuses a tag whose manifests carry another version, branch alias or constraint.[^split]

| Package | Folder | Holds |
|---|---|---|
| `venusian-surface/contracts` | `Contracts/` | interfaces, enums, exceptions, value objects of every component |
| `venusian-surface/windowing` | `Windowing/` | library bridges, windows, loop resources — [bridge](/windowing/bridge.md), [window](/windowing/window.md) |
| `venusian-surface/drawing` | `Drawing/` | surfaces, the command buffer — [surface](/drawing/surface.md), [command buffer](/drawing/command-buffer.md) |
| `venusian-surface/fonts` | `Fonts/` | font finders and loaders, the repository of open fonts, text and paragraphs |
| `venusian-surface/images` | `Images/` | image bridges, decoded images |
| `venusian-surface/displays` | `Displays/` | the hosts of a surface on a display with no window system — [displays](/displays/displays.md) |
| `venusian-surface/painting` | `Painting/` | painters, routing, shared scenes — [painters](/painting/painters.md), [routing](/painting/routing.md) |
| `venusian-surface/muxing` | `Muxing/` | the pixel muxer manager, its router, a surface's muxer — [muxing](/muxing/muxing.md) |
| `venusian-surface/toolkits` | `Toolkits/` | Kit, primitives, views, Sharp, menus, navigation — see the Toolkits section of the [index](/index.md) |
| `venusian-surface/input` | `Input/` | the Input front, its manager, the keyboard, pointer and game controller sinks — [input](/input/input.md) |
| `venusian-surface/media` | `Media/` | the Media front, its player, sound engine, decoder and sound output managers, the player and the joined player — [media](/media/media.md) |
| `venusian-surface/nuts-and-bolts` | `NutsAndBolts/` | `TopsideApplicationShell`, `Color`; Contracts and Toolkits require it |

`Core/` (kernel, shells, bootstrappers, console) is not split: it ships only in the whole package. A class in a split component therefore never imports from `Core/`.

# Provider and config

`Surface\Core\Providers\TopsideServiceProvider` is the one provider in `extra.venusian.providers`. It merges and publishes (tag `surface-config`) its config files, aggregates the Fonts, Images, Input, Media, Muxing, Painting, Toolkits and Windowing providers, and binds the three [console commands](/core/console.md).[^provider]

| Config key | File | Holds |
|---|---|---|
| `painting` | `config/painting.php` | `default` painter library, `libraries` |
| `muxing` | `config/muxing.php` | `drivers` in order of preference, `routes` naming one for a pair of formats |
| `windowing` | `config/windowing.php` | `default` windowing library |
| `ui-toolkits` | `config/ui-toolkits.php` | `default` toolkit, `starting_route`, `window`, `menus`, `sharp`, `libraries` |
| `window-stages` | `config/window-stages.php` | `default` stager, `window` (`bordered`, `resizable`, `quit_on_close`), `libraries` |
| `main.presentation` | `config/presentation.php` | `mode` (default `toolkit`), `starting_resolution` |
| `displays` | `config/displays.php` | `mapped`: the memory driver, the device and the scale; `panel`: the circuit, its wiring and the scale |
| `input` | `config/input.php` | `keyboard`, `pointer` and `gamepads`, each a `default` input driver; null takes the window's or the output's library |
| `media` | `config/media.php` | `player`, `sounds`, `decoder` and `output`, each the name of a driver |

No library is chosen by default: an installed package does nothing until its name is in a `default` key.

# Target outputs

The four places topside is to put pixels, in order:[^agents]

1. the drawing surface of a window stage
2. the drawing surface of a toolkit canvas
3. `/dev/fb` on a Linux device (an ST7796 over mipi-dbi-spi, or a terminal session on HDMI)
4. SPI/I2C IC panels

All four exist as [surface hosts](/drawing/surface.md).

# The jovian packages

Topside names no library. Each library is a `jovian/topside-*` package that registers a bridge in the container under `window-bridge:<name>`, `toolkit-bridge:<name>` or `painting-bridge:<name>`; the repositories look the name up there.[^repositories][^jovian]

| Package | Window | Toolkit | Painter | Input driver |
|---|---|---|---|---|
| `topside-appkit` | `appkit` | `appkit` | `core-graphics` | `appkit`: keys, pointer, controllers |
| `topside-gtk` | `gtk` | `gtk` | | `gtk`: keys, pointer |
| `topside-qt` | `qt` | `qt` | | `qt`: keys, pointer |
| `topside-raven` | `raven` | `raven` | | `raven`: keys, pointer |
| `topside-glfw` | `glfw` | | | `glfw`: keys, pointer, controllers |
| `topside-sdl3` | `sdl3` | | | `sdl3`: keys, pointer, controllers |
| `topside-evdev` | | | | `evdev`: the machine's keyboards, mice and controllers, Linux |
| `topside-blend2d`, `-cairo`, `-lvgl`, `-mindbrix`, `-plutovg`, `-thorvg` | | | one each, by the library's name | |

A package may also add a [pixel muxing](/muxing/muxing.md) driver. `topside-pixman` is only that: `pixman`, from `ARGB8888` to `ABGR8888`, `XBGR8888`, `RGB888` and `RGB565`. `topside-lvgl` adds `lvgl`: `RGB565` to `RGB565_BE` in place, and `ARGB8888` to `R1_PAGES`. `topside-sdl3` adds `sdl3`, with pixman's four. `topside-yuv` is only a driver too: `yuv`, with the same four and `ARGB8888` to `ABGR8888_STRAIGHT`.

A package may add a [media](/media/media.md) player. `topside-avkit` is only that: `avkit`, on macOS. So are `topside-gstreamer`, `gstreamer`, and `topside-vlc`, `vlc`, both on Linux and macOS. `topside-miniaudio`, `miniaudio`, and `topside-soloud`, `soloud`, add a sound engine. `topside-ffmpeg` adds the `ffmpeg` decoder and `topside-libsoundio` the `libsoundio` sound output, which topside joins into a player.

Library, toolkit and engine names belong in those packages, never in topside. OS-family checks are generic and do belong in topside.

[^composer]: Package manifest
[^agents]: Project instructions
[^provider]: TopsideServiceProvider
[^repositories]: WindowBridgeRepository and its toolkit and painting twins
[^split]: The split script
[^jovian]: The jovian topside-* packages
