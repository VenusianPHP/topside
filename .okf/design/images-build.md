---
type: Design
title: The Images component, the component and the build
description: The design for drawing an image, part 1 of four, a draft, fourth page - where a held image's pixels come from in the format an engine names, the converter role and its two drivers, Surface\Images as part 1 lays it out, the bindings, what is refused, what is not in it, the house rules, the five rules, the packages, the tests, the stages, what it shows about the color glyphs draft, and the proposals to approve.
tags: [topside, rendering, images, graphics, engines, design]
status: draft
generated: { by: claude-fable/5.2, at: 2026-12-07T23:55:00Z }
sources:
  - id: code
    resource: src/Surface/Targets/Muxers/CPixelMuxer.php
    title: CPixelMuxer, PixelMuxer, PixelMemory, FormatSpec and RecorderManager at 9101e36; tests/Unit/Core/DriverBordersTest.php and tests/Unit/Graphics/NativeNamesTest.php; read 2026-12-07
  - id: readers
    resource: ../../jovian/venusian-blend2d/src/Engine/Blend2DCompiler.php
    title: How an engine's reader tells a solid paint from a gradient; read 2026-12-07
  - id: places
    resource: /design/places.md
    title: Places design - pixel muxing, where alpha lands on a background, and MuxerManager with c, php and auto
  - id: engines
    resource: /design/engines.md
    title: Engines design - Angel's words on bindings
  - id: gpu
    resource: /design/gpu.md
    title: GPU design - the test engine and the table of shader debt
  - id: color
    resource: /design/typography-color.md
    title: Typography, color glyphs - GlyphImage, and how each engine draws a run's color image
  - id: drawlist
    resource: ../../php-io-extensions/drawlist/.okf/api/muxing.md
    title: ext-drawlist - its muxing steps as its bundle writes them, its stubs, and its AGENTS.md; read 2026-12-07
  - id: skia
    resource: https://raw.githubusercontent.com/google/skia/main/include/core/SkImage.h
    title: Skia - SkImages::RasterFromPixmap() and RasterFromPixmapCopy(); read 2026-12-07
  - id: qt
    resource: https://doc.qt.io/qt-6/qimage.html
    title: Qt 6 - QImage over an existing buffer and convertToFormat(); read 2026-12-07
---
This is the fourth page of [part 1 of the Images design](/design/images.md). Its status is on the first page.

# The rules it is held to

Angel's five, of 2026-12-07, as [the color glyphs page](/design/typography-color.md#the-rules-every-part-is-held-to) writes them down. Every line of this page is held to them.

1. **Only a `php` driver uses FFI.** Not a manager, not a value class, not a test, not a package.
2. **A `php` driver uses nothing of the `c` driver.** Not its extension, not its C built another way.
3. **A jovian package and a library's extension use no FFI, no `c` driver and no `php` driver.** A package calls the one extension it is named for, and answers topside's contracts.
4. **A question for Angel is never a way to a shortcut.** Where two ways were open, what mature libraries do settles it, and the page says which library and where. A number or a rule is a standard's or a library's own before it is this design's.
5. **No memory is brought into PHP.** No pixel becomes a PHP string or array. PHP hands on addresses, and reads scalars: a width, a height, a yes or no.

# Where a format comes from

An engine asks an image for the format its library takes as it lies. Blend2D, PlutoVG and LVGL take blue first, premultiplied. ThorVG takes its frame's byte order. A card takes its texture's. So pixels held in one format have to be written again in another, natively, once.

* **Mature libraries do this in the image's own layer.** Qt: `convertToFormat()` "Returns a copy of the image in the given format."[^qt] A renderer is never handed pixels it has to rewrite.
* **The muxer cannot do it.** Topside's muxer writes a frame for a place that shows it. A source with alpha "is put over a background before anything else", and "A target with an alpha is given full alpha".[^places] An image's alpha has to be kept. The muxer also takes a source and a target of one size, so it cuts no part.[^code]
* **The arithmetic is already written down.** The drawlist extension's bundle gives each step in whole numbers: a channel premultiplied is `(c * a + 127) / 255`, and a premultiplied one read back straight is `(c * 255 + a / 2) / a`, capped at 255, and 0 where the alpha is 0.[^drawlist] Red and blue change places for the other byte order. The same format is a copy.

