---
type: Design
title: The Images component, files, an earlier draft
description: Parts 2 to 4 of the Images design as they were first written, kept for when each is designed - the decoder role, PNG and JPEG, opening a file, and how long decoded pixels live. Not traced through any library, not for approval, and replaced where part 1 says otherwise.
tags: [topside, rendering, images, graphics, engines, design]
status: draft
generated: { by: claude-fable/5.2, at: 2026-12-07T22:20:00Z }
sources:
  - id: code
    resource: src/Surface/Contracts/Graphics/Painter.php
    title: Painter, Picture, PictureReader, GlyphReader, GlyphRun, DrawList, both recorders' painters and pictures, FramePipeline, DrawingKernel, PixelMemory, FormatSpec, RecorderManager, RasterizerManager, CopyPass, Device and GpuException at 9101e36; read 2026-12-07
  - id: engines
    resource: /design/engines.md
    title: Engines design - the three cases, what is left out, and the drawing kernel
  - id: typography
    resource: /design/typography.md
    title: Typography design - a role as a manager with drivers; the typesetter and the rasterizer, which topside alone drives; recording a run; an engine that draws no runs
  - id: color
    resource: /design/typography-color.md
    title: Typography, color glyphs - Angel's five rules of 2026-12-07 as written down, and the PNG decoder its faces carry
  - id: study
    resource: ../../external/rendering-study/src/pages/Overview.jsx
    title: Rendering study - the goal, "drawing, text, images, video and audio once"; it has no page for images; read 2026-12-07
  - id: drawlist
    resource: ../../php-io-extensions/drawlist/AGENTS.md
    title: ext-drawlist - its rules, its stubs (MuxImage, MuxFormat, DrawGlyphRun, DrawRecording, DrawPicture) and .okf/api/muxing.md; read 2026-12-07
  - id: blend2d
    resource: ../../php-io-extensions/blend2d/lib/blend2d/blend2d/core/image.h
    title: Blend2D as ext-blend2d vendors it - core/image.h, core/pattern.h, core/context.h, core/runtime.h, codec/pngcodec.cpp, codec/jpegcodec.cpp, and the extension's stubs; read 2026-12-07
  - id: plutovg
    resource: ../../php-io-extensions/plutovg/lib/plutovg/include/plutovg.h
    title: PlutoVG as ext-plutovg vendors it - plutovg.h, source/plutovg-surface.c, source/plutovg-blend.c, source/plutovg-stb-image.h, and the extension's stubs; read 2026-12-07
  - id: thorvg
    resource: ../../php-io-extensions/thorvg/lib/thorvg/src/bindings/capi/thorvg_capi.h
    title: ThorVG as ext-thorvg vendors it - thorvg_capi.h, src/loaders/png and jpg, and the extension's stubs; read 2026-12-07
  - id: lvgl
    resource: ../../php-io-extensions/lvgl/lib/lvgl/src/draw/lv_draw_image.c
    title: LVGL 9.6.0 as ext-lvgl vendors it - src/draw/lv_draw_image.c, src/draw/lv_draw_buf.c, include/lvgl/draw/lv_draw_image.h and lv_image_dsc.h, src/image/lv_tjpgd.c, and the extension's stubs; read 2026-12-07
  - id: skia
    resource: https://raw.githubusercontent.com/google/skia/main/include/core/SkImage.h
    title: Skia - the SkImage class comment; read 2026-12-07
  - id: qt
    resource: https://doc.qt.io/qt-6/qpainter.html
    title: Qt 6 - QPainter::RenderHint and drawImage(), and QPaintEngine::hasFeature() at https://doc.qt.io/qt-6/qpaintengine.html; read 2026-12-07
---
**An earlier draft, kept and not for approval.** [The Images design](/design/images.md) is cut into four parts. This page is what was first written for parts 2 to 4, PNG, files and JPEG, before the cut. No line of it has been traced through a library's source as part 1's lines were, and part 1 replaces it wherever the two differ:

* **An image's contract and its engines** are part 1's. Where this page speaks of an engine's reader, of `imageFormats()` or of a keep, part 1's pages are the ones that hold.
* **`cut()` is not a decoder's call.** A part is made by part 1's converter.
* **How long decoded pixels live** is not settled here. It is designed in part 3, after a study of mature image stacks.

