---
type: Module
title: Panels
description: "What exists of the Panels component - PanelIC, the target that is the wire to a display chip: what it asks of a chip, its surface, how present() turns the changed rects into spans of memory for the chip, and what it refuses."
resource: src/Surface/Panels/PanelIC.php
tags: [topside, rendering, panels]
status: draft
generated: { by: claude-sonnet/5.5, at: 2026-12-01T22:10:00Z }
sources:
  - id: design
    resource: .okf/design/places.md
    title: The places a frame goes, the embedded panel
  - id: panel
    resource: src/Surface/Panels/PanelIC.php
    title: PanelIC
  - id: contracts
    resource: src/Surface/Contracts/Panels/
    title: EmbeddedICPanel and PanelException
  - id: format
    resource: src/Surface/Contracts/NutsAndBolts/StatesFormat.php
    title: StatesFormat
  - id: tests
    resource: tests/Unit/Panels/PanelICTest.php
    title: PanelICTest.php, with the tests of the two kinds
  - id: fakes
    resource: tests/Fakes/Panels/
    title: FakeChip, FakeRefreshingChip, SilentChip and ArrayOnlyChip
---

# The pieces

A panel is a [target](/architecture/targets.md) over a display chip. Topside holds the panel and knows nothing of the chip's connection: the chip frames its bytes for its own bus.[^design]

| Piece | Where | What it is |
|---|---|---|
| `EmbeddedICPanel` | `Surface\Contracts\Panels` | a `Target` that adds nothing |
| `PanelException` | `Surface\Contracts\Panels` | what a panel refuses |
| `PanelIC` | `Surface\Panels` | abstract; built on a `DisplayPanel` that is also `StatesFormat` and `TransmitsFromMemory`[^panel] |
| `MonochromePanel`, `ColorTFTPanel` | `Surface\Panels` | concrete: an application asks for the kind of panel it wants by type; each inherits `PanelIC`'s constructor |
| `StatesFormat` | `Surface\Contracts\NutsAndBolts` | `formatSpec()`: the pixel format a chip takes its bytes in |

# What it asks of a chip

`new PanelIC($chip)` throws a `PanelException` unless the chip says its format (`StatesFormat`) and sends from memory (`TransmitsFromMemory`, of the GPIO contracts). It also refuses a chip whose format is planes: how a chip is handed more than one plane is decided with the e-paper panels, and `transmitFrom()` is not shaped for planes now.

# The kinds

`PanelIC` has one protected method, `kind(FormatSpec $format): bool`, which its constructor asks after the planes check, and which answers true there. A concrete class overrides it, and a chip it answers false for is refused with `PanelException::kindDiffers()`, naming the class asked for and the format in words.

| Class | Takes a chip whose format is |
|---|---|
| `MonochromePanel` | one bit a pixel: 1-bit rows or 1-bit vertical pages |
| `ColorTFTPanel` | color rows of 12, 16, 18 or 24 bits a pixel |

# Surface and present

* `surface()` is an `OffscreenSurface` of the chip's width and height, scale 1, lending nothing, with the chip's format as the one format wanted.
* `present()` takes the `PixelMemory` the response's frame gives and refuses a format that does not `equals()` the chip's, a size that differs, and rows closer than one row of the panel. It then does this for each changed rect, in order:

1. Clip it to the panel and drop it if nothing is left.
2. Grow it to whole groups of the format, by `FormatSpec::granularity()`: columns to its left and right, rows to its top and bottom, kept inside the panel.
3. Turn it into `[address, length]` spans, one for each stored row, from the memory's address and stride and `FormatSpec::rowBytes()`; rows that follow each other are one span.
4. Call `transmitFrom()` with the grown rect's origin and size.

* The stored rows go out in the order the format stores them. For a format that scans bottom to top the bottom row comes first, so a chip is handed its window's bytes exactly as it would be handed the whole frame cut to that window.
* Nothing reads a pixel: each step is arithmetic on integers, and `transmit()`'s list is never used for a frame.
* After the rects, `refresh()` is called once on a chip that is `RefreshesOnCommand`, when at least one rect was sent.
* A rect that is already grown grows to itself: the same spans and the same call.

# Refusals

| Named constructor | When |
|---|---|
| `PanelException::formatNotStated()` | the chip is not `StatesFormat` |
| `PanelException::memoryNotSent()` | the chip is not `TransmitsFromMemory` |
| `PanelException::planesNotSent()` | the chip's format is planes |
| `PanelException::kindDiffers()` | the chip's format is not the kind of the concrete class asked for |
| `PanelException::formatDiffers()` | the frame's format is not the chip's |
| `PanelException::sizeDiffers()` | the frame's size is not the panel's |
| `PanelException::strideTooSmall()` | the frame's stride is under the bytes of one row of the panel |

The suite's chips are in `tests/Fakes/Panels`: one that records each `transmitFrom()` and each `transmit()`, one that also records each `refresh()` in order, and two that lack a part a panel needs.[^fakes]

[^design]: .okf/design/places.md
[^panel]: src/Surface/Panels/PanelIC.php
[^fakes]: tests/Fakes/Panels/
