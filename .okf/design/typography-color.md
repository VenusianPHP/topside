---
type: Design
title: The Typography component, color glyphs
description: The design for Surface\Typography, a draft, fifth part - stage 11, emoji and other color faces. The rules every part is held to, what mature libraries do, which color glyphs are drawn, the contracts a face, a catalog, a run and an engine gain, how a run's color image is made, how a color face is chosen for emoji, what each driver does, the bindings, what is refused, what each package changes, the tests and the build order.
tags: [topside, rendering, typography, fonts, design]
status: draft
generated: { by: claude-fable/5.2, at: 2026-12-07T23:50:00Z }
sources:
  - id: code
    resource: src/Surface/Contracts/Typography/FontFace.php
    title: FontFace, FontCatalog, Rasterizer, Typesetter, GlyphRun, GlyphReader, GlyphEngine, GlyphCapability, GlyphMask and MaskDepth at 4b6c46f; PHPFontFace's refusals of color bitmaps; read 2026-12-07
  - id: graphics
    resource: /design/graphics.md
    title: Graphics design, lines 584 and 714 - image() agreed, its Image type with no design yet
  - id: implementers
    resource: ../../jovian/venusian-blend2d/tests/Support/fonts.php
    title: The engine packages' suites implement FontFace, ShapedRun and GlyphRun themselves; read 2026-12-07
  - id: bindings
    resource: ../../php-io-extensions/freetype/SUPPORT.md
    title: ext-freetype (FT_LOAD_COLOR and FT_PIXEL_MODE_BGRA bound, ftcolor.h 0 of 9), ext-fontconfig (FC_COLOR), and the four engine extensions' 32-bit image calls; read 2026-12-07
  - id: freetype
    resource: https://freetype.org/freetype2/docs/reference/ft2-glyph_retrieval.html
    title: FreeType - FT_LOAD_COLOR, FT_PIXEL_MODE_BGRA, glyph layer management and glyph color management; read 2026-12-07
  - id: opentype
    resource: https://learn.microsoft.com/en-us/typography/opentype/spec/colr
    title: OpenType 1.9.1 - COLR, sbix and CBDT; read 2026-12-07
  - id: uts51
    resource: https://www.unicode.org/reports/tr51/
    title: UTS 51, Unicode Emoji - ED-6, ED-8 and ED-9 as its current revision has them, and the grammar of section 1.4.9 at revision 29, for Unicode 17.0; emoji-data.txt at 17.0.0; read 2026-12-07
