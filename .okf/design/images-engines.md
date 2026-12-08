---
type: Design
title: The Images component, engines
description: The design for drawing an image, part 1 of four, a draft, third page - how Blend2D, PlutoVG, ThorVG, LVGL and an engine of shaders each draw an image from pixels at an address, each row traced through the library's own draw path; ImageEngine and ImageCapability; what an engine leaves out; and an engine that draws no images.
tags: [topside, rendering, images, graphics, engines, design]
status: draft
generated: { by: claude-fable/5.2, at: 2026-12-07T23:55:00Z }
sources:
  - id: code
    resource: src/Surface/Contracts/Engines/GlyphEngine.php
    title: GlyphEngine, GlyphCapability, EngineCapability, FramePipeline, DrawingKernel, PixelMemory, CopyPass, RenderPass, TextureFormat and Device at 9101e36; read 2026-12-07
  - id: engines
    resource: /design/engines.md
    title: Engines design - what an engine cannot draw is left out and not drawn plainer
  - id: gpu
    resource: /design/gpu.md
    title: GPU design - who ships shaders ships the engine, CopyPass::pixels(), and what an engine keeps by device
  - id: typography
    resource: /design/typography-build.md
    title: Typography design - how an engine draws a run, and an engine that draws no runs
  - id: packages
    resource: ../../jovian/venusian-blend2d/src/Engine/Blend2DPicture.php
    title: How the four engine packages wrap and draw a glyph mask today - Blend2DPicture and Blend2DWalker, PlutoVGPicture and PlutoVGWalker, ThorVGCompiler, ThorVGFrame and ThorVGPicture, LVGLFrame and LVGLMask; read 2026-12-07
  - id: blend2d
    resource: ../../php-io-extensions/blend2d/lib/blend2d/blend2d/raster/rastercontext.cpp
    title: Blend2D as ext-blend2d vendors it - raster/rastercontext.cpp, raster/renderfetchdata_p.h, core/image.cpp and core/runtime.h; read 2026-12-07
  - id: plutovg
    resource: ../../php-io-extensions/plutovg/lib/plutovg/source/plutovg-blend.c
    title: PlutoVG as ext-plutovg vendors it - source/plutovg-blend.c, plutovg-paint.c and plutovg-matrix.c; read 2026-12-07
  - id: thorvg
    resource: ../../php-io-extensions/thorvg/lib/thorvg/src/renderer/tvgLoaderMgr.cpp
    title: ThorVG as ext-thorvg vendors it - src/renderer/tvgLoaderMgr.cpp, tvgLoader.h, tvgPicture.h, src/loaders/raw/tvgRawLoader.cpp, src/renderer/cpu_engine/tvgSwRenderer.cpp, tvgSwRaster.cpp and tvgSwImage.cpp, and thorvg_capi.h; read 2026-12-07
  - id: lvgl
    resource: ../../php-io-extensions/lvgl/lib/lvgl/src/draw/lv_draw_image.c
    title: LVGL 9.6.0 as ext-lvgl vendors it - src/draw/lv_draw_image.c, lv_draw_buf.c, sw/lv_draw_sw_img.c, sw/lv_draw_sw_transform.c, include/lvgl/draw/lv_image_dsc.h and config/lv_conf_internal.h; read 2026-12-07
  - id: qt
    resource: https://doc.qt.io/qt-6/qpainter.html
    title: Qt 6 - QPainter::RenderHint, and QPaintEngine::hasFeature() at https://doc.qt.io/qt-6/qpaintengine.html; read 2026-12-07
---
This is the third page of [part 1 of the Images design](/design/images.md). Its status is on the first page.

# The rules it is held to

Angel's five, of 2026-12-07, as [the color glyphs page](/design/typography-color.md#the-rules-every-part-is-held-to) writes them down. Every line of this page is held to them.

1. **Only a `php` driver uses FFI.** Not a manager, not a value class, not a test, not a package.
2. **A `php` driver uses nothing of the `c` driver.** Not its extension, not its C built another way.
3. **A jovian package and a library's extension use no FFI, no `c` driver and no `php` driver.** A package calls the one extension it is named for, and answers topside's contracts.
4. **A question for Angel is never a way to a shortcut.** Where two ways were open, what mature libraries do settles it, and the page says which library and where. A number or a rule is a standard's or a library's own before it is this design's.
5. **No memory is brought into PHP.** No pixel becomes a PHP string or array. PHP hands on addresses, and reads scalars: a width, a height, a yes or no.

