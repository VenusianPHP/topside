---
type: Module
title: Targets
description: What exists of the Targets component - the Target contract, the Presenter that draws a list on a target, ShowsDrawList, the pixel muxer's contract, its dither word, its two refusals and its config.
resource: src/Surface/Contracts/Targets/PixelMuxer.php
tags: [topside, rendering, targets]
status: draft
generated: { by: claude-sonnet/5.5, at: 2026-12-03T07:03:49Z }
sources:
  - id: design
    resource: .okf/design/places.md
    title: The places a frame goes, the muxer
  - id: contracts
    resource: src/Surface/Contracts/Targets/
    title: Target, PixelMuxer, Dither and MuxException (Paced and TargetListener are on disk, unused)
  - id: config
    resource: config/targets.php
    title: config/targets.php
  - id: tests
    resource: tests/Unit/Targets/
    title: DitherTest.php, MuxExceptionTest.php and FakeTargetTest.php
  - id: fake
    resource: tests/Fakes/Targets/FakeTarget.php
    title: FakeTarget
  - id: presenter
    resource: src/Surface/Targets/Presenter.php
    title: Presenter
  - id: shows
    resource: src/Surface/Targets/ShowsDrawList.php
    title: ShowsDrawList
---

# The pieces

What is built is the contract of a [target](/design/places.md#the-contracts) and the contract of the [muxer](/design/places.md#the-muxer), in `Surface\Contracts\Targets`.[^contracts] `Paced` and `TargetListener` are on disk and no longer part of a target: they come back with the frame loop, designed at the step that makes it final.[^design] No class in `Surface\Targets` implements `Target` or `PixelMuxer`, nothing is registered as `muxer`, and no pipeline converts a frame's format. The manager, the `c` and `php` drivers and the `MuxPixels` middleware are in the design and not built.

| Piece | What it is |
|---|---|
| `Target` | what a frame is presented on: `surface()`, `present()` |
| `PixelMuxer` | the contract: `muxes()`, `memory()`, `mux()`, `pixel()` |
| `Dither` | `NONE`, `ORDERED`, `DIFFUSED`, valued `none`, `ordered`, `diffused` |
| `MuxException` | a mux a driver cannot do |

`PixelMuxer` states each format with a [FormatSpec](/architecture/formats.md) and each image with the `PixelMemory` of [Engines](/architecture/engines.md).

# Target

A target has a surface and is not one: a toolkit primitive already answers `size()` in its own units, and a `DrawingSurface` answers it in pixels.[^design] Nothing in `Surface\Targets` implements `Target` yet. `EmbeddedICPanel`, of `Surface\Contracts\Panels`, extends it and adds nothing, and so does `TKCanvas`, of `Surface\Contracts\Toolkits\UI`: see [Primitives](/architecture/primitives.md).

| Method | What it says |
|---|---|
| `Target::surface(): DrawingSurface` | what an engine is handed to draw on: the size in pixels, the scale, what is lent and the formats wanted; asked again after a resize |
| `Target::present(FrameResponse $response): void` | shows a drawn frame, the rects of `$response->changed` from its frame; never called for a dropped frame |

`size()`, `scale()`, `lends()`, `lend()` and `formats()` are `DrawingSurface`'s, of [Engines](/architecture/engines.md).

The suite's `FakeTarget` hands out an `OffscreenSurface` of the size, scale and formats it is built with, and records each response it is told to present.[^fake]

# PixelMuxer

| Method | What it answers |
|---|---|
| `muxes(FormatSpec $from, FormatSpec $to): bool` | whether this driver reads `$from` and writes `$to` |
| `memory(FormatSpec $format, int $width, int $height): PixelMemory` | memory for an image of that size in `$format`, which the driver allocates and which lives as long as the object answered |
| `mux(PixelMemory $source, PixelMemory $target, array $rects, Dither $dither): array` | writes the pixels of `$source` inside each rect (`x, y, width, height`) into `$target`, in its format, and answers the rects written: each one given, grown to what the target's format can address |
| `pixel(PixelMemory $memory, int $x, int $y): int` | one pixel as `0xRRGGBBAA`, straight, for a check that reads a few chosen pixels |

# Refusals

`mux()` throws a `MuxException`.[^contracts] A message states each format with `describe()`.

| Named constructor | When |
|---|---|
| `pairNotMuxed(FormatSpec $from, FormatSpec $to)` | the pair is one the driver does not mux |
| `sizesDiffer(PixelMemory $source, PixelMemory $target)` | the source and the target differ in size |

# Presenter

`Surface\Targets\Presenter` draws a [draw list](/architecture/graphics.md) on a `Target` and presents what was drawn.[^presenter] It is built with the target and an engine name; null is the engine `Gfx` is configured with. It holds one frame and one pipeline for the target.

| Method | What it does |
|---|---|
| `shows(?DrawList $list): void` | shows `$list` and draws it; another list than the one shown is drawn into the same frame over nothing, which leaves nothing of the old one in any driver; null shows nothing, releases the frame and draws nothing |
| `redraw(): void` | draws the list again; nothing with no list, or while the surface has no width or no height |
| `list(): ?DrawList` | the list it shows |
| `release(): void` | lets go of the frame, the pipeline and the list |

A draw asks the target for its `surface()`. The frame is the one held while all of what it was made for stays the same: the surface's size, scale and `equals()` formats (compared against what the frame was made for: a `Frame` has no format of its own; read only when the engine takes none of the forms the surface lends, as `DrawingSurface` says, and none otherwise), the engine's answer, which is the first form the surface lends that the engine `takes()` or none, and the object lent in that form, asked with `lend()` at every draw and compared by identity. When any differs, the old frame is released first and the engine makes one on the surface, drawn over nothing: an engine makes a lent frame over what it was handed and does not ask the surface again. So a lender that answers the same object for the same place keeps its frame and its last draw, one that answers another each time costs a new frame each draw, and a form the engine does not take is not asked for. The engine is resolved once, at the first draw: the name given, else the one configured then; the pipeline and every frame after use it, whatever the configuration says later. The list goes through the pipeline with `FrameHolds::NOTHING` for a new frame and for another list, `LAST_DRAW` after; the kernel vouches the second when nothing wrote since, and a draw that was not drawn leaves nothing to vouch. When the frame was made for formats, the request asks for `PixelMemory` in them, so a frame in another format is dropped; a frame on a lent place is asked for in any form, so the target can show it on that place. `present()` is called for a drawn response and for no other. There is no retry, no timer and no skipping: whoever holds the presenter says when to draw.

# ShowsDrawList

`Surface\Targets\ShowsDrawList` is the draw-list half of a target that draws a list itself, shared by the toolkit canvas and the [staged window](/architecture/windows.md).[^shows] It holds a `Presenter` over the target and gives `shown()`, `setShown()`, `engine()`, `setEngine()` and `redraw()`. The target calls `redrawIfResized()` when its native may have changed, which draws again when the size in pixels or the scale differs from the last draw, and `releasePresenter()` when it goes. It asks the target for `readPixelSize()`, `readScale()` and `guardLive()`, and tells it `listShown()` after `setShown()`. What is not the same stays in each: the canvas's native hook, its `CanvasException` refusals and its one format; the window's list of formats and its `WindowException` refusals.

# Config

`config/targets.php` holds `muxer` and `dither`; see [Config](/api/config.md).[^config] Nothing reads either key yet.

[^design]: .okf/design/places.md
[^contracts]: src/Surface/Contracts/Targets/
[^config]: config/targets.php
[^fake]: FakeTarget
[^presenter]: src/Surface/Targets/Presenter.php
[^shows]: src/Surface/Targets/ShowsDrawList.php