---
This is the fifth part of [the Typography design](/design/typography.md): the detail of stage 11 of [its stages](/design/typography-build.md#stages).

# Status: draft

Written for Angel to read on 2026-12-07, at his asking, with the parts for stages [12](/design/typography-fitted.md) and [13](/design/typography-lines.md). Nothing on this page is built. Its proposals are 48 to 53 of [Proposals to approve](/design/typography-build.md#proposals-to-approve). Each line about the code was read in the source that day, and each line about a library in its own documentation.

# The rules every part is held to

Angel's, of 2026-12-07, in the order he gave them. Each section below says how it keeps them where that is not plain.

1. **Only a `php` driver uses FFI.** Not the setter, not a manager, not a value class, not a test, not a package.
2. **A `php` driver uses nothing of the `c` driver.** Not its extension, not its C built another way.
3. **A jovian package and a library's extension use no FFI, no `c` driver and no `php` driver.** A package calls the one extension it is named for, and answers topside's contracts.
4. **A question for Angel is never a way to a shortcut.** Where two ways were open, what mature libraries do settles it, and the page says which library and where. A number or a rule is the font's, the standard's or a library's own before it is this design's.
5. **No memory is brought into PHP.** No pixel, point, glyph number or position becomes a PHP string or array. PHP hands on addresses and reads scalars: a count, a size, a yes or no.

One more, which the code gives: **no call is added to a contract a package implements.** The engine packages' suites implement `FontFace`, `ShapedRun` and `GlyphRun` themselves, and the font packages implement `FontFace`, `FontShaper`, `FontCatalog` and `OrderedText`.[^implementers] A call added to one of those stops every one of them loading. So what a face, a catalog, a run or a reader gains is a contract of its own, implemented as well, as `GlyphReader` and `CaretBreaker` are. `Typesetter` and `Rasterizer` are topside's own, implemented by topside's drivers and its test fakes alone, and gain calls directly, as they did in stages 9 and 10.

# What it is

A glyph that is drawn in its own colors and not in the paint of its text: an emoji, a flag, a colored symbol. Today a face whose glyphs are in color is refused by topside's faces and passed over by every catalog.[^code]

The stage's line in the build page says color glyphs are "drawn through `Painter::image()` once the graphics component has its `Image` type". That type has no design.[^graphics] **This stage does not wait for it and does not use it.** A color glyph is part of a run, and a run already reaches an engine through `glyphs()`: the run gains a fourth form beside the run, the mask and the outline. Nothing is added to `Painter`.

# What mature libraries do

* **A color glyph is one of four kinds in a font file.** Layers of plain outlines, each in a palette color: "a linear sequence of glyphs that are stacked vertically as layers in bottom-up z-order". Pictures at fixed sizes, as PNG: "The CBDT table is used to embed color bitmap glyph data", and sbix's "one of 'jpg ', 'png ' or 'tiff', or the special format 'dupe'". A graph of gradients and transforms, which is version 1 of the layers table. A document of vector graphics, the SVG table.[^opentype]
* **FreeType draws the first two and not the others.** "The resulting color bitmaps, if available, have the FT_PIXEL_MODE_BGRA format, with pre-multiplied color channels." Its blending of layers "works only for glyphs in 'COLR' v0 tables", and: "There is no rendering support for 'COLR' v1 (with the exception of v1 tables that exclusively use v0 features)! You need a graphics library like Skia or Cairo to interpret the graphics commands stored in v1 tables." Of the fourth: "Note that FreeType itself can't render SVG documents".[^freetype]
* **A color glyph reaches a renderer as pixels in one layout.** "For each pixel, the format is BGRA, which means, the blue channel comes first in memory. The color channels are pre-multiplied and in the sRGB colorspace."[^freetype]
* **One palette entry is the text's own color.** "A palette entry index value of 0xFFFF is a special case indicating that the text foreground color" is used, which FreeType leaves "to be set up by the application outside of FreeType", black where the application sets none and the palette is not one for a dark background.[^opentype][^freetype]
* **Which characters are emoji is Unicode's to say.** A default emoji presentation character is "A character that, by default, should appear with an emoji presentation"; U+FE0F is "used to request an emoji presentation for an emoji character" and U+FE0E "to request a text presentation".[^uts51]

# Which color glyphs are drawn

**Proposed.** Every face driver draws the two kinds FreeType draws, and no driver draws the other two.

| Kind | Tables | Drawn | As |
|---|---|---|---|
| Layers | `COLR` version 0 with `CPAL` | yes | each layer's outline covered and tinted in its color, bottom up |
| Pictures | `CBDT` with `CBLC`, formats 17, 18 and 19; `sbix` of type `'png '`, and `'dupe'` followed to it | yes | the PNG's pixels, brought to the size asked |
| A graph | `COLR` version 1 | no | the glyph's own outline, in the text's paint |
| A document | `SVG ` | no | the glyph's own outline, in the text's paint |

* **Why not the last two.** FreeType draws neither, by its own words above, so the `freetype` face cannot answer them without a second graphics library, which a package may not require. Topside's own faces take the library's set, so the three drivers of the role answer the same glyphs in color. A font whose glyph has layers of both versions is drawn from its version 0 layers.
* **An `sbix` picture of type `'jpg '` or `'tiff'`** is not drawn, as FreeType reads `'png '` alone. Its flag for drawing the outline over the picture is not read: "Application support for bit 1 of the flags field is optional."[^opentype]
* **The palette is the font's first,** number 0, which is FreeType's until an application selects another. The text's own color, entry 0xFFFF, is the color the run is drawn in: see [the ink](#the-ink).

# What a face gains

**Proposed.** `Surface\Contracts\Typography\ColorFace`, which a face implements as well:

```php
/** A face with glyphs in color, beside FontFace. */
interface ColorFace
{
    /**
     * The glyph's layers, bottom first: each a glyph number of this face and its color, or null for the color the text
     * is drawn in. Null for a glyph with no layers.
     *
     * @return list<array{int, ?Color}>|null
     */
    public function layers(int $glyph): ?array;

    /**
     * The glyph's picture from the face's strike nearest $pixelsPerEm at or above it, or its largest. Null for a glyph
     * with none. It is lent: it holds until this face is next asked for a glyph.
     */
    public function picture(int $glyph, float $pixelsPerEm): ?GlyphImage;
}
```

`Surface\NutsAndBolts\GlyphImage` is where color pixels lie, as `GlyphMask` is where coverage lies:

| Field | What it is |
|---|---|
| `address` | the first pixel: four bytes a pixel, blue, green, red, alpha, premultiplied, sRGB |
| `width`, `height`, `stride` | pixels across, rows, and bytes from one row to the next |
| `left`, `top` | how far its top-left pixel lies from the glyph's origin, in its own pixels, y down |
| `pixelsPerEm` | the size its pixels are drawn for; a picture of a strike has its strike's |
| `owner` | what keeps the memory alive |

* **One layout for every engine.** It is FreeType's, byte for byte. Each of the four engine extensions binds a call that takes it where it lies: Blend2D's `BL_FORMAT_PRGB32`, PlutoVG's surface over an address, ThorVG's `TVG_COLORSPACE_ARGB8888` and LVGL's `LV_COLOR_FORMAT_ARGB8888_PREMULTIPLIED`.[^bindings] So no channel is moved and `FormatSpec` is not touched.
* **`layers()` answers scalars,** a few numbers for a glyph seen for the first time. No pixel and no point crosses PHP (rule 5). The layers' outlines are asked by `FontFace::outline()`, as any glyph's.
* **A face with color glyphs scales.** Its `sizes()` are empty whatever strikes it has, so a font is not refused at a size no strike has. `outlines()` is true for a face with a glyph table and false for one with pictures alone, as today.
* **A glyph with layers and a picture** is drawn from its layers, which scale.

# What a catalog gains

**Proposed.** `Surface\Contracts\Typography\ColorCatalog`, which a catalog implements as well:

```php
interface ColorCatalog
{
    /** As FontCatalog::covering(), over the faces with glyphs in color alone. */
    public function colored(FontRequest $request, float $size, int $codepoint, int $skip = 0): ?FontSource;
}
```

* **`covering()` answers color faces from this stage,** in its own order, as any face. Until now each catalog passed them over.
* **A face is in color** when it has `COLR` with `CPAL`, `CBDT` with `CBLC`, or `sbix`: the `c` and `php` catalogs read the table directory, and the `fontconfig` catalog asks with `FC_COLOR`, which its extension binds.[^bindings]

# Emoji take a color face

A character such as U+2764 is in most text fonts as a plain heart. With U+FE0F after it, it is asked for in color, and fallback by missing glyphs alone would never look for a color face.

**Proposed.** The typesetter gains one call, native as its others:

```php
/** @return list<array{int, int}> The byte ranges of the paragraph that are emoji in emoji presentation. */
public function emoji(string $text): array;
```

* **A range** is one match of UTS 51's `possible_emoji`: its `zwj_element`s joined by U+200D, each a character with `Emoji`, or two regional indicators, with its `emoji_modification`.[^uts51] It is in emoji presentation when its first character has `Emoji_Presentation` and U+FE0E does not follow it, or when U+FE0F follows it. Neighboring ranges are one. Both properties are in `emoji-data.txt`, which both repositories keep at 17.0.0.
* **The setter cuts each stretch at these ranges before it shapes,** as it cuts at a font's change. A range is shaped with the first face `ColorCatalog::colored()` answers for its first character whose shaping of the range lacks nothing, `$skip` counting up, as a fallback face is chosen today. With a catalog that is not a `ColorCatalog`, or when no color face serves, the range is shaped with the font's face as any text.
* **A font that is itself a color face** needs none of this: its own face is asked first, as today.
* **One native call for a paragraph,** and the kept paragraph holds its answer.

# What the typesetter and the rasterizer gain

**Proposed.** The typesetter keeps, for each glyph of a `ColorFace` it has placed, which kind it is. A glyph's kind does not depend on a size, so it is settled when a run is placed.

| Call | What it does |
|---|---|
| `unsorted(GlyphRun $run): array` | the glyph numbers of the run whose kind it does not keep; none for a face that is not a `ColorFace`, and none for a face it reads natively |
| `keepLayers(FontFace $face, int $glyph, array $layers): void` | the glyph is layers: these, kept as long as the face |
| `keepPlain(FontFace $face, int $glyph): void` | the glyph is drawn in the text's paint |
| `wanting(GlyphRun $run, float $pixelsPerEm): array` | the glyph numbers of the run that are pictures and whose picture for that size it does not keep; none for a face it reads natively |
| `keepPicture(FontFace $face, int $glyph, float $pixelsPerEm, GlyphImage $picture): void` | keeps one picture, copied into its own memory; the first one kept says the glyph is a picture |
| `image(GlyphRun $run, float $scale, Color $ink): ?GlyphImage` | the run's color glyphs as one image at a pixel scale, laid from a whole device pixel; null for a run with none |

* **When a run is placed,** `TextSetter::keepNewGlyphs()` asks `unsorted()`, and for each glyph the face's `layers()`: with layers, `keepLayers()` and each layer glyph's outline by `keepOutline()`; with none, `picture()` at the run's size, kept by `keepPicture()`; with neither, `keepPlain()`. So `ink()` has every glyph's box before anything is drawn.
* **`outline()` and `mask()` leave color glyphs out,** and `ink()` takes them in. A run's plain glyphs and its color glyphs are drawn by two forms, and no glyph by both.
* **`image()`** makes a layer's coverage with the rasterizer's `cover()`, at the quarter of a pixel its glyph lies on, and tints it into the image; it brings a picture to `size * scale` pixels per em and lays it on a whole pixel. It is kept under `masks`, by run, scale and ink.
* **A picture is asked again when a frame's scale needs a larger strike.** `TypesetRun` asks `wanting()` at `size * scale` before it asks `image()`, and hands each picture over, as the setter does at the run's size. Kept pictures are under `masks`: each can be asked of its face again, and a run holds its face.

The rasterizer, where every step that visits a pixel is:

| Call | What it does |
|---|---|
| `canvas(int $width, int $height): GlyphImage` | an image of that size with nothing in it |
| `tint(GlyphImage $canvas, GlyphMask $coverage, Color $color, int $x, int $y): void` | lays the color over the canvas through the coverage: each channel `c` of the premultiplied color times the coverage, over what is there |
| `resample(GlyphImage $picture, float $pixelsPerEm): ?GlyphImage` | the picture at another size: each new pixel is the average of the part of the picture it covers, by exact area, in premultiplied values |
| `over(GlyphImage $canvas, GlyphImage $image, int $x, int $y): void` | lays the image over the canvas |

"Over" is, for each channel in whole numbers, `s + (d * (255 - a) + 127) / 255`, with `s` the value laid, `d` the one there and `a` the alpha laid. The steps are written in integers in `ext-letters`' bundle, and the `c` and `php` rasterizers answer the same bytes.

## The ink

A layer with no color of its own is drawn in the text's. `image()` takes it as a `Color`: the run's paint when that is a `Color`, and opaque black for any other paint, which is FreeType's own foreground where none is set.[^freetype] A font's pictures and its colored layers do not read it.

# What a run and an engine gain

**Proposed.** `Surface\Contracts\NutsAndBolts\ColorRun`, which `TypesetRun` and the `c` recorder's `CGlyphRun` implement as well:

```php
interface ColorRun
{
    /** Whether the run has a glyph in color. */
    public function colored(): bool;

    /** The run's color glyphs at a pixel scale, laid from a whole device pixel; null for a run with none. */
    public function image(float $scale, Paint $paint): ?GlyphImage;
}
```

An engine draws a run as it does today, then, for a `ColorRun` that is `colored()`, its image.

* **Upright,** at its translation rounded to a whole device pixel, as a mask is. Under a transform that scales or turns, by its library's own transform of the image.
* **What an engine can lack** is `Surface\Contracts\Engines\RunCapability::IMAGES`, `'glyph-images'`, an enum of its own under `EngineCapability`, as `GlyphCapability` is: a case added to `GlyphCapability` would be an `UnhandledMatchError` in each package's `supportsGlyphs()` until it names it. No engine is asked a question of `RunCapability`, so no package matches on it, and [stage 13](/design/typography-lines.md#stroked-glyphs) adds a case to it. An engine that draws color runs is a `ColorEngine`, a contract with no call.
* **An engine that is a `GlyphEngine` and not a `ColorEngine`** is never handed an image. `DrawList::colors(): bool` says whether a list holds a colored run, as `runs()` says of any run, and the pipeline adds `RunCapability::IMAGES` to what was missed, one mail for each engine. The run's plain glyphs are drawn.

| Engine | The image |
|---|---|
| Blend2D | an image over the address in `BL_FORMAT_PRGB32`, by `bl_context_blit_image_d()` |
| PlutoVG | a surface over the address, as a texture on a filled box |
| ThorVG | a picture by `tvg_picture_load_raw()` in `TVG_COLORSPACE_ARGB8888` |
| LVGL | `lv_draw_image()` of an `LV_COLOR_FORMAT_ARGB8888_PREMULTIPLIED` buffer over the address |

Each cell is confirmed against its library in the stage that builds it, as stage 5's were.

# What each driver does

| Driver | Layers | Pictures |
|---|---|---|
| `freetype` | `FT_Get_Color_Glyph_Layer()`, one call a layer, and the palette's colors from `FT_Palette_Select()`: scalars, for a glyph seen for the first time | `FT_Select_Size()` of the strike, `FT_Load_Glyph()` with `FT_LOAD_COLOR`, and the slot's bitmap where FreeType keeps it, by address |
| `c` | `COLR` and `CPAL` read in `ext-letters`; the typesetter reads them natively, so `unsorted()` and `wanting()` answer none | `CBLC`, `CBDT` and `sbix` read, and the PNG decoded, in `ext-letters` |
| `php` | the same tables read in PHP, as scalars | the same, the PNG decoded in PHP into memory the face owns |

* **A PNG is decoded by the face.** `ext-letters` has no dependency and no system library, so it decodes: the stream of RFC 1950 and 1951, PNG's five filters, its color types 0, 2, 3, 4 and 6 at each bit depth, `PLTE` and `tRNS`, and Adam7. Other chunks are passed over, and the values are taken as sRGB. The result is premultiplied in the layout above. A file that does not hold what it says is refused for that glyph.
* **The `php` face decodes with no extension and no PHP string of pixels** (rules 2 and 5): it reads the file's bytes and writes each row in place through typed pointers into memory from `PHPMemory`, with scalars alone in PHP. PHP's own zlib functions answer a string of pixels, so they are not used.
* **The `freetype` face keeps nothing of topside's drivers** (rule 3): it answers the two calls from FreeType's own, and FreeType decodes its pictures.

# The bindings it adds

Each is the library's own function or field, under its C name.

| Extension | What it gains | For |
|---|---|---|
| `ext-freetype` | `FT_Get_Color_Glyph_Layer`, with `FT_LayerIterator`; `FT_Palette_Data_Get`, `FT_Palette_Select`, with `FT_Palette_Data` and `FT_Color` | a glyph's layers and their colors |
| `ext-letters` | the color tables, the PNG decoder, the four rasterizer calls, the typesetter's six, and the emoji ranges | topside's `c` drivers |
| `ext-drawlist` | whether a run it records is colored, and whether a picture or a group's tree holds one | `DrawList::colors()` |
| every other | nothing | |

# What is refused

| What | Where | Refusal |
|---|---|---|
| A picture whose PNG does not hold what it says, or is larger than an image is made | the `c` and `php` faces' `picture()` | "Cannot read" with the source's key and the glyph |
| A layer that names a glyph the face lacks, or a color the palette lacks | the faces' `layers()` | the same |
| A scale that is not a finite number above 0 | `ColorRun::image()` | names it |

All are a `TypographyException`. A color glyph an engine cannot draw is not a refusal: it is left out and reported.

# What each package changes

| Package | What changes |
|---|---|
| `venusian/topside` | `ColorFace`, `ColorCatalog`, `ColorRun`, `GlyphImage`, `RunCapability` and `ColorEngine`; the typesetter's and rasterizer's calls in both drivers; the `c` and `php` faces and catalogs; `TextSetter`'s emoji cut and its keeping of kinds; `TypesetRun` and `CGlyphRun` as `ColorRun`s; `DrawList::colors()` and the pipeline's report; `typography.masks`' line in the config's comment |
| `ext-letters`, `ext-drawlist`, `ext-freetype` | as [the bindings](#the-bindings-it-adds) |
| `jovian/venusian-freetype` | its face a `ColorFace` |
| `jovian/venusian-fontconfig` | its catalog a `ColorCatalog`; `covering()` no longer leaves color faces out |
| `jovian/venusian-blend2d`, `-pluto`, `-thor`, `-lvgl` | each engine a `ColorEngine`, drawing a `ColorRun`'s image |
| every other | nothing. `jovian/venusian-harfbuzz` shapes a color face as any other |

# Tests

Each case runs for the `c` and `php` drivers of its role. Memory is read with ext-posi, as the suite reads it today, and no test uses FFI (rule 1).

* **Fixtures** are written by the suite: a face of three layers, one of them in the text's color; a `CBDT` face and an `sbix` face of one strike each, their PNGs of each color type; a face with both.
* **Kinds.** A layered glyph, a picture glyph and a plain glyph of one run are each kept as their kind; `outline()` and `mask()` hold the plain one alone, and `ink()` all three.
* **Layers.** The image's pixels at chosen points are each layer's color where that layer alone covers, the upper one where two do, and the ink where the layer has no color; with a paint that is no `Color` the ink is black.
* **Pictures.** A picture at its strike's size is its PNG's pixels, premultiplied; at half the size each pixel is the average of four; at a scale that needs a larger strike the face is asked once more.
* **PNG.** Each color type, bit depth and filter, and an interlaced file, decode to values worked by hand; a stream cut short is refused.
* **Emoji.** U+2764 alone is shaped with the font's face, and with U+FE0F after it with the color face; a flag, a keycap and a joined family are one range each; U+FE0E keeps a default emoji character in the font's face; with no color face the font's face draws it.
* **An engine that is not a `ColorEngine`** is handed no image, its frame says `RunCapability::IMAGES` was missed, and the mail goes out once.
* **Each engine package's suite** draws a colored run upright and turned and reads chosen pixels. No test compares one engine's pixels with another's.
* **The `c` and `php` drivers answer the same bytes** for every case.

# Build order

1. **The rasterizer's four calls,** in `ext-letters` with their steps in its bundle, then both drivers.
2. **The color tables and the PNG decoder** in `ext-letters` and in the `php` face; both faces as `ColorFace`s; both catalogs as `ColorCatalog`s.
3. **The typesetter's six calls,** then `TextSetter`'s keeping of kinds, and `TypesetRun` as a `ColorRun`.
4. **Emoji ranges:** the typesetter's `emoji()` and the setter's cut.
5. **`RunCapability`, `ColorEngine`, `DrawList::colors()` and the pipeline's report,** with `ext-drawlist`'s part.
6. **The bindings of `ext-freetype`,** then `jovian/venusian-freetype` and `jovian/venusian-fontconfig`.
7. **The four engine packages.**

[^code]: `src/Surface/Typography/Faces/PHPFontFace.php:105`: "Face ... has its glyphs as color bitmaps ('CBLC' or 'sbix'), which a face reads in stage 11."; `Drivers/PHP/PHPSbitImage.php:222` and `:278`, a PNG image and 32 bits a pixel refused the same way. [The first part](/design/typography.md#the-contracts): "In this phase it answers no face whose glyphs are in color either".
[^graphics]: `.okf/design/graphics.md:584`: "Two more calls were agreed, `image()` and `glyphs()`. Each takes a type that has no design yet." and `:714`, "Images: an `Image` type and `Painter::image()`." `src/Surface/Contracts/Graphics/Painter.php` has no `image()`.
[^implementers]: `jovian/venusian-blend2d/tests/Support/fonts.php:318`, `:370` and `:562`, anonymous classes that implement `FontFace`, `ShapedRun` and `GlyphRun`; the same file in `-pluto`, `-thor` and `-lvgl`; `jovian/venusian-unibreak/tests/Fixtures/OneUnitRun.php`, a `ShapedRun`.
[^bindings]: `php-io-extensions/freetype/stubs`: `FT_LOAD_COLOR`, `FT_PIXEL_MODE_BGRA`, `FT_Select_Size`, `FT_Load_Glyph`; `SUPPORT.md:110`, "ftcolor.h (0 / 9)". `fontconfig/stubs`: `FC_COLOR`. `blend2d/stubs`: `bl_image_create_from_data`, `bl_context_blit_image_d`, `BL_FORMAT_PRGB32`; `plutovg/stubs`: `plutovg_surface_create_for_address`, `plutovg_canvas_set_texture`; `thorvg/stubs`: `tvg_picture_load_raw`, `TVG_COLORSPACE_ARGB8888`; `lvgl/stubs`: `lv_draw_image`, `LV_COLOR_FORMAT_ARGB8888_PREMULTIPLIED`.
[^freetype]: https://freetype.org/freetype2/docs/reference/ft2-glyph_retrieval.html (`FT_LOAD_COLOR`), `ft2-basic_types.html` (`FT_PIXEL_MODE_BGRA`), `ft2-layer_management.html` (`FT_Get_Color_Glyph_Layer`: "The returned elements are ordered in the z direction from bottom to top") and `ft2-color_management.html` (`FT_Palette_Set_Foreground_Color`: the foreground is "white opaque" when `FT_PALETTE_FOR_DARK_BACKGROUND` is present for the current palette, "and black opaque (BGRA value 0x000000FF) otherwise").
[^opentype]: https://learn.microsoft.com/en-us/typography/opentype/spec/colr, `/sbix` and `/cbdt`, OpenType 1.9.1: "Format 17: small metrics, PNG image data", "Format 18: big metrics, PNG image data", "Format 19: metrics in CBLC table, PNG image data".
[^uts51]: https://www.unicode.org/reports/tr51/: ED-6, ED-8 and ED-9; https://www.unicode.org/reports/tr51/tr51-29.html, section 1.4.9's `possible_emoji := zwj_element (\x{200D} zwj_element)*` with `zwj_element`, `emoji_modification` and `tag_modifier`. `tools/unicode/17.0.0/emoji-data.txt.gz` lists 418 ranges of `Emoji` and 296 of `Emoji_Presentation`.