# How an engine draws an image

**Proposed.** Every engine draws an image from pixels at an address, with its own library's calls. Each row below was read through the library's own draw path, to the line that reads the pixels, and its footnote gives the lines. A row that could not be read that far is not in the table.

| Engine | The pixels it asks for | How it takes them | How it draws |
|---|---|---|---|
| Blend2D | premultiplied B, G, R, A | an image over the address, `bl_image_init_as_from_data()` in `BL_FORMAT_PRGB32`, as it wraps a glyph mask today | `bl_context_blit_scaled_image_d()` under the context's transform, with its image area for a part; `bl_context_set_global_alpha()` for the opacity; `bl_context_set_hint()` with `BL_CONTEXT_HINT_PATTERN_QUALITY` for the sampling[^blend2d] |
| PlutoVG | premultiplied B, G, R, A | `plutovg_surface_create_for_address()`, over the image or over a part of it where it lies, at the image's stride | `plutovg_canvas_set_texture()` with `PLUTOVG_TEXTURE_TYPE_PLAIN` and the opacity, then a filled rect of the surface's size[^plutovg] |
| ThorVG | premultiplied, in the byte order of the frame it is drawing; for a part, `part()` | `tvg_picture_load_raw()` with `copy` false | `tvg_paint_set_transform()`, `tvg_paint_set_opacity()`, `tvg_picture_set_filter()`[^thorvg] |
| LVGL | premultiplied B, G, R, A; for a part, `part()` | a draw buffer over the address with `lv_draw_buf_init()` in `LV_COLOR_FORMAT_ARGB8888_PREMULTIPLIED`, as its frame's own premultiplied buffer is drawn today | `lv_draw_image()`, with the descriptor's `opa`, `antialias`, `rotation`, `scale_x`, `scale_y` and a pivot at the image's first pixel[^lvgl] |
| An engine of shaders | the bytes of its texture's format, premultiplied or straight as its shader reads them | `CopyPass::pixels()` into a texture made with `TextureUse::SAMPLED` | a quad in a shader of its own, with a `Sampler` of `SamplerFilter::LINEAR` or `NEAREST`[^gpu] |

What the trace found, library by library. Each line is a rule the engine's package keeps.

**Blend2D**

* **A part is not read past.** The blit hands its fetcher the area's first pixel, the image's stride and the area's width and height, so the area is the whole source the fetcher knows.[^blend2d]
* **The opacity and the sampling are the context's.** Every blit is set up with the context's global alpha and reads its pattern quality hint, which starts as bilinear.[^blend2d] The reader sets both around the blit and puts them back.
* **Blend2D wraps no image past 65,535 pixels a side.**[^blend2d]

**PlutoVG**

* **A part is a surface over the part where it lies.** The surface takes a stride, so its address is the part's first pixel and its width and height are the part's. A pixel outside the surface is never read: the texture reads `data + y * stride` only for an `x` and a `y` inside the surface's width and height, and answers a clear pixel for any other.[^plutovg]
* **Why not the whole image with a rect over the part.** A device pixel at the rect's edge whose center lies outside the rect is still painted, with part coverage, from the texture pixel under its center. That pixel is the part's neighbor.[^plutovg]
* **The texture's matrix maps the surface to drawing units.** PlutoVG multiplies it by the canvas's matrix and inverts the product. So an identity matrix puts the surface's first pixel at the origin, which is where the contract puts an image.[^plutovg]
* **It has one way of sampling:** the pixel under the center, with no blending of neighbors.[^plutovg]

**ThorVG**