**Proposed.** One role, the converter, with a manager, as each role of Typography that topside alone drives has.

```php
namespace Surface\Contracts\Images;

/** Writes 32-bit pixels again in another 32-bit format, whole or a part, and keeps their alpha. */
interface PixelConverter
{
    /** Whether this driver reads $from and writes $to. */
    public function converts(FormatSpec $from, FormatSpec $to): bool;

    /**
     * The pixels of $from inside the rect, in $to, top row first, rows packed, in memory the driver allocates, which
     * lives as long as the object answered.
     *
     * @throws ImageException When the pair is one this driver does not convert, the rect is empty or not inside
     *                        $from, or the memory cannot be had.
     */
    public function convert(PixelMemory $from, FormatSpec $to, int $x, int $y, int $width, int $height): PixelMemory;
}
```

| Manager | Registered as | Config key | Drivers |
|---|---|---|---|
| `Surface\Images\Converters\PixelConverterManager` | `images.converters` | `images.converter` | `c`, `php`, `auto` |

* **The formats are the four 32-bit ones `FormatSpec` names:** red first or blue first, straight or premultiplied.[^code] Both drivers convert every pair of them, and nothing else.
* **`auto` gives `c` where the drawlist extension is loaded and `php` where only `ffi` is,** and refuses where neither is, as `RecorderManager` does.[^code]
* **The `c` driver's C is in `ext-drawlist`,** beside the muxer, whose pixel code already holds these steps.
* **The `php` driver does the same steps in PHP,** writing through typed pointers into FFI memory it owns, with scalars alone in PHP. It is for development, as the `php` recorder is. Both drivers answer the same bytes.
* **No library's package registers one,** as none registers a typesetter or a rasterizer. A package can still `extend()` the manager, and whatever does so answers the whole contract.
* **One call for a format, a part, or both,** so a part in another format is written once and not copied twice.

# The component

**Proposed.** `Surface\Images`, the component `venusian-surface/images`, laid out as `Surface\Typography` is. It requires the contracts, nuts-and-bolts and engines components: the last for `PixelMemory`.

| Piece | Where | What it is |
|---|---|---|
| Contracts | `Surface\Contracts\Images` | `PixelConverter`, `ImageException` |
| Operand contract and its words | `Surface\Contracts\NutsAndBolts` | `Image`, `ImageSampling` |
| Reader, engine, capability | `Surface\Contracts\Graphics`, `Surface\Contracts\Engines` | `ImageReader`; `ImageEngine`, `ImageCapability` |
| Manager | `Surface\Images\Converters\PixelConverterManager` | registered as `images.converters` |
| Drivers | `Surface\Images\Converters\CPixelConverter`, `PHPPixelConverter` | topside's own |
| The image | `Surface\Images\HeldImage` | implements `Image`: pixels at an address, and what was converted from them |
| Facade | `Surface\Images\Images` | `of()`, `copy()` |
| Provider | `Surface\Images\ImagesServiceProvider` | registers the manager, and builds nothing |

| Call | What it does |
|---|---|
| `Images::of(PixelMemory $pixels): Image` | an image over those pixels where they lie. Nothing is copied. Its caller writes that memory no more |
| `Images::copy(PixelMemory $pixels): Image` | an image over a copy of them, in the same format, made by the converter. The caller's memory is its own again |

Both are in Skia, by these names' meanings. `RasterFromPixmap()`: "Creates CPU-backed SkImage from pixmap, sharing SkPixmap pixels." `RasterFromPixmapCopy()`: "As a result, pixmap pixels may be modified or deleted without affecting SkImage."[^skia] Qt's shared form is its constructor "that uses an existing memory buffer".[^qt]

* **`copy()` is how a finished frame becomes an image.** A frame's memory is drawn into again, so an image over it would change.
* **`of()` trusts its caller,** as the `php` recorder does. Memory that is written afterward is a wrong picture and no refusal: nothing can see the write.

