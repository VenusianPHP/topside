---
type: Reference
title: Config
description: config/toolkits.php, config/graphics.php, config/typography.php, config/engines.php, config/gpu.php, config/targets.php, config/windows.php and config/presentation.php keys - which toolkit runs, which recorder records, which typography driver plays each role, which engine draws and the middleware every pipeline runs, which GPU driver gives the device, the muxer and its dither, which stager opens staged windows, the first window's size.
resource: config/toolkits.php
tags: [topside, config]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-05T21:40:00Z }
sources:
  - id: toolkits
    resource: config/toolkits.php
    title: config/toolkits.php
  - id: graphics
    resource: config/graphics.php
    title: config/graphics.php
  - id: typography
    resource: config/typography.php
    title: config/typography.php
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

Merged by `TopsideServiceProvider`: `toolkits` from `config/toolkits.php`, `graphics` from `config/graphics.php`, `typography` from `config/typography.php`, `engines` from `config/engines.php`, `gpu` from `config/gpu.php`, `targets` from `config/targets.php`, `windows` from `config/windows.php`, `main.presentation` from `config/presentation.php`; published under the tag `surface-config`.[^toolkits]

| Key | Default | Meaning |
|---|---|---|
| `toolkits.default` | `env('TOOLKIT_DRIVER', 'null')` | the toolkit that runs: a name an adapter's provider registered (`appkit`, `qt`, `gtk`, `raven`); `null` refuses ("No default toolkit set") |
| `toolkits.color_scheme` | `system` | the colors every window is drawn in: `system`, `dark` or `light` (`Contracts\Toolkits\Styling\ColorScheme`); null is `system`, any other value is refused as the session starts. The session hands it to the adapter's `applyColorScheme()` once, as the toolkit starts |
| `toolkits.windows.default_menu` | `null` | the name of the menu profile a window shows when nothing gives it another; null for none (no adapter shows a bar yet) |
| `toolkits.windows.menus` | `[]` | menu profiles by name: each a `MenuBar` with no callbacks; see [Menu definitions](/architecture/menus.md) |
| `graphics.recorder` | `auto` | the recorder driver `graphics.recorders` makes by default: `php` (always works), `c` (needs the `drawlist` extension; refused without it), or `auto` (`c` when the extension is loaded, else `php`); see [Graphics](/architecture/graphics.md) |
| `typography.catalog`, `.shaper`, `.face`, `.breaker`, `.orderer` | `auto` | the driver each of `typography.catalogs`, `typography.shapers`, `typography.faces`, `typography.breakers` and `typography.orderers` gives: topside's own `c`, `php` or `auto` (`c` when the `letters` extension is loaded, else `php`, which the shaper, face and breaker refuse without `ffi`), or a name a library's package registered; a name not registered is refused with the registered ones listed. Each of the five managers makes topside's `c`, `php` and `auto` itself. See the [Typography design](/design/typography.md) |
| `typography.typesetter` | `auto` | the typesetter `typography.typesetters` gives: `c`, `php` or `auto`, as the five above |
| `typography.fonts` | `[]` | the fonts an application names: `name => [families, weight, slant, size]` or `name => [file, index, size]`. A file font asks for the family, weight and slant the catalog's `describe()` reads from its face; families, a weight or a slant the entry gives take their place |
| `typography.default` | `null` | the name `Typography::font()` gives with no name |
| `typography.files` | `[]` | font files and directories the application ships, added to the catalog |
| `typography.kept` | `512` | how many shaped paragraphs the typesetter keeps, the least recently used out first |
| `typography.masks` | `8 * 1024 * 1024` | bytes of glyph and run masks the typesetter keeps, the least recently used out first |
| `engines.default` | `env('ENGINE_DRIVER')` | the driver `engines` makes by default: a name a package's provider registered; with none named, the manager refuses and lists the registered drivers; see [Engines](/architecture/engines.md) |
| `engines.middleware` | `[]` | the application's drawing middleware for every pipeline, aliases or class names; inside a stage it runs after what packages pushed and before a pipeline's own list |
| `gpu.default` | `env('GPU_DRIVER')` | the GPU driver `gpu` makes by default: a name a driver package's provider registered; with none named, the manager refuses and lists the registered drivers; see [GPU](/architecture/gpu.md) |
| `targets.muxer` | `auto` | the muxer driver: `c`, `php` or `auto`; nothing reads it yet, as no muxer is built; see [Targets](/architecture/targets.md) |
| `targets.dither` | `ordered` | the dither a mux is run with: `none`, `ordered` or `diffused` (`Contracts\Targets\Dither`); nothing reads it yet |
| `windows.default` | `env('WINDOW_DRIVER')` | the stager staged windows are opened from: a name a stager package's provider registered; with none named, the manager refuses and lists the registered stagers; see [Windows](/architecture/windows.md) |
| `main.presentation.mode` | `toolkit` | the build the app opens |
| `main.presentation.window_size` | `[1024, 678]` | the first window's size |

[^toolkits]: config/toolkits.php
