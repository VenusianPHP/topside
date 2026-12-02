---
type: Module
title: Pixel formats
description: The format vocabulary - FormatSpec, its parts and their defaults, what it refuses so that one format has one spelling, its palette's rules, equals(), key(), describe(), what its bytes address (granularity() and rowBytes()) and the four named formats.
resource: src/Surface/NutsAndBolts/FormatSpec.php
tags: [topside, rendering, formats]
status: draft
generated: { by: claude-sonnet/5.5, at: 2026-12-01T04:47:14Z }
sources:
  - id: design
    resource: .okf/design/places.md
    title: The places a frame goes, pixel muxing
  - id: spec
    resource: src/Surface/NutsAndBolts/FormatSpec.php
    title: FormatSpec, with ChannelPalette and ChannelSpec beside it
  - id: enums
    resource: src/Surface/Contracts/NutsAndBolts/
    title: PixelFormat, BitDepth, BitOrder, Endianness, PageAxis, ScanDirection, ChannelOrder, AlphaKind, EInkColor and FormatSpecException
  - id: tests
    resource: tests/Unit/NutsAndBolts/FormatSpecTest.php
    title: FormatSpecTest.php
---

# The pieces

The words a format is stated in, built from [the pixel muxing section](/design/places.md#pixel-muxing). `PixelMemory` and `FrameRequest` state a format with them. There is no muxer yet.

| Piece | Where | What it is |
|---|---|---|
| `FormatSpec` | `Surface\NutsAndBolts` | readonly: how pixels lie in memory[^spec] |
| `ChannelPalette`, `ChannelSpec` | `Surface\NutsAndBolts` | the inks in order, at least one; each an `EInkColor` value, `inverted` and a `code` |
| Enums | `Surface\Contracts\NutsAndBolts` | `PixelFormat`, `BitDepth`, `BitOrder`, `Endianness`, `PageAxis`, `ScanDirection`, `ChannelOrder`, `AlphaKind`, `EInkColor`[^enums] |
| `FormatSpecException` | `Surface\Contracts\NutsAndBolts` | every refusal of a format, an empty `ChannelPalette` among them |
| `StatesFormat` | `Surface\Contracts\NutsAndBolts` | what says the pixel format its bytes are in: `formatSpec(): FormatSpec` |

# One spelling

The constructor takes `pixel_format`, `bit_depth`, `scan_direction`, `bit_order`, `endianness`, `page_axis`, `palette`, `channel_order` and `alpha`. A part the format uses and that is left null gets its default; a part it does not use stays null.[^spec]

| Pixel format and bit depth | Parts it uses, with their defaults |
|---|---|
| `ROW_MAJOR`, 32 | channel order (`RGBA`), alpha kind (`STRAIGHT`) |
| `ROW_MAJOR`, 12, 16, 18, 24 | channel order (`RGB`), byte order (`MSB`) |
| `ROW_MAJOR`, 2, 4, 8: index codes | bit order (`MSB_FIRST`), palette (none: gray levels) |
| `MONO_HORIZONTAL`, 1 | bit order (`MSB_FIRST`) |
| `MONO_VERTICAL_PAGE`, 1 | bit order (`LSB_FIRST`), page axis (`VERTICAL`) |
| `PLANAR`, 1 | bit order (`MSB_FIRST`), palette (required) |

Every format uses the scan direction (`TOP_TO_BOTTOM`).

Refused, each naming the part, and for a palette the ink's position:[^tests]

* A bit depth the pixel format has no layout for: `ROW_MAJOR` at 1 or 10, any other pixel format at anything but 1.
* A part the format does not use.
* A channel order of the other depths: 32 bits take `RGBA`, `BGRA`, `ARGB` and `ABGR`; 12 to 24 take `RGB` and `BGR`.
* A value that would spell the bytes of another format: page axis `HORIZONTAL` (those bytes are 1-bit rows), byte order `LSB` at 12, 18 or 24 bits, bit order `LSB_FIRST` at 8 bits.
* Planes with no palette, and in planes an ink that declares a code: a plane is found by its ink's position.
* In index rows: an inverted ink, more inks than the depth has codes, a code that does not fit the depth, and two inks with one code, an ink with no code having its position as its code. There is no other bound on a palette's size.

# What its bytes address

Two methods, arithmetic on the spec's own parts, for what writes or sends a rect of the format.[^spec]

| Pixel format and bit depth | `granularity()`: columns, rows | `rowBytes($columns)` |
|---|---|---|
| `MONO_VERTICAL_PAGE` | `[1, 8]` | `$columns`: one stored row is one page |
| `MONO_HORIZONTAL` and `PLANAR` | `[8, 1]` | `$columns / 8` |
| `ROW_MAJOR`, 2 | `[4, 1]` | `$columns * 2 / 8` |
| `ROW_MAJOR`, 4 | `[2, 1]` | `$columns * 4 / 8` |
| `ROW_MAJOR`, 12 | `[2, 1]` | `$columns / 2 * 3` |
| `ROW_MAJOR`, 8 and 16 | `[1, 1]` | `$columns` and `$columns * 2` |
| `ROW_MAJOR`, 18 and 24 | `[1, 1]` | `$columns * 3` |
| `ROW_MAJOR`, 32 | `[1, 1]` | `$columns * 4` |

* `rowBytes()` throws a `FormatSpecException` for a negative `$columns` and for one that is not a whole number of column groups. The byte offset of an aligned column `x` in its stored row is `rowBytes($x)`.
* The stored row of pixel row `y` is `intdiv($y, rows)`, or counted from the last when the scan runs bottom to top.

# Comparing and naming

* `equals()` compares `key()`, so two equal specs share a key and two unequal ones do not. A part spelled with its default is equal to the same part left null, and so is a code spelled as its position.
* `describe()` is the format in words, for a message: `16-bit rows, high byte first`. `RGB` and top to bottom go unsaid. No two unequal specs are described alike.
* A spec is a value: nothing compares two with `===`.
* Four named formats, each 32-bit rows: `bgra8Premultiplied()`, `rgba8Premultiplied()`, `bgra8Straight()`, `rgba8Straight()`. `named()` takes `bgra-premultiplied`, `rgba-premultiplied`, `bgra-straight` and `rgba-straight`.

[^spec]: FormatSpec
[^enums]: The enums and FormatSpecException
[^tests]: FormatSpecTest.php, which also builds each format the panel drivers build today, by its parts