# The rules it is held to

Angel's five, of 2026-12-07, as [the color glyphs page](/design/typography-color.md#the-rules-every-part-is-held-to) writes them down. Each part designed from this page is held to them, and a line here that breaks one does not stand.

1. **Only a `php` driver uses FFI.** Not a manager, not a value class, not a test, not a package.
2. **A `php` driver uses nothing of the `c` driver.** Not its extension, not its C built another way.
3. **A jovian package and a library's extension use no FFI, no `c` driver and no `php` driver.** A package calls the one extension it is named for, and answers topside's contracts.
4. **A question for Angel is never a way to a shortcut.** Where two ways were open, what mature libraries do settles it, and the page says which library and where. A number or a rule is a standard's or a library's own before it is this design's.
5. **No memory is brought into PHP.** No pixel becomes a PHP string or array. PHP hands on addresses, and reads scalars: a width, a height, a yes or no.

# Where pixels come from

**Proposed.** One role, the decoder, with a manager, as each role of Typography has.[^typography]

```php
namespace Surface\Contracts\Images;

interface ImageDecoder
{
    /**
     * The file at $path, read whole into memory of the driver's own, with its header read.
     *
     * @throws ImageException When the file cannot be opened, is no image this decoder reads, or is too large.
     */
    public function open(string $path): EncodedImage;

    /**
     * The same, from $length bytes at $address, copied into memory of the driver's own.
     *
     * @throws ImageException As open().
     */
    public function read(int $address, int $length): EncodedImage;

    /**
     * The pixels of $from inside the rect, copied into memory of the driver's own, rows packed, in the same format.
     *
     * @throws ImageException When the rect is not inside $from.
     */
    public function cut(PixelMemory $from, int $x, int $y, int $width, int $height): PixelMemory;
}

/** An image as its file has it: its bytes, held, and its size. It does not change. */
interface EncodedImage
{
    /** @return array{int, int} width and height in pixels */
    public function size(): array;

    /** Whether it is decoded into $format. */
    public function writes(FormatSpec $format): bool;

    /**
     * Its pixels in $format, top row first, rows packed, in memory the driver's own side allocates, which lives as
     * long as the object answered.
     *
     * @throws ImageException When the bytes do not hold what their header says, or $format is one it does not write.
     */
    public function decode(FormatSpec $format): PixelMemory;
}
```

| Manager | Registered as | Config key | Drivers |
|---|---|---|---|
| `Surface\Images\Decoders\ImageDecoderManager` | `images.decoders` | `images.decoder` | `c`, `php`, `auto` |

* **Topside registers `c`, `php` and `auto`.** `auto` gives `c` where the drawlist extension is loaded and `php` where only `ffi` is, and refuses where neither is, as `RecorderManager` does.[^code]
* **No library's package registers one in this design,** as none registers a typesetter or a rasterizer.[^typography] A library's loader gives its own reading of a file, in one byte order, by the table above; a decoder has to write what each engine asks for. A package can still `extend()` the manager, and whatever does so answers the whole contract.
* **The driver allocates,** as `PixelMuxer::memory()` does: the `c` driver's memory is the extension's, and the `php` driver's is FFI memory it owns.
* **`read()` takes an address and a length,** for bytes that already lie in native memory. It takes no PHP string (rule 5).

## Topside's own drivers

**Proposed.** The `c` driver's C is in `ext-drawlist`, by Angel's word above, and names no library. The `php` driver does the same steps in PHP, writing its answer into memory through FFI, for development. Both answer the whole contract and the same bytes.

