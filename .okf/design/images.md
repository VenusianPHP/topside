---
type: Design
title: The Images component
description: The design for drawing an image through Graphics and Engines, cut into four parts that do not depend on each other's unsettled questions. This is part 1, drawing pixels, a draft, first page - the four parts and what each unblocks, its status, the rules it is held to, what it is, what mature libraries do, and the path of an image.
tags: [topside, rendering, images, graphics, engines, design]
status: draft
generated: { by: claude-fable/5.2, at: 2026-12-07T23:55:00Z }
sources:
  - id: code
    resource: src/Surface/Contracts/Graphics/Painter.php
    title: Painter, Picture, PictureReader, GlyphReader, SceneReader, GlyphRun and both recorders at 9101e36; read 2026-12-07
  - id: graphics
    resource: /design/graphics.md
    title: Graphics design - image() agreed with a type that has no design, and "Images - an Image type and Painter::image()" under what comes later
  - id: color
    resource: /design/typography-color.md
    title: Typography, color glyphs - Angel's five rules of 2026-12-07 as written down, and what stage 11 needs drawn
  - id: study
    resource: ../../external/rendering-study/src/pages/Overview.jsx
    title: Rendering study - the goal, "drawing, text, images, video and audio once"; it has no page for images; read 2026-12-07
  - id: review
    resource: a review by the session "Design reader", 2026-12-07, at Angel's asking
    title: Three errors in the first draft's LVGL column and ten holes in its design, then a second round; each finding read against the source before it was taken
  - id: implementers
    resource: ../../jovian/venusian-blend2d/src/Engine/Blend2DCompiler.php
    title: Who implements which contract - the four engine packages' compilers and engines, the test application's reader, the packages' suites, and topside's own recorders; read 2026-12-07
  - id: skia
    resource: https://raw.githubusercontent.com/google/skia/main/include/core/SkImage.h
    title: Skia - the SkImage class comment; read 2026-12-07
  - id: qt
    resource: https://doc.qt.io/qt-6/qpainter.html
    title: Qt 6 - QPainter::RenderHint and drawImage(); read 2026-12-07