* **ThorVG writes into pixels it borrows.** Before it draws a picture it turns the picture's memory to its canvas's byte order, and premultiplies it, in place.[^thorvg] So its engine asks an image for exactly one format: premultiplied, in the byte order of the frame it draws. Then both steps find nothing to do, and the image's memory is not written. `venusian-thor` picks its canvas's byte order from the frame's format today.[^packages]
* **It keeps a borrowed picture by its address alone.** With `copy` false, a second load at the same address is handed the first load's picture, whatever its size.[^thorvg] The entry lives until the last ThorVG paint made from it is freed. So everything that holds a paint made from an image's memory holds that memory's owner as well, and lets the paint go first: the compiled picture's template and each scene duplicated from it.
* **Why `copy` false.** With `copy` true ThorVG holds a second copy of every image for as long as it is drawn. The package loads a glyph mask that way today, where the copy is small.[^packages]
* **It reads rows of `width * 4` bytes** and takes no stride.[^thorvg] An image's pixels are packed by the contract, so every image loads. A part cannot lie inside the image for it, so it asks `part()`.
* **Any transform.** A move alone is drawn directly, one that scales along the axes by its scaled path, and anything else by its mapped triangles.[^thorvg]

**LVGL**

* **A move, a turn and a scale along each axis, and nothing else.** `lv_draw_image()` returns without drawing when a scale is 0 or less, and its descriptor has no shear. `venusian-lvgl` already works a transform out into those parts for a glyph mask, and gives up on one that mirrors or shears.[^lvgl][^packages]
* **Its place, its scale and its turn are whole numbers:** a pixel, a 256th and a tenth of a degree.[^lvgl]
* **It holds a row's bytes in 16 bits.** Its image header has `stride: 16`, and `lv_draw_buf_init()` stores a stride there with no check, so a row of four bytes a pixel holds 16,383 pixels at most.[^lvgl]
* **A part is `part()`,** so that a part of a wider image is still drawn: a buffer that starts inside an image carries the image's stride.
* **Premultiplied pixels are built in.** The software renderer's support for them is on wherever the renderer is, and the package draws its frame's own premultiplied buffer through `lv_draw_image()` today.[^lvgl][^packages]

**An engine of shaders**

**Agreed**, in the GPU design: shaders are drawing logic, whoever ships them ships the engine, and `Surface\Gpu` and its four drivers hold no shader and know nothing of draw lists.[^gpu] So an image changes nothing in `Surface\Gpu` or in a GPU driver's package.

1. The engine asks `pixels()` for the formats whose bytes lie as its texture's `TextureFormat` does, `RGBA8` or `BGRA8`.[^code]
2. It makes a texture of the image's size with `TextureUse::SAMPLED` and uploads once with `CopyPass::pixels()`, which refuses another byte order.[^code]
3. It draws a quad with a shader of its own, binding the texture and a `Sampler` with `RenderPass::textures()`.[^code]
4. It keeps the texture by device and by image, held weakly, as the GPU design says of everything an engine makes on a device.[^gpu]
5. **A part** is `part()` as a texture of its own, or the image's texture with coordinates its shader holds half a pixel inside the part. A smooth sampler given the part's own edge reads the part's neighbors.
6. **A texture the card refuses** is a `GpuException` from `Device::texture()`. The reader catches it, leaves the image out, and adds `ImageCapability::SIZE` to what the frame missed. A device has no call that answers its largest texture, so the refusal is the only answer there is.[^code]

## What every engine keeps to