| | What it reads | From |
|---|---|---|
| PNG | the stream of RFC 1950 and 1951, the five filters, color types 0, 2, 3, 4 and 6 at each bit depth, `PLTE` and `tRNS`, and Adam7. Other chunks are passed over, and the values are taken as sRGB | the list the [color glyphs page](/design/typography-color.md#what-each-driver-does) gives its faces' decoder[^color] |
| JPEG | baseline and progressive frames with Huffman coding, 8 bits a sample; one component as gray, three as YCbCr, or RGB when the file's Adobe marker says so, four as CMYK or YCCK by the same marker | what `stb_image` reads: "JPEG baseline & progressive (12 bpc/arithmetic not supported, same as stock IJG lib)"[^plutovg] |

* **Why these two kinds of file.** They are the two every in-library decoder above reads. A file of another kind is refused when it is opened.
* **A PNG of 16 bits a channel** is cut to 8 by its high byte, as `stb_image` does: "top half of each byte is sufficient approx of 16->8 bit scaling".[^plutovg]
* **A JPEG's arithmetic is written down.** The inverse transform is the integer one `stb_image`'s is "derived from", IJG's `jidctint`, and chroma is brought up and turned to RGB in integers, by the steps that file gives.[^plutovg] They are written in the extension's bundle in the order they are done, as its muxing steps are, so the `c` and `php` drivers answer the same bytes.[^drawlist]
* **What is not applied.** An EXIF orientation, a gamma and a color profile are passed over, as `stb_image` passes them over.[^plutovg] An image is the file's rows as they are stored.
* **The formats they write** are the four 32-bit ones `FormatSpec` names: red first or blue first, straight or premultiplied. A premultiplied channel is `(c * a + 127) / 255`, the step the extension already has for the same thing.[^drawlist]
* **The largest image** is 65,535 pixels a side. That is `MuxImage`'s bound, Blend2D's `BL_RUNTIME_MAX_IMAGE_SIZE`, and the most a JPEG's header can say.[^drawlist][^blend2d] A file that says more, and an image whose memory cannot be had, are refused.
* **The `php` driver keeps memory out of PHP** (rules 2 and 5). The file is read by the C library straight into FFI memory, as `PHPFontBytes::read()` reads a font file, after PHP has opened it, so what PHP may not open is not read.[^code] Each row is written in place through a typed pointer, with scalars alone in PHP. PHP's own zlib functions answer a string of pixels, so they are not used.[^color]
* **The `php` driver visits a byte and a pixel at a time in PHP.** That is what makes it the slow one, and it is for development only, as the `php` recorder and the `php` drivers of Typography are.
* **This is a second PNG decoder in topside's C and a second in its PHP,** beside the ones the color glyphs draft gives its faces. This page does not change that draft. 

# The component

**Proposed.** `Surface\Images`, the component `venusian-surface/images`, laid out as `Surface\Typography` is. It requires the contracts, nuts-and-bolts and engines components: the last for `PixelMemory` and for the engine `prepare()` asks.

| Piece | Where | What it is |
|---|---|---|
| Contracts | `Surface\Contracts\Images` | `ImageDecoder`, `EncodedImage`, `ImageException` |
| Operand contract and its words | `Surface\Contracts\NutsAndBolts` | `Image`, `ImageSampling` |
| Reader, engine, capability | `Surface\Contracts\Graphics`, `Surface\Contracts\Engines` | `ImageReader`; `ImageEngine`, `ImageCapability` |
| Manager | `Surface\Images\Decoders\ImageDecoderManager` | registered as `images.decoders` |
| Drivers | `Surface\Images\Decoders\CImageDecoder`, `PHPImageDecoder`; the `php` driver's parts in `Surface\Images\Drivers\PHP` | topside's own |
| The image | `Surface\Images\DecodedImage` | implements `Image`: its `EncodedImage`, its size, and the pixels and parts decoded from it |
| Facade | `Surface\Images\Images` | `open()`, `read()`, `prepare()` |
| Provider | `Surface\Images\ImagesServiceProvider` | registers the manager, and builds nothing |

| Call | What it does |
|---|---|
| `Images::open(string $path): Image` | the file, relative to the application's base path or absolute, opened by the configured decoder. Each call reads the file as it is then and answers an image of its own |
| `Images::read(int $address, int $length): Image` | the same, from bytes in memory |
| `Images::prepare(Image $image, ?string $engine = null): void` | decodes the image now, in the first format of that engine's `imageFormats()` the decoder writes; the configured engine when none is named. Nothing for an engine that is not an `ImageEngine` |

* **Pixels live while something holds them.** A `DecodedImage` holds each format's pixels, and each part's, weakly. A CPU engine's wrapper holds them for as long as the picture that draws the image is kept, so they are decoded once for it. An engine of shaders lets them go after its upload, and they are freed.
* **`prepare()` holds what it decoded until those pixels are next asked for,** and no longer. So an image prepared before a frame is not decoded inside it, and a card's engine still frees them after its upload.
* **There is no bound and no cache of topside's own.** What is held is what a live picture draws from, so what an application holds decoded follows what it keeps on screen. Skia and Qt each put a number on a cache of their own; this design has no cache to put one on.[^skia][^qt]

`config/images.php`, merged by `TopsideServiceProvider` as the other config files are:

| Key | What it is | Default |
|---|---|---|
| `decoder` | the driver the manager gives: `c`, `php` or `auto` | `auto` |

# The bindings it adds

**Agreed**, in the engines design. Angel: "if you need more bindings you need to say so."[^engines]

| Extension | What it gains | For |
|---|---|---|
| `ext-drawlist` | the store's `DrawImage`, made from a width and a height; `DrawRecording::image()`; `DrawPicture::replay()` taking whether images are handed over and a value for each sampling, as it takes one for each fill rule; `holdsImages()` on a picture and on a group | the `c` recorder |
| `ext-drawlist` | `MuxSource`: an image file's bytes in the extension's memory, made from a path, or from an address and a length; its `width()` and `height()`; `decode(MuxFormat $format): MuxImage`, the picture in a 32-bit format, in an image the extension allocates; and a call that copies a rect of 32-bit pixels at an address into a `MuxImage` of its own | the `c` decoder |
| every other | nothing: every library call in the table above is in its extension's stubs | |

* **`ext-drawlist`'s rules gain a job.** Its guidance names a store, a muxer and type; decoding an image file is the fourth, and the sentence that says what it paints into pixels gains it. Rule 5 holds: plain C, no system library.[^drawlist]
* **An image file is untrusted, as a font file is:** every length and count read from it is checked against the bytes it lies in before anything is read.[^drawlist]
* **`ext-lvgl` gains nothing.** The first draft had it vendor LVGL's two decoders and take a path; LVGL now draws a buffer, with calls bound today.

# What is refused

| What | Where | Refusal |
|---|---|---|
| A file that cannot be opened | `Images::open()` | names the path |
| Bytes that are no image the decoder reads | `Images::open()`, `Images::read()` | names the path, or the length, and the decoder |
| A picture wider or taller than 65,535 pixels, or one whose memory cannot be had | `open()`, `read()` and `decode()` | names the size |
| Bytes that do not hold what their header says | `decode()` | names what was missing |
| A format the decoder does not write | `decode()` | names it with `describe()` |
| An opacity outside 0 to 1, or a part outside the image | the `c` painter's `image()` | names the value; a `GraphicsException` |
| No driver registered under the configured name | the manager | lists the names that are |

All but the painter's are an `ImageException`, a `RuntimeException`. An image an engine cannot draw is not a refusal: it is left out and reported.

* **Bytes that turn out bad when they are decoded** are found inside a frame, unless the image was prepared. An engine's reader catches that `ImageException`, leaves the image out, and reports it with `report()`, once for an image. It adds nothing to what the frame missed: the fault is the file's and not the engine's. One bad file does not drop a frame.
* **`Images::prepare()` throws it instead,** to the author, before any frame.

# What is not in it

Each is a rule with its reason.

* **An image does not fill a path.** The four libraries share no rule for what lies past an image's edge: Blend2D pads, repeats or reflects, PlutoVG's texture is plain or tiled, LVGL tiles into an area, and ThorVG's bindings have no shape filled with an image.[^blend2d][^plutovg][^lvgl][^thorvg] One call would mean four pictures. A picture with a shaped edge is `clip()` and then `image()`, and an engine without a clip to a path leaves it out and says so, as it does today.
* **An image does not move.** A file of several frames is opened as its first. A picture that changes is video, which has its own component in the study.[^study]
* **A file of another kind is refused.** WebP, BMP and the rest are read by no decoder here, whatever an engine's library could load.
* **Bytes in a PHP string are not taken** (rule 5). `read()` takes an address.
* **Nothing writes an image file.**
* **`Surface\Gpu`, the targets, the muxer and Typography are not changed.** A decoder writes the format an engine names, so no image passes through the muxer.


[^code]: `src/Surface/Contracts/Graphics/Painter.php` (`fill()`, `stroke()`, `save()`, `restore()`, `transform()`, `clip()`, `glyphs()`, and no `image()`); `Picture.php` (`holdsGlyphs()`); `src/Surface/Graphics/DrawList.php` (`runs()`); `Drivers/PHP/PHPPainter.php` and `PHPPicture.php`; `Drivers/C/CPainter.php`, `CPicture.php` and `CGlyphRun.php`; `src/Surface/Engines/FramePipeline.php:407-438` and `DrawingKernel.php:95`; `src/Surface/Engines/PixelMemory.php`; `src/Surface/NutsAndBolts/FormatSpec.php` (`bgra8Premultiplied()`, `rgba8Premultiplied()`, `bgra8Straight()`, `rgba8Straight()`); `src/Surface/Contracts/Targets/PixelMuxer.php` and `src/Surface/Contracts/Gpu/CopyPass.php`, which both take a `PixelMemory`; `src/Surface/Contracts/Gpu/Device.php:18` ("Every device renders to RGBA8"), which has `texture()` and no call that answers a largest size; `GpuException::textureNotMade()`; `src/Surface/Graphics/RecorderManager.php` (`createAutoDriver()`); `src/Surface/Typography/Drivers/PHP/PHPFontBytes.php` (`read()`); `src/Surface/Contracts/Gpu/TextureUse.php`, `SamplerFilter.php` and `RenderPass.php`.
[^engines]: [What an engine cannot draw](/design/engines.md#what-an-engine-cannot-draw): "It is left out and not drawn plainer. A shape without its clip, or a see-through group drawn solid, is a wrong picture, and it can cover a right one."; the capability table, where Blend2D and PlutoVG have no `GROUP_OPACITY`; and under "Vulkan", Angel's words on bindings.
[^typography]: [The managers and their drivers](/design/typography.md#the-managers-and-their-drivers), where the typesetter and the rasterizer have `c`, `php` and `auto` and "No library's package registers one"; [Recording a run](/design/typography.md#recording-a-run); and [How an engine draws a run](/design/typography-build.md#how-an-engine-draws-a-run) with "An engine that draws no runs".
[^color]: [The rules every part is held to](/design/typography-color.md#the-rules-every-part-is-held-to) and "A PNG is decoded by the face" under [What each driver does](/design/typography-color.md#what-each-driver-does).
[^study]: `external/rendering-study/src/pages/Overview.jsx:15`; `src/content/media.js` has the entries `text`, `video` and `audio`; `src/content/proposal.js:9`, Graphics "records shapes, paints, images and text into a Picture".
[^drawlist]: `php-io-extensions/drawlist/AGENTS.md`, rules 2, 5, 6 and 8; `stubs/MuxImage.stub.php` ("When the width or the height is outside 1 to 65535"), `MuxFormat.stub.php`, `DrawGlyphRun.stub.php`, `DrawRecording.stub.php` and `DrawPicture.stub.php` (`replay(object $reader, mixed $nonZero, mixed $evenOdd, bool $glyphs = true)`); `.okf/api/muxing.md`: "premultiplied: `(c · a + 127) / 255`". `php-io-extensions/letters/AGENTS.md`, rule 8: "A font file is untrusted".
[^blend2d]: `blend2d/core/pattern.h:23-25` (`BL_PATTERN_QUALITY_NEAREST`, `BL_PATTERN_QUALITY_BILINEAR`) and `core/context.h:55` (`BL_CONTEXT_HINT_PATTERN_QUALITY`); `core/runtime.h:23` (`BL_RUNTIME_MAX_IMAGE_SIZE = 65535`); the folder `codec/`, with `bmpcodec.cpp`, `jpegcodec.cpp`, `pngcodec.cpp` and `qoicodec.cpp`; `codec/pngcodec.cpp:65-67` ("TODO: [PNG] 16-BPC." and `return false`); `raster/rastercontext.cpp`, `blit_scaled_image_d_impl()`, which sets its source to the area with `init_image_source(image_impl, src_rect)` and samples by `hints().pattern_quality`. The extension's stubs: `bl_image_init_as_from_data`, `bl_context_blit_scaled_image_d(BLContextCore, BLRect, BLImageCore, ?BLRectI $img_area)`, `bl_context_set_global_alpha`, `bl_context_set_hint`, and `BL_EXTEND_MODE_PAD`, `_REPEAT` and `_REFLECT`.
[^plutovg]: `include/plutovg.h:1625-1631`, `plutovg_canvas_set_texture(canvas, surface, type, opacity, matrix)` with `PLUTOVG_TEXTURE_TYPE_PLAIN` and `_TILED`; `source/plutovg-surface.c:57-63`, `stbi_load()`; `source/plutovg-blend.c`, `plutovg_blend_texture()` and `blend_transformed_argb()`, which reads `texture->data` at `x >> 16`, `y >> 16`; `source/plutovg-stb-image.h:23-33` (the kinds of file), `:1200` (16 bits to 8), `:2429` ("derived from jidctint -- DCT_ISLOW"), `:3505` (`stbi__resample_row_hv_2`), `:3668` (YCbCr to RGB in fixed point) and `:3957-3966` (CMYK and YCCK by the Adobe marker); the file reads no `gAMA` or `iCCP` chunk and no EXIF orientation. The extension's stubs: `plutovg_surface_create_for_address(int $address, int $width, int $height, int $stride, object $owner)`.
[^thorvg]: `src/bindings/capi/thorvg_capi.h`: `tvg_picture_load()` ("A file with an unknown extension" is not supported), `tvg_picture_load_raw()`, `tvg_picture_set_size()` ("The picture content is resized while keeping the default size aspect ratio"), `tvg_picture_set_filter()`, `tvg_paint_set_clip()` ("restricts the drawing area of the paint object to the specified shape's paths") and `tvg_paint_set_opacity()`; `src/loaders/png/tvgPngLoader.cpp:40`, `lodepng_toSrgb()` when `iccp_defined`; the folders `src/loaders/jpg`, `png`, `raw`, `svg` and `webp`. `src/renderer/cpu_engine/tvgSwRaster.cpp:179-196`, `_interpUpScaler()`, which blends four pixels of the whole image and is handed no clip. The extension's stubs: `tvg_picture_load_raw(Tvg_Paint $picture, string|int $data, int $w, int $h, int $cs, bool $copy)`, which has no stride, and no call that fills a shape with a picture.
[^lvgl]: `src/draw/lv_draw_image.c:112-115` ("NOT draw if scale is negative or zero"), `:131-135` ("Couldn't get info about the image", and `return`) and `:376-386` ("The whole image is available, just draw it"; else "Partially decoded images cannot be transformed", and `return`); `src/image/lv_tjpgd.c:60`, `lv_image_decoder_set_get_area_cb()`; `include/lvgl/draw/lv_image_dsc.h:101` (`uint32_t stride: 16`); `src/draw/lv_draw_buf.c:249` (`data_size >= stride * h`) and `:258` (`header->stride = stride`); `include/lvgl/draw/lv_draw_image.h:69` (`opa`), `:77` (`antialias`), `:79-82` (`tile`) and `:89-95` (`image_area`: "the entire original, non-clipped area where the image is to be drawn"). The extension's stubs: `lv_draw_buf_init(?lv_draw_buf_t &$draw_buf, int $w, int $h, int $cf, int $stride, int $data, int $data_size)` and `lv_draw_image()`.
[^skia]: https://raw.githubusercontent.com/google/skia/main/include/core/SkImage.h, the comment of `class SK_API SkImage`.
[^qt]: https://doc.qt.io/qt-6/qpainter.html: `enum QPainter::RenderHint`, `QPainter::SmoothPixmapTransform`, and `drawImage(const QRectF &target, const QImage &image, const QRectF &source, ...)`. https://doc.qt.io/qt-6/qpaintengine.html: `hasFeature()`, and `QPaintEngine::PixmapTransform`, "The engine can transform pixmaps, including rotation and shearing."
