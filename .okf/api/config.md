---
type: Reference
title: Config
description: config/toolkits.php, config/graphics.php, config/engines.php, config/gpu.php, config/targets.php, config/windows.php and config/presentation.php keys - which toolkit runs, which recorder records, which engine draws and the middleware every pipeline runs, which GPU driver gives the device, the muxer and its dither, which stager opens staged windows, the first window's size.
resource: config/toolkits.php
tags: [topside, config]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-03T03:10:29Z }
sources:
  - id: toolkits
    resource: config/toolkits.php
    title: config/toolkits.php
  - id: graphics
    resource: config/graphics.php
    title: config/graphics.php
  - id: engines
    resource: config/engines.php
    title: config/engines.php
  - id: targets
    resource: config/targets.php
    title: config/targets.php
  - id: windows
    resource: config/windows.php
    title: config/windows.php
  - id: gpu
    resource: config/gpu.php
    title: config/gpu.php
  - id: presentation
    resource: config/presentation.php
    title: config/presentation.php
---

# Schema

Merged by `TopsideServiceProvider`: `toolkits` from `config/toolkits.php`, `graphics` from `config/graphics.php`, `engines` from `config/engines.php`, `gpu` from `config/gpu.php`, `targets` from `config/targets.php`, `windows` from `config/windows.php`, `main.presentation` from `config/presentation.php`; published under the tag `surface-config`.[^toolkits]

| Key | Default | Meaning |
|---|---|---|
| `toolkits.default` | `env('TOOLKIT_DRIVER', 'null')` | the toolkit that runs: a name an adapter's provider registered (`appkit`, `qt`, `gtk`, `raven`); `null` refuses ("No default toolkit set") |
| `toolkits.color_scheme` | `system` | the colors every window is drawn in: `system`, `dark` or `light` (`Contracts\Toolkits\Styling\ColorScheme`); null is `system`, any other value is refused as the session starts. The session hands it to the adapter's `applyColorScheme()` once, as the toolkit starts |
| `toolkits.windows.default_menu` | `null` | the name of the menu profile a window shows when nothing gives it another; null for none (no adapter shows a bar yet) |
| `toolkits.windows.menus` | `[]` | menu profiles by name: each a `MenuBar` with no callbacks; see [Menu definitions](/architecture/menus.md) |
| `graphics.recorder` | `auto` | the recorder driver `graphics.recorders` makes by default: `php` (always works), `c` (needs the `drawlist` extension; refused without it), or `auto` (`c` when the extension is loaded, else `php`); see [Graphics](/architecture/graphics.md) |
| `engines.default` | `env('ENGINE_DRIVER')` | the driver `engines` makes by default: a name a package's provider registered; with none named, the manager refuses and lists the registered drivers; see [Engines](/architecture/engines.md) |
| `engines.middleware` | `[]` | the application's drawing middleware for every pipeline, aliases or class names; inside a stage it runs after what packages pushed and before a pipeline's own list |
| `gpu.default` | `env('GPU_DRIVER')` | the GPU driver `gpu` makes by default: a name a driver package's provider registered; with none named, the manager refuses and lists the registered drivers; see [GPU](/architecture/gpu.md) |
| `targets.muxer` | `auto` | the muxer driver: `c`, `php` or `auto`; nothing reads it yet, as no muxer is built; see [Targets](/architecture/targets.md) |
| `targets.dither` | `ordered` | the dither a mux is run with: `none`, `ordered` or `diffused` (`Contracts\Targets\Dither`); nothing reads it yet |
| `windows.default` | `env('WINDOW_DRIVER')` | the stager staged windows are opened from: a name a stager package's provider registered; with none named, the manager refuses and lists the registered stagers; see [Windows](/architecture/windows.md) |
| `main.presentation.mode` | `toolkit` | the build the app opens |
| `main.presentation.window_size` | `[1024, 678]` | the first window's size |

[^toolkits]: config/toolkits.php