* **Upright and unscaled, an image is laid from a whole device pixel,** as a glyph mask is. PlutoVG, ThorVG and LVGL each do this in their own code: PlutoVG cuts the offset to a whole number, ThorVG rounds it, and LVGL's places are whole numbers.[^plutovg][^thorvg][^lvgl] The Blend2D reader rounds the offset itself, as it does for a mask today, and so does the PlutoVG reader, since cutting is not rounding.[^packages] An engine of shaders rounds in its own code. So an image drawn at its own size is its own pixels on every engine.
* **A CPU engine copies nothing.** Each of the four wraps the address where the pixels lie, and what it wraps holds the `PixelMemory`'s owner.
* **A CPU engine keeps what it wrapped with the compiled picture that draws the image,** where each keeps a glyph mask today.[^packages] It asks `pixels()` when it compiles the picture. A picture recorded again each frame is compiled again each frame, and is handed the same memory each time: see [the pixels a held image answers](/design/images-recording.md#the-image).
* **An engine asks only for formats its library takes as they lie.** No engine converts pixels, and none loops over them in PHP.

# What an engine can lack

**Proposed.** An engine that draws images says so with a contract of its own, and what it can lack for one is named in an enum of its own, as for runs.[^typography]

```php
namespace Surface\Contracts\Engines;

/** What a draw list can ask of an ImageEngine for its images. An engine that is not an ImageEngine is never asked. */
enum ImageCapability: string implements EngineCapability
{
    /** Images: the engine draws them. */
    case IMAGES = 'images';

    /** An image under any transform: one that mirrors or shears, as well as one that moves, turns and scales. */
    case TRANSFORMS = 'image-transforms';

    /** An image of any size. */
    case SIZE = 'image-size';

    /** Both ways of sampling an image under a transform. An author asks; a frame never reports it as missed. */
    case SAMPLING = 'image-sampling';
}

/** An engine that draws images: what an Engine implements as well. Its reader is an ImageReader. */
interface ImageEngine
{
    public function supportsImages(ImageCapability $capability): bool;
}
```

| Capability | Blend2D | PlutoVG | ThorVG | LVGL | Shaders |
|---|---|---|---|---|---|
| `TRANSFORMS` | call | call | call | none: no mirror, no shear | its own shader |
| `SIZE` | none past 65,535 pixels a side | call | call | none past 16,383 pixels wide | what its card makes |
| `SAMPLING` | call | none: one way | call | call | call |

| The list uses | An engine without it |
|---|---|
| an image | leaves out that image |
| an image under a transform the library cannot express | leaves out that image |
| an image larger than the engine's library or card takes | leaves out that image |
| a sampling the author asked for | draws the image the library's one way, leaves nothing out and reports nothing |

* **Why not more cases of `Capability`.** Each engine package answers `supports()` with a `match` that names every case and has no default.[^packages] A case added there is an `UnhandledMatchError` in each until its package names it.
* **Three of the four rows leave the image out,** by the engines design's rule: what an engine cannot draw is left out, and nothing is drawn in its place.[^engines]
* **The fourth is a hint, and a hint is never missed.** This is Qt's rule. Its render hints "may or may not be respected by any given engine": the engine draws the image its way, and nothing is reported. What an engine has, an author asks ahead of time: `QPaintEngine::hasFeature()` "Returns true if the paint engine supports the specified feature".[^qt] So an image whose asked sampling the library lacks is drawn the library's way. Nothing is added to `FrameResponse::$missed` and no `CapabilityMissing` mail goes out.
* **The engines design's line is kept whole.** "It is left out and not drawn plainer" governs what a frame missed.[^engines] Nothing is left out here, so nothing is missed.
* **With no sampling asked, each library draws its own way:** Blend2D's hint as the context has it, ThorVG's filter as a new picture has it, and LVGL's `antialias` as `lv_draw_image_dsc_init()` leaves it.[^blend2d][^thorvg][^lvgl]
* **An image whose pixels come back null** is reported as `IMAGES`: this engine could not be given this image. With topside's own images it does not happen, since they answer every format an engine here asks for.

## An engine that draws no images

**Proposed.** For an engine that is not an `ImageEngine`, the image is left out and reported by topside, since that engine is never handed it. This is the rule for runs, with the same parts.[^typography]

1. **A draw list says whether it holds an image:** `DrawList::images()`.
2. **The pipeline asks, where it calls the engine.** After `Engine::execute()` answers, when the engine is not an `ImageEngine` and a list of the request it was handed holds an image, the response's `missed` gains `ImageCapability::IMAGES`, unless it is there already. A list a middleware added counts.
3. **One mail for each engine.** `CapabilityMissing` goes out the first time, and the kernel keeps which engines it was sent for. `FramePipeline::mail()` and `DrawingKernel::first()` take a `GlyphCapability` today; both take an `EngineCapability` from this stage, which changes no caller.[^code]
4. **Nothing throws and nothing is drawn in the image's place.**

No package changes for any of this before its own stage: an engine written before images existed loads, draws everything else, and its frames say what they left out.

The design goes on in [the component and the build](/design/images-build.md).

[^code]: `src/Surface/Contracts/Engines/GlyphEngine.php` and `GlyphCapability.php`, the shape `ImageEngine` and `ImageCapability` take; `src/Surface/Engines/FramePipeline.php:407-438` and `DrawingKernel.php:95`; `src/Surface/Engines/PixelMemory.php`; `src/Surface/Contracts/Gpu/TextureFormat.php` (`RGBA8`, `BGRA8`); `CopyPass.php`, whose `pixels()` copies "row by row at the memory's stride" and throws when "the memory's byte order is not the texture's"; `RenderPass.php:34`, `textures(ShaderStage $stage, int $slot, Texture $texture, Sampler $sampler)`; `Device.php`, which has `texture()` and `sampler()` and no call that answers a largest size.
[^engines]: [What an engine cannot draw](/design/engines.md#what-an-engine-cannot-draw): "It is left out and not drawn plainer. A shape without its clip, or a see-through group drawn solid, is a wrong picture, and it can cover a right one."
[^gpu]: [The GPU component](/design/gpu.md): "Shaders are drawing logic, and whoever ships them ships the engine"; "What an engine made on one device is not on another. It keeps its shaders, pipelines and textures by device, held weakly".
[^typography]: [How an engine draws a run](/design/typography-build.md#how-an-engine-draws-a-run), with "An engine that draws no runs".
[^packages]: `jovian/venusian-blend2d/src/Engine/Blend2DPicture.php:58` and `:79`, a mask wrapped with `bl_image_init_as_from_data()` and kept "for as long as the picture lives"; `Blend2DWalker.php:188-194`, an upright mask blitted with `bl_context_blit_image_i()` at a whole pixel and any other with `bl_context_blit_scaled_image_d()`; `Blend2DEngine.php`, `supports()` and `supportsGlyphs()`, each a `match` with no default. `jovian/venusian-pluto/src/Engine/PlutoVGPicture.php:50`, `plutovg_surface_create_for_address()` with the mask's stride and owner; `PlutoVGWalker.php:137-169`, which rounds an upright mask's offset with `floor($ctm->e + 0.5)` and resets the matrix. `jovian/venusian-thor/src/Engine/ThorVGCompiler.php:213`, a mask whose stride is not `width * 4` left out, and `:231`, `tvg_picture_load_raw(..., TVG_COLORSPACE_ARGB8888, true)`; `ThorVGFrame.php:67`, `TVG_COLORSPACE_ABGR8888` for a frame of red-first premultiplied memory and `TVG_COLORSPACE_ARGB8888` otherwise; `ThorVGPicture.php`, a template scene "which each place the picture is drawn duplicates". `jovian/venusian-lvgl/src/Engine/LVGLFrame.php:573`, the frame's premultiplied buffer drawn with `lv_draw_image()`, and `:776-826`, a mask drawn with a pivot of 0, 0, `rotation`, `scale_x`, `scale_y` and `antialias`; `LVGLMask.php`, `decompose()`, which answers null for "skew, reflection or degenerate scaling that lv_draw_image_dsc_t cannot represent".
[^blend2d]: `blend2d/raster/rastercontext.cpp:4073-4110`, `blit_scaled_image_d_impl()`: `:4094-4095` builds the rect's transform and multiplies it by the context's; `:4098`, `fetch_data->init_image_source(image_impl, src_rect)`; `:4100`, `setup_pattern_affine(..., BLPatternQuality(ctx_impl->hints().pattern_quality), ...)`. `raster/renderfetchdata_p.h:147-158`, `init_image_source()`, which passes `src_pixel_data + area.y * src_stride + area.x * src_bytes_per_pixel`, the image's stride, `area.w` and `area.h`. `rastercontext.cpp:1445-1453`, `BL_CONTEXT_RESOLVE_BLIT_OP`, `di.init(resolved.signature, ctx_impl->global_alpha_i())`; `:4386`, the hint's first value, `BL_PATTERN_QUALITY_BILINEAR`. `core/image.cpp:44-45`, a width or height checked against `BL_RUNTIME_MAX_IMAGE_SIZE`, which is 65535 at `core/runtime.h:23`.
[^plutovg]: `source/plutovg-paint.c:458-465`, `plutovg_paint_create_texture()`, which keeps the opacity and the matrix; `source/plutovg-blend.c:1090-1122`, `plutovg_blend_texture()`: `const_alpha` is the canvas's opacity times the texture's, the matrix is `plutovg_matrix_multiply(&data.matrix, &data.matrix, &state->matrix)` and then inverted, and a plain texture goes to `blend_untransformed_argb()` or `blend_transformed_argb()`; `:730-766`, the first, with `int xoff = (int)(texture->matrix.e)`; `:769-818`, the second, which starts at the span's center, `spans->x + 0.5f`, reads `((const uint32_t*)(texture->data + py * texture->stride))[px]` with `px = x >> 16`, and writes `0x00000000` when `px` or `py` is outside the width or the height; `source/plutovg-matrix.c:66-75`, the order `plutovg_matrix_multiply()` takes its two.
[^thorvg]: `src/renderer/cpu_engine/tvgSwRenderer.cpp:198-202`, `SwImageTask::run()`: "Convert colorspace if it's not aligned", `rasterConvertCS(source, renderer->surface->cs)` and `rasterPremultiplySurface(source)`; `tvgSwRaster.cpp:1421-1436` and `:1316-1326`, which change the surface's own buffer and return at once when it is already in that order, or already premultiplied. `src/loaders/raw/tvgRawLoader.cpp`, `open()`: with a borrowed buffer `surface.buf32` is the caller's address, and `surface.setup(surface.buf32, w, w, h, ...)` gives a stride of `w` pixels. `src/renderer/tvgLoaderMgr.cpp:318-338`, a borrowed raw image looked for with `_findFromCache()` and kept with `loader->cache(HASH_KEY((const char*)data))`; `:174-190`, the match, `loader->type == type && loader->hashkey == key`; `:212-221`, `retrieve()`, and `tvgPicture.h:50-52`, the picture's destructor, which calls it. `thorvg_capi.h:2121-2124`: "ThorVG efficiently caches the loaded data, using the provided data address as a key when copy is set to false"; `:163-166`, `TVG_COLORSPACE_ABGR8888` and `TVG_COLORSPACE_ARGB8888`, both "alpha-premultiplied". `cpu_engine/tvgSwImage.cpp`, `imagePrepare()`: `image.direct` for a transform that only moves, with `nearbyint(transform.e13)`, else `image.scaled` when it has no turn; `tvgSwRenderer.cpp:428-432`, `rasterDirectImage()`, `rasterScaledImage()` or `rasterTexmapPolygon()`; `tvgSwRaster.cpp:163-203`, the samplers the filter picks between; `tvgPicture.h:43`, `FilterMethod filter = FilterMethod::Bilinear`.
[^lvgl]: `src/draw/lv_draw_image.c:112-115` ("NOT draw if scale is negative or zero") and `:54`, `dsc->antialias = LV_COLOR_DEPTH > 8 ? 1 : 0`; `src/draw/sw/lv_draw_sw_img.c:217-232`, which reads `decoded->header.stride` and sets `blend_dsc.opa = draw_dsc->opa`; `src/draw/sw/lv_draw_sw_transform.c:144` and `:228-231`, the pivot, `:194`, `bool aa = (bool) draw_dsc->antialias`, and `:282-286`, `LV_COLOR_FORMAT_ARGB8888_PREMULTIPLIED` handed to `transform_argb8888_premultiplied()`; `include/lvgl/config/lv_conf_internal.h:582-592`, `LV_DRAW_SW_SUPPORT_ARGB8888_PREMULTIPLIED` defined as `LV_USE_DRAW_SW`; `include/lvgl/draw/lv_image_dsc.h:101` (`uint32_t stride: 16`); `src/draw/lv_draw_buf.c:249` (`data_size >= stride * h`) and `:258` (`header->stride = stride`). An area and a pivot are `int32_t`, a scale is in 256ths (`LV_SCALE_NONE` is 256) and a rotation in tenths of a degree.
[^qt]: https://doc.qt.io/qt-6/qpainter.html, `enum QPainter::RenderHint`: "Renderhints are used to specify flags to QPainter that may or may not be respected by any given engine". https://doc.qt.io/qt-6/qpaintengine.html, `hasFeature()`.
