---
type: Module
title: Glyph shapes
description: What a package does to set text for painters that draw with shaders, from the driver it registers to the bytes, records and font shader it hands over, and when a painter asks for each.
resource: src/Surface/Contracts/Fonts/SuppliesGlyphShapes.php
tags: [fonts, text, shaders, painting]
status: draft
generated: { by: claude-opus/5.6, at: 2027-01-02T02:00:00Z }
sources:
  - id: supplies
    resource: src/Surface/Contracts/Fonts/SuppliesGlyphShapes.php
    title: SuppliesGlyphShapes
  - id: draws
    resource: src/Surface/Painting/Shading/DrawsGlyphShapes.php
    title: DrawsGlyphShapes
  - id: check
    resource: src/Surface/Painting/Testing/GlyphCheck.php
    title: GlyphCheck
---

For someone writing a package that sets text. To use fonts in an application, read [Fonts and text](/fonts/fonts.md).

# What the package is

It adds a text setting driver to `TextSettingManager` under a name, and that driver is a `SuppliesGlyphShapes`. It sets lines, as every text setting driver does. It also gives each glyph's shape as bytes, and the shader that turns those bytes into pixels. It does not paint, and no painter has to know it.

How the bytes are written is the package's own business. It gives the format a name, its encoding, and its shader names the same one in `reads`. A painter matches the two names and looks no further.

# What it answers

| Call | Answers |
|---|---|
| `line($text, $font, $size)` | a `SetLine`, whose `library()` is the driver's name |
| `shapes($run)` | a `ShapedGlyphs` for a run it set, or null when it cannot |
| `glyphShaders()` | a `ShaderSet` with the font shader, in every language the package ships |
| `paintingSideProviders()` | the providers a painting thread or process registers, so the driver is there as well. Lines are set where the application runs, and shapes are asked for where the painter is |

A `ShapedGlyphs` has the encoding, how many font units are one em, and a `ShapedPart` for each page the run reads. A part has its page and 32 bytes for each glyph, little-endian, in font units with y down:

| Bytes | Hold |
|---|---|
| 0 to 7 | where the glyph is on the line: x, y, two floats |
| 8 to 23 | the box around its ink: left, top, right, bottom, four floats |
| 24 to 27 | where its shape starts in the page, an unsigned integer the shader reads |
| 28 to 31 | an unsigned integer for the driver's own use, which its shader is given as it is |

A glyph with no ink, such as a space, has no record. A `GlyphPage` is memory the driver owns. It never moves, and is only filled further, so a glyph is written once for a font and serves every size.

# When a painter asks

1. It is made, and is handed the driver's shaders first and then the sets `painting.shaders` names. A font shader of the application's or an engine's, for the same encoding, is used in place of the driver's.
2. It first draws a run. It asks the driver the run names for its shapes, makes a mesh of each part's records, and uploads each page, or only what was filled since it last did.
3. It draws that run again. It asks for nothing and uploads nothing, whether the run moved, turned, grew or changed color.[^draws]

# What the shader is given

One draw a part, four corners of a strip, and an instance for each glyph:

| Input | Is |
|---|---|
| block at set 0, binding 0 | `GlyphBlock`, 64 bytes, std140, four `vec4`: pixels to clip space; font units to pixels; the run's origin in pixels; the color, premultiplied |
| texture at binding 1 | the page, whole numbers in the `DataFormat` it gives |
| attributes 0 to 3 | the record: `vec2` place, `vec4` box, `uint` start, `uint` the driver's own |

It answers the color times how much of the pixel the glyph covers. The vertex stage makes the quad a little larger than the box, so the edge has room to be smoothed.

A run in a gradient or a picture needs nothing more of the package: the painter draws the glyphs into a second target and keeps the gradient or picture where they have ink. Inside `into()` such a run is refused and logged.

# Check it

`GlyphCheck` holds every painter to known pixels with shapes of its own, `BoxGlyphs`, whose encoding is a rectangle. It is also the smallest working example of a driver, its shader and its records.[^check]

[^draws]: DrawsGlyphShapes
[^check]: GlyphCheck