---
The design the [Graphics design](/design/graphics.md#later-each-with-its-own-design) left for later: "Images: an `Image` type and `Painter::image()`".[^graphics]

# The four parts

**Agreed.** On 2026-12-07 Angel asked whether the design had to be narrowed into independent parts, as Typography was, and took the cut below: "Fine." The first drafts joined two things that do not depend on each other, drawing pixels and getting pixels, and nearly every fault a review found was in the second or where the two met.

| Part | What it is | Depends on | Unblocks | Pages |
|---|---|---|---|---|
| 1. Drawing pixels | an `Image` over pixels that are held; `Painter::image()`; `ImageReader` and `ImageEngine`; the five engines; the converter that writes a format an engine names | nothing new | the engine half of color glyphs | this page and the three after it: a draft to approve |
| 2. PNG | one decoder in C and one in PHP, from bytes at an address | part 1, for its tests | the picture half of color glyphs | not designed |
| 3. Files | opening a file, holding its bytes, how long decoded pixels live, decoding ahead of a frame | parts 1 and 2 | images in an application | not designed |
| 4. JPEG | the second kind of file | part 3 | photos | not designed |

* **Part 1 is whole by itself.** It opens no file and decodes nothing. Every image in it is made from pixels at an address, and every question it had is answered on its pages.
* **Parts 2 to 4 are each designed in their turn,** and no line of part 1 waits for them. They add to `Surface\Images`; they change no contract of part 1.
* **Part 3 is designed after a study of mature image stacks,** which the rendering study does not have: how Skia, Qt, GTK and Flutter hold a file's bytes, when they decode, what they keep and for how long. The first drafts took that rule from an argument between two sessions, and it did not hold for a picture that is recorded again each frame.
* **An earlier draft of parts 2 to 4 is kept** as [files, an earlier draft](/design/images-files.md). It is not traced and it is not for approval.

# Status of part 1: a draft to approve

Written for Angel to read on 2026-12-07. Nothing in it is built. Every class name is a working name and his to change.

**How it was checked.** Each line about topside's code was read in the source that day. Each line about what a library does was read in the library's own source, as its extension vendors it, through the draw path to the line that reads the pixels; the footnote gives the file and the lines. A stub or a call's name is cited only for whether a call is bound. A line about Skia or Qt is from its documentation, quoted.

**What the first drafts had wrong,** each found by a review or by the trace, and what part 1 has in its place:[^review]

| The earlier text | What the source shows | Part 1 |
|---|---|---|
| An engine could draw an image from its file, with its library's own loader | The loaders do not agree on what a file's pixels are, and LVGL gives no sign that a load failed | Every engine draws pixels at an address |
| LVGL's `image_area` selects a part of an image | It is the whole area the image is drawn into | A part on LVGL is `part()`, memory of its own |
| A decoder writes the format an engine names, so nothing else converts | An image over held pixels has no decoder | The converter role |
| A part on PlutoVG is the whole image with a matrix, under a rect of the part's size | A pixel at the rect's edge is painted from the texture pixel under its center, which is the part's neighbor | A surface over the part where it lies |
| ThorVG takes premultiplied pixels of either byte order, with `copy` false | It turns borrowed pixels to its canvas's byte order in place, and keeps a borrowed picture by its address alone | It is asked for its frame's format alone, and what holds a paint holds the memory's owner |
| An engine keeps its copy of an image as long as the image lives; then, with the picture that draws it | The second frees and makes again, each frame, for a picture recorded again each frame | An image answers the same memory each time it is asked, and keeps what was converted |
| Sampling defaults to smooth | PlutoVG has one way, so every image reported a miss | The default is the library's own way, and a sampling is a hint |

**How to read it**

* **Agreed:** said by Angel in conversation on 2026-12-07, with his words.
* **Proposed:** a detail the conversation did not settle, with its reason. Each is listed again in [Proposals to approve](/design/images-build.md#proposals-to-approve).

# The rules it is held to

Angel's five, of 2026-12-07, as [the color glyphs page](/design/typography-color.md#the-rules-every-part-is-held-to) writes them down.[^color] [Against the five rules](/design/images-build.md#against-the-five-rules) goes through part 1 by each.

1. **Only a `php` driver uses FFI.** Not a manager, not a value class, not a test, not a package.
2. **A `php` driver uses nothing of the `c` driver.** Not its extension, not its C built another way.
3. **A jovian package and a library's extension use no FFI, no `c` driver and no `php` driver.** A package calls the one extension it is named for, and answers topside's contracts.
4. **A question for Angel is never a way to a shortcut.** Where two ways were open, what mature libraries do settles it, and the page says which library and where. A number or a rule is a standard's or a library's own before it is this design's.
5. **No memory is brought into PHP.** No pixel becomes a PHP string or array. PHP hands on addresses, and reads scalars: a width, a height, a yes or no.

One more, which the code gives: **no call is added to a contract a package implements.** The four engine packages implement `PictureReader`, `GlyphReader`, `SceneReader` and `GlyphEngine`, the test application implements `PictureReader` and `SceneReader`, and the packages' suites implement `GlyphRun`.[^implementers] `Painter`, `Picture`, `Group` and `Recorder` are implemented by topside's two recorders alone, and gain calls directly, as `Painter` gained `glyphs()` and `Picture` gained `holdsGlyphs()`.

And three of that day for this component:

* **Agreed.** Angel: "You cannot use ext-imgdec, velvet/lustrous is not apart of this version until the end. it has to work with the Graphics component and drawable with the Engines component whether the engine driver is a cpu library or a driver of shaders."
* **Agreed.** Angel: "the c imagedecoding logic CAN live in ext-drawlist". Part 1 decodes nothing; its one native step, the conversion between 32-bit formats, is beside that extension's muxer.
* **Agreed.** Angel: "I know Blend2D, ThorVG, PlutoVG and LVGL can display images", and, when two points were handed to him as questions: "How do mature libraries draw images? It's really simple. You know the answer. I need that to be an influence in the designs of the framework." Each of the four displays an image, with its own calls, from pixels handed to it. That is how mature libraries draw one: every renderer of Skia's and of Qt's draws an image's pixels and opens no file.[^skia][^qt]

# What it is

A picture that is pixels: an icon, a photo, a logo, a frame another engine drew. An author draws it in a recorded picture, where a transform places it as it places a path.

* **Today nothing draws one.** `Painter` has no `image()`, no reader takes an image, and no engine draws one.[^code]
* **The study names it and has no page for it.** Its goal is a layer where "a developer writes drawing, text, images, video and audio once". Text, video and audio each have a page of what mature stacks do; images have none.[^study]
* **`TKImage` is not this.** It is a toolkit's own widget that shows a file, drawn by the toolkit, and it stays as it is.
* **A color glyph's image is drawn the same way.** The [color glyphs draft](/design/typography-color.md) hands an engine 32-bit pixels at an address through `glyphs()`. This part designs that drawing for an image, and [says what its trace shows about that draft](/design/images-build.md#what-it-shows-about-the-color-glyphs-draft). That draft is not changed by this one.

# What mature libraries do

* **An image is one type, and it does not change.** Skia: "SkImage describes a two dimensional array of pixels to draw. The pixels may be decoded in a raster bitmap, encoded in a SkPicture or compressed data stream, or located in GPU memory as a GPU texture." And: "SkImage cannot be modified after it is created."[^skia]
* **A draw takes an image, a part of it and where it goes.** Qt: "Draws the rectangular portion source of the given image into the target rectangle in the paint device."[^qt]
* **How an image is sampled under a transform is a hint.** Qt: "Renderhints are used to specify flags to QPainter that may or may not be respected by any given engine", and its hint for images "Indicates that the engine should use a smooth pixmap transformation algorithm (such as bilinear)".[^qt]
* **An image is made over pixels that are shared, or over a copy of them,** and its own layer writes it in another format. These three are quoted where they are used, in [the component](/design/images-build.md#the-component).

# The path of an image

```php
$logo = Images::of($pixels);                                // an image over pixels at an address: nothing is copied
[$width, $height] = $logo->size();

$picture = $recorder->record(function (Painter $p) use ($logo) {
    $p->save()->transform(Affine::translation(16.0, 24.0));    // the image's top-left at (16, 24)
    $p->image($logo);
    $p->restore();
});
```

1. **Make.** `Images::of()` takes a `PixelMemory` and answers an `Image` over it. `Images::copy()` answers one over a copy.
2. **Record.** `Painter::image()` records the image, as `glyphs()` records a run. It is placed by the transform.
3. **Ask.** When an engine first compiles the picture, its reader asks the image for pixels in the format its library takes as it lies. The image answers its own memory, or converts once, natively, and keeps what it made.
4. **Draw.** The reader wraps that address with its own library and draws.

A frame that redraws the same picture asks nothing, converts nothing and uploads nothing.

# The pages

* **This page:** the four parts, the status of part 1, the rules, what it is, what mature libraries do, and the path of an image.
* [The image and its recording](/design/images-recording.md): the `Image` operand, and `Painter::image()` with its reader.
* [Engines](/design/images-engines.md): how each engine draws an image, traced, and what one can lack.
* [The component and the build](/design/images-build.md): the converter, `Surface\Images`, the bindings, what is refused, the house rules, the five rules, the packages, the tests, the stages, and the proposals to approve.
* [Files, an earlier draft](/design/images-files.md): parts 2 to 4 as they were first written. Not traced, and not for approval.

The design goes on in [the image and its recording](/design/images-recording.md).

[^code]: `src/Surface/Contracts/Graphics/Painter.php` (`fill()`, `stroke()`, `save()`, `restore()`, `transform()`, `clip()`, `glyphs()`, and no `image()`); `Picture.php` (`holdsGlyphs()`); `GlyphReader.php`; `Drivers/PHP/PHPPainter.php` and `Drivers/C/CPainter.php`.
[^graphics]: `.okf/design/graphics.md:584`: "Two more calls were agreed, `image()` and `glyphs()`. Each takes a type that has no design yet." and `:714`.
[^color]: [The rules every part is held to](/design/typography-color.md#the-rules-every-part-is-held-to), and [What a run and an engine gain](/design/typography-color.md#what-a-run-and-an-engine-gain).
[^study]: `external/rendering-study/src/pages/Overview.jsx:15`; `src/content/media.js` has the entries `text`, `video` and `audio`; `src/content/proposal.js:9`, Graphics "records shapes, paints, images and text into a Picture".
[^review]: The session "Design reader", twice on 2026-12-07: the LVGL lines, read in `lv_draw_image.h` and `lv_draw_image.c` before they were taken. The lines on PlutoVG's edge, on ThorVG and on a picture recorded again each frame are from the trace of that day, whose lines are on [the engines page](/design/images-engines.md#how-an-engine-draws-an-image).
[^implementers]: `jovian/venusian-blend2d/src/Engine/Blend2DCompiler.php` (`implements PictureReader, GlyphReader`), `Blend2DEngine.php` (`implements GlyphEngine`) and `Blend2DWalker.php` (`implements SceneReader`); the same classes in `-pluto`, `-thor` and `-lvgl`; each package's `tests/Support/fonts.php`, an anonymous class that `implements GlyphRun`; `apps/gpu-test/app/Engines/GpuTest/Fills.php` (`implements SceneReader, PictureReader`). `Painter` is implemented by `PHPPainter` and `CPainter`, `Picture` by `PHPPicture` and `CPicture`, and by nothing else in the tree.
[^skia]: https://raw.githubusercontent.com/google/skia/main/include/core/SkImage.h, the comment of `class SK_API SkImage`.
[^qt]: https://doc.qt.io/qt-6/qpainter.html: `enum QPainter::RenderHint`, `QPainter::SmoothPixmapTransform`, and `drawImage(const QRectF &target, const QImage &image, const QRectF &source, ...)`.