**What a `HeldImage` answers**

1. **Its own memory,** when its format is one of those asked and its rows are packed. Nothing is made.
2. **Otherwise the first of the asked formats the converter writes,** converted once.
3. **A part** is converted once for each part and format.
4. **It keeps what was converted for as long as it lives.** So the same call answers the same memory, as [the contract says](/design/images-recording.md#the-image), and a picture compiled again each frame converts nothing again.

* **What that holds in memory** is the image's own pixels and, at most, a copy for each format asked: in practice one, for one engine. An author who makes an image in the engine's format holds no copy. It is freed with the image.
* **This is a rule for pixels that are held.** Whoever made a held image chose to hold its pixels. How long pixels decoded from a file live is part 3's question, and this rule does not answer it.

`config/images.php`, merged by `TopsideServiceProvider` as the other config files are:

| Key | What it is | Default |
|---|---|---|
| `converter` | the driver the manager gives: `c`, `php` or `auto` | `auto` |

# The bindings it adds

**Agreed**, in the engines design. Angel: "if you need more bindings you need to say so."[^engines]

| Extension | What it gains | For |
|---|---|---|
| `ext-drawlist` | the store's `DrawImage`, made from a width and a height; `DrawRecording::image()`; `DrawPicture::replay()` taking whether images are handed over and a value for each sampling, as it takes one for each fill rule; `holdsImages()` on a picture and on a group | the `c` recorder |
| `ext-drawlist` | one call beside `mux_rects()`: a rect of 32-bit pixels at an address, written into a `MuxImage` of the rect's size in another 32-bit format, with the alpha kept | the `c` converter |
| every other | nothing: every library call on the engines page is in its extension's stubs today | |

* **The new call's steps go in the extension's bundle,** beside its muxing steps, in the order they are done, so the `c` and `php` drivers answer the same bytes.[^drawlist]
* **It names no caller.** It takes addresses, sizes and two of the extension's own formats, as `mux_rects()` does.[^drawlist]
* **`ext-blend2d`, `ext-plutovg`, `ext-thorvg` and `ext-lvgl` gain nothing.** Each call was read in its stub: `bl_image_init_as_from_data()`, `bl_context_blit_scaled_image_d()` with its image area, `bl_context_set_global_alpha()` and `bl_context_set_hint()`; `plutovg_surface_create_for_address()` and `plutovg_canvas_set_texture()`; `tvg_picture_load_raw()`, `tvg_picture_set_filter()`, `tvg_paint_set_transform()` and `tvg_paint_set_opacity()`; `lv_draw_buf_init()` and `lv_draw_image()`.

# What is refused

| What | Where | Refusal |
|---|---|---|
| Memory in a format that is not one of the four | `Images::of()`, `Images::copy()` | names it with `describe()` |
| Memory wider or taller than 65,535 pixels, or under one pixel | `Images::of()`, `Images::copy()` | names the size |
| A part that is empty or not inside the image | `Image::part()` | names the part and the size |
| Memory that cannot be had | `Images::copy()`, `pixels()`, `part()` | names the size |
| An opacity outside 0 to 1, or a part outside the image | the `c` painter's `image()` | names the value; a `GraphicsException` |
| No driver registered under the configured name | the manager | lists the names that are |

All but the painter's are an `ImageException`, a `RuntimeException`. An image an engine cannot draw is not a refusal: it is left out and reported.

* **65,535 is the extension's own bound for an image it allocates,** and Blend2D's for one it wraps.[^drawlist] A held image is refused at that size when it is made, so no conversion is refused for size inside a frame.
* **Memory that cannot be had inside a frame** is caught by the engine's reader, which leaves the image out and reports it with `report()`. One image does not drop a frame.

# What is not in it

Each is a rule with its reason.

* **No file is opened.** Part 1 draws pixels. PNG is part 2, files and how long their pixels live are part 3, and JPEG is part 4.
* **An image is drawn, and is not a paint.** A paint that is an image would be a third kind of `Paint`, and each engine's reader takes a paint that is not solid as a gradient.[^readers] A picture with a shaped edge is `clip()` and then `image()`, and an engine without a clip to a path leaves it out and says so, as it does today.
* **Pixels in a PHP string are not taken** (rule 5). An image is made from a `PixelMemory`.
* **`Surface\Gpu`, the targets, the muxer and Typography are not changed.**
* **`TKImage` is not this.** It is a toolkit's own widget that shows a file, and it stays as it is.

# The house rules it touches

Each is a rule or a test that names where something may be, and each gains a place. Topside's suite and Angel's hooks hold them.[^code]

* **FFI.** Allowed in the `php` converter's file and nowhere else in the component, tests included. `DriverBordersTest` already takes a file named `PHP*` as a `php` driver's.
* **Pixels in PHP.** The rule against a PHP loop over pixels names the `php` pixel muxer; it gains the `php` converter.
* **Naming the extension.** The drawlist extension's names are allowed under `Surface\Graphics` and `Surface\Targets`. `CPixelConverter` is the third place: `src/Surface/Images` and `tests/Unit/Images`. `DrawImage` joins the store's names in `NativeNamesTest` and in `DriverBordersTest`.
* **A test reads memory with ext-posi** and uses no FFI, as the suite does today.

The hook rules are Angel's to edit. The stage that needs each one gives him the line.

# Against the five rules

| Rule | How part 1 keeps it |
|---|---|
| 1 | FFI is in `PHPPixelConverter` alone. The manager, `HeldImage`, the facade and the tests use none |
| 2 | The `php` converter is its own PHP on memory it owns. It calls nothing of `ext-drawlist` |
| 3 | An engine package calls its own extension, and asks `Image::pixels()` and `Image::part()`, a contract. No package converts, and no library's extension gains a call |
| 4 | No question is put to Angel. Each rule names the library it is from: Skia's shared and copied images, Qt's conversion, its sub-area copy and its hints, and the lines of each of the four libraries the engines page read |
| 5 | Addresses and sizes cross PHP. No pixel does: every library call named takes an address, and a conversion is one native call |

# What each package changes

| Package | What changes |
|---|---|
| `venusian/topside` | `Image`, `ImageSampling`, `ImageReader`, `ImageEngine`, `ImageCapability`, `PixelConverter`, `ImageException`; `Painter::image()`, `Picture::holdsImages()` and `DrawList::images()` in both recorders, with `CImage`; the pipeline's report and the kernel's and pipeline's two signatures; the `Surface\Images` component, its config and its provider; the tests' places in [the house rules](#the-house-rules-it-touches) |
| `ext-drawlist` | as [the bindings](#the-bindings-it-adds) |
| `jovian/venusian-blend2d`, `-pluto`, `-thor`, `-lvgl` | each engine an `ImageEngine` and its reader an `ImageReader`, drawing an image as [its row](/design/images-engines.md#how-an-engine-draws-an-image) says and keeping what it wrapped with the compiled picture |
| `apps/gpu-test` | its engine an `ImageEngine`: a reader that takes an image, a texture kept by device and by image, and a sampled quad in a shader written by hand, which joins the GPU design's table of shader debt[^gpu] |
| every other | nothing. No other extension, the four GPU driver packages, the font packages, the toolkit packages and the stagers do not change |

# Tests

Each case of the converter runs for the `c` and `php` drivers. Memory is read with ext-posi, and no test uses FFI (rule 1). Every image in the suite is made from pixels the test writes.

* **Formats.** Each of the twelve pairs of the four formats: red and blue in their places, a channel premultiplied and read back straight by the written steps, with values worked by hand, at an alpha of 0, of 255 and between. The same format is the same bytes.
* **A part.** A converted part holds the part's pixels and no other, rows packed; a source with padded rows converts to packed ones; an empty part and one outside the source are refused.
* **A held image.** `pixels()` with its own format answers its own memory; with another, converted memory, and the same memory when asked again; `part()` the same; memory in a format that is not one of the four, or 65,536 pixels wide, is refused by `of()`; after `copy()` the caller's memory is written and the image's pixels are as they were.
* **Recording.** `SameProgramTest` with `image`; `holdsImages()` and `images()`; an image's box through a transform in `bounds()` and `changed()`; each refusal of the `c` painter.
* **An engine that is not an `ImageEngine`** is handed no image, its frame says `ImageCapability::IMAGES` was missed, and the mail goes out once.
* **Each engine package's suite** draws an image upright, scaled, turned, mirrored, at half opacity, as a part, and with each sampling, and reads chosen pixels. An image drawn upright at a place between pixels is its own pixels, laid from a whole one. A part beside a neighbor of another color, drawn four times its size, has none of the neighbor's color at its edge. The image's memory reads the same bytes after a frame as before it. It asks `supportsImages()` for every case, and each case it answers no to is shown left out and reported. `SAMPLING` is the exception: an engine that answers no draws the image its one way, and its frame's `missed` is empty.
* **ThorVG's suite also** draws one image into a frame of each byte order, and the image's memory reads the same after both; and draws a second image whose memory lies where a freed one's lay, and reads the second's pixels.
* **LVGL's suite also** draws nothing for an image 16,384 pixels wide, and says `SIZE`; and draws a part 100 pixels wide of that image.
* **Blend2D's suite also** leaves out an image the library will not wrap, and says `SIZE`.
* **The test application** draws an image on glass on each GPU driver it runs.
* **No test compares one engine's pixels with another's.**
* **The `c` and `php` drivers answer the same bytes** for every case.

# Stages

**Proposed.** Each stage ends with a report to Angel: what was built, the test lines, any binding added.

1. **Topside, the operand and its recording.** `Image`, `ImageSampling`, `ImageReader`; `Painter::image()`, `holdsImages()` and `images()` in both recorders, with `ext-drawlist`'s store part; `ImageEngine`, `ImageCapability` and the pipeline's report. Tests with a fake image.
2. **Topside, the component.** `PixelConverter`, its manager and its two drivers, with `ext-drawlist`'s call and its steps in that bundle; `HeldImage`, the facade and the config.
3. **Blend2D and PlutoVG,** together. They are the two most unlike here: one has both samplings and one has one.
4. **ThorVG and LVGL,** together: one takes any transform and one does not, and each asks for a part in memory of its own.
5. **The test application's engine,** on the GPU drivers.

# What it shows about the color glyphs draft

[The color glyphs draft](/design/typography-color.md) has each of the four engine packages draw a run's color image, a `GlyphImage`: 32-bit pixels at an address, blue first, premultiplied, with a stride.[^color] That is the drawing this part designs, and its rows are these rows. The trace found two things its ThorVG row does not have. That draft is not changed by this page.

* **A `GlyphImage` has a stride, and ThorVG takes none.** One whose rows are not packed cannot be loaded as it lies.
* **A `GlyphImage` is always blue first, and ThorVG writes into pixels it borrows.** Drawn into a frame that is red first with `copy` false, the glyph's pixels are turned to red first in place, for every engine that draws them next. With `copy` true, as the package loads a mask today, ThorVG turns its own copy.

# Proposals to approve

1. `Image` as written: a size, pixels in a format an engine names, and a part's pixels, each packed, the same memory each time it is asked.
2. `Painter::image()` with an opacity, a sampling and a part, placed by the transform, with no pixel read outside a part; `ImageReader` as a contract of its own; `ImageSampling` with `SMOOTH` and `NEAREST`, and null for the library's own way.
3. Upright and unscaled, an image is laid from a whole device pixel, as a glyph mask is.
4. `Picture::holdsImages()`, `DrawList::images()`, and `CImage` over the store's `DrawImage`.
5. `ImageEngine` with `supportsImages()`; `ImageCapability` with `IMAGES`, `TRANSFORMS`, `SIZE` and `SAMPLING`; the pipeline's report for an engine that is not an `ImageEngine`.
6. Sampling is a hint, as in Qt: a library with one way draws its way, nothing is reported as missed, and `supportsImages()` answers the question ahead of time.
7. How each engine draws an image, row by row, with what the trace found: Blend2D's image area; PlutoVG's surface over a part; ThorVG asked for its frame's format alone, with `copy` false and the owner held by everything that holds a paint; LVGL with `part()`; an engine of shaders with a texture kept by device and by image.
8. The converter role: `PixelConverter` with `converts()` and `convert()`; the manager `images.converters` with `c`, `php` and `auto`, and no library's driver; the four 32-bit formats.
9. `Surface\Images` as part 1 lays it out; `Images::of()` and `Images::copy()`; `HeldImage`, which keeps what was converted for as long as it lives; `config/images.php` with `converter`.
10. The bindings: `ext-drawlist`'s store part and its one conversion call, and nothing in any other extension.
11. What is refused, and what is not in it.
12. The places the house rules gain.
13. The five stages, and the tests.

[^code]: `src/Surface/Targets/Muxers/CPixelMuxer.php`, `mux()`: `MuxException::sizesDiffer()` when "the two differ in size"; `src/Surface/Contracts/Targets/PixelMuxer.php`, `memory()`, where "The driver allocates it, and it lives as long as the object answered"; `src/Surface/NutsAndBolts/FormatSpec.php` (`bgra8Premultiplied()`, `rgba8Premultiplied()`, `bgra8Straight()`, `rgba8Straight()`, `describe()`); `src/Surface/Graphics/RecorderManager.php` (`createAutoDriver()`); `tests/Unit/Core/DriverBordersTest.php` (`phpDriverFile()`, `ffiName()`, `nativeName()`) and `tests/Unit/Graphics/NativeNamesTest.php` (`STORE_NAMES`).
[^readers]: `jovian/venusian-blend2d/src/Engine/Blend2DCompiler.php:204`: `$paint instanceof SolidPaint ? self::argb(...$paint->components()) : self::gradient($paint)`, with `gradient(GradientPaint $paint)`.
[^places]: [Pixel muxing](/design/places.md#pixel-muxing): "A source with alpha is put over a background before anything else." and "A target with an alpha is given full alpha, in its own `AlphaKind`."; the table of pieces, where `MuxerManager` is "registered as `muxer`; `createCDriver()`, `createPHPDriver()`, `createAutoDriver()`, as `RecorderManager` has them".
[^engines]: [The engines design](/design/engines.md), under "Vulkan", Angel's words on bindings.
[^gpu]: [The GPU component](/design/gpu.md), the table under "Shaders are a debt".
[^color]: [What a face gains](/design/typography-color.md#what-a-face-gains), the fields of `GlyphImage`, and [What a run and an engine gain](/design/typography-color.md#what-a-run-and-an-engine-gain), the table of engines, where ThorVG's row is "a picture by `tvg_picture_load_raw()` in `TVG_COLORSPACE_ARGB8888`".
[^drawlist]: `php-io-extensions/drawlist/.okf/api/muxing.md:123`, premultiplied: `(c · a + 127) / 255`; `:84`, "A premultiplied pixel reads back straight: `(c · 255 + a / 2) / a`, capped at 255 where a color exceeds its alpha, and `0x00000000` where `a` is 0"; `:102`, "The same format is copied"; `:103`, "Alpha lands on a background". `stubs/drawlist.stub.php`, `mux_rects(MuxFormat $from, int $fromAddress, int $fromStride, MuxFormat $to, int $toAddress, int $toStride, int $width, int $height, array $rects, int $dither)`; `stubs/MuxImage.stub.php`, "When the width or the height is outside 1 to 65535"; `AGENTS.md`, rules 3, 5, 6 and 11.
[^skia]: https://raw.githubusercontent.com/google/skia/main/include/core/SkImage.h, the comments of `SkImages::RasterFromPixmap()` and `SkImages::RasterFromPixmapCopy()`.
[^qt]: https://doc.qt.io/qt-6/qimage.html: `convertToFormat()`, and the constructor `QImage(uchar *data, int width, int height, qsizetype bytesPerLine, QImage::Format format, ...)`, "Constructs an image with the given width, height and format, that uses an existing memory buffer, data."
