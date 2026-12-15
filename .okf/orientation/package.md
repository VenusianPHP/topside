---
type: Package
title: venusian/topside
description: The Venusian visual output framework at 0.11.6 — its split components, requirements, provider, config files, target outputs and the jovian packages that plug into it.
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
  - id: jovian
    resource: ../../jovian/
    title: The jovian topside-* packages
---

# Identity

`venusian/topside` 0.11.6, MIT, PHP `~8.4.27||^8.5.12`, namespace `Surface\` from `src/Surface/`. It conflicts with `venusian/framework` below 0.11.2 and requires only Voyager split components (console, contracts, filesystem, io-pools, nuts-and-bolts, pipeline) and `gpio/contracts`.[^composer]

# Split components

Each folder under `src/Surface/` with a `composer.json` is split to its own package, which the root `replace`s at `self.version`.[^composer]

| Package | Folder | Holds |
|---|---|---|
| `venusian-surface/contracts` | `Contracts/` | interfaces, enums, exceptions, value objects of every component |
| `venusian-surface/windowing` | `Windowing/` | library bridges, windows, loop resources — [bridge](/windowing/bridge.md), [window](/windowing/window.md) |
| `venusian-surface/drawing` | `Drawing/` | surfaces, the command buffer — [surface](/drawing/surface.md), [command buffer](/drawing/command-buffer.md) |
| `venusian-surface/painting` | `Painting/` | painters, routing, shared scenes — [painters](/painting/painters.md), [routing](/painting/routing.md) |
| `venusian-surface/toolkits` | `Toolkits/` | Kit, primitives, views, Sharp, menus, navigation — see the Toolkits section of the [index](/index.md) |
| `venusian-surface/input` | `Input/` | the Input front, its manager, the keyboard, pointer and game controller sinks — [input](/input/input.md) |
| `venusian-surface/nuts-and-bolts` | `NutsAndBolts/` | `TopsideApplicationShell`, `Color` |

`Core/` (kernel, shells, bootstrappers, console) is not split: it ships only in the whole package. A class in a split component therefore never imports from `Core/`.

# Provider and config

`Surface\Core\Providers\TopsideServiceProvider` is the one provider in `extra.venusian.providers`. It merges and publishes (tag `surface-config`) its config files, aggregates the Fonts, Images, Input, Painting, Toolkits and Windowing providers, and binds the three [console commands](/core/console.md).[^provider]

| Config key | File | Holds |
|---|---|---|
| `painting` | `config/painting.php` | `default` painter library, `libraries` |
| `windowing` | `config/windowing.php` | `default` windowing library |
| `ui-toolkits` | `config/ui-toolkits.php` | `default` toolkit, `starting_route`, `window`, `menus`, `sharp`, `libraries` |
| `window-stages` | `config/window-stages.php` | `default` stager, `window` (`bordered`, `resizable`, `quit_on_close`), `libraries` |
| `main.presentation` | `config/presentation.php` | `mode` (default `toolkit`), `starting_resolution` |
| `input` | `config/input.php` | `keyboard`, `pointer` and `gamepads`, each a `default` input driver; null takes the window's or the output's library |

No library is chosen by default: an installed package does nothing until its name is in a `default` key.

# Target outputs

The four places topside is to put pixels, in order:[^agents]

1. the drawing surface of a window stage
2. the drawing surface of a toolkit canvas
3. `/dev/fb` on a Linux device (an ST7796 over mipi-dbi-spi, or a terminal session on HDMI)
4. SPI/I2C IC panels

1 and 2 exist as [surface hosts](/drawing/surface.md); 3 and 4 do not yet.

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

Library, toolkit and engine names belong in those packages, never in topside. OS-family checks are generic and do belong in topside.

[^composer]: Package manifest
[^agents]: Project instructions
[^provider]: TopsideServiceProvider
[^repositories]: WindowBridgeRepository and its toolkit and painting twins
[^jovian]: The jovian topside-* packages
