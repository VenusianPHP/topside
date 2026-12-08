---
type: Design
title: The Images component, the image and its recording
description: The design for drawing an image, part 1 of four, a draft, second page - the Image operand, pixels at an address in a format an engine names, its parts, and Painter::image() with ImageReader, in both recorders.
tags: [topside, rendering, images, graphics, engines, design]
status: draft
generated: { by: claude-fable/5.2, at: 2026-12-07T23:55:00Z }
sources:
  - id: code
    resource: src/Surface/Contracts/Graphics/Painter.php
    title: Painter, Picture, PictureReader, GlyphReader, GlyphRun, DrawList, both recorders' painters and pictures, PixelMemory and FormatSpec at 9101e36; read 2026-12-07
  - id: graphics
    resource: /design/graphics.md
    title: Graphics design - image() agreed with a type that has no design, and the php driver trusts its caller
  - id: engines
    resource: /design/engines.md
    title: Engines design - the capability table, where Blend2D and PlutoVG have no GROUP_OPACITY
  - id: skia
    resource: https://raw.githubusercontent.com/google/skia/main/include/core/SkImage.h
    title: Skia - the SkImage class comment, and SkImages::RasterFromPixmap() and RasterFromPixmapCopy(); read 2026-12-07
  - id: qt
    resource: https://doc.qt.io/qt-6/qimage.html
    title: Qt 6 - QImage over an existing buffer, convertToFormat() and copy(); QPainter::drawImage() at https://doc.qt.io/qt-6/qpainter.html; read 2026-12-07
---
This is the second page of [part 1 of the Images design](/design/images.md). Its status is on the first page.

# The rules it is held to

Angel's five, of 2026-12-07, as [the color glyphs page](/design/typography-color.md#the-rules-every-part-is-held-to) writes them down. Every line of this page is held to them.

1. **Only a `php` driver uses FFI.** Not a manager, not a value class, not a test, not a package.
2. **A `php` driver uses nothing of the `c` driver.** Not its extension, not its C built another way.
3. **A jovian package and a library's extension use no FFI, no `c` driver and no `php` driver.** A package calls the one extension it is named for, and answers topside's contracts.
4. **A question for Angel is never a way to a shortcut.** Where two ways were open, what mature libraries do settles it, and the page says which library and where. A number or a rule is a standard's or a library's own before it is this design's.
5. **No memory is brought into PHP.** No pixel becomes a PHP string or array. PHP hands on addresses, and reads scalars: a width, a height, a yes or no.

# The image

**Proposed.** `Surface\Contracts\NutsAndBolts\Image` is the operand `Painter::image()` takes, as a `GlyphRun` is the operand `glyphs()` takes. It is a contract of its own, in the folder the other operand contracts are in.[^code]

```php
namespace Surface\Contracts\NutsAndBolts;

/** A picture that is pixels: the operand Painter::image() takes. Its size and its pixels do not change. */
interface Image
{
    /** @return array{int, int} Its width and height in pixels, each 1 or more. */
    public function size(): array;

    /**
     * The image's pixels, top row first, rows packed, in one of $formats; null when it gives none of them. The memory
     * is not written and does not move while its owner is held.
     *
     * @throws ImageException When the memory for them cannot be had.
     */
    public function pixels(FormatSpec ...$formats): ?PixelMemory;

    /**
     * As pixels(), for the part alone, in memory of its own: its first pixel is the part's, its rows are packed, and
     * no pixel outside the part lies in it.
     *
     * @throws ImageException As pixels(), and when the part is not inside the image.
     */
    public function part(int $x, int $y, int $width, int $height, FormatSpec ...$formats): ?PixelMemory;
}
```

* **An image is pixels.** In this part an image is made from pixels that already lie in memory: `Images::of()`, in [the component](/design/images-build.md#the-component). Where a file's pixels come from is parts 2 to 4, and they add nothing to this contract.
* **It is one type that does not change.** Skia: "SkImage cannot be modified after it is created."[^skia] An engine keeps what it made of an image, and nothing tells it to make it again.
* **`size()` is known before anything draws,** because `Picture::bounds()` and `DrawList::changed()` need the image's box when it is recorded.
* **`pixels()` states its memory as `PixelMemory` and its format as `FormatSpec`,** as `PixelMuxer` and `CopyPass` do.[^code] It is asked with the formats an engine's library takes as they lie, as a run's `mask()` is asked with a depth.
* **The same call answers the same memory.** For as long as an image lives, `pixels()` asked again with the same formats, and `part()` with the same part and formats, answers memory with the same owner. So an engine that compiles a picture again is handed what it was handed before, and nothing is converted twice.
* **Rows are packed:** the stride is the width times four. Every library of the four takes that, and ThorVG takes nothing else.
* **`part()` is a copy made natively.** It is for an engine whose library cannot take a part where it lies: see [How an engine draws an image](/design/images-engines.md#how-an-engine-draws-an-image). Qt has the same call: `QImage::copy()` "Returns a sub-area of the image as a new image."[^qt]
* **One drawing unit is one pixel of the image.** An image drawn with no scale in its transform covers `width` by `height` units. A picture made for a dense screen is drawn with a scale in its transform; that is the author's, as a font's size is.

# Recording an image

**Proposed.** `Painter` gains one call, and a reader takes an image through a contract of its own, `ImageReader`, in `Surface\Contracts\Graphics`:

```php
public function image(Image $image, float $opacity = 1.0, ?ImageSampling $sampling = null, ?array $part = null): static;   // Painter

public function image(Image $image, float $opacity, ?ImageSampling $sampling, ?array $part): void;                        // ImageReader
```

`Surface\Contracts\NutsAndBolts\ImageSampling` is an enum of `SMOOTH`, `'smooth'`, and `NEAREST`, `'nearest'`.

* **No position.** `fill()`, `stroke()`, `clip()` and `glyphs()` take none. An image's top-left pixel is at the origin, and `transform()` places, scales and turns it.[^code]
* **Upright and unscaled, it is laid from a whole device pixel,** as a glyph mask is, so an image drawn at its own size is its own pixels. See [What every engine keeps to](/design/images-engines.md#what-every-engine-keeps-to).
* **`$opacity`** is from 0 to 1 and is the whole image's. `GROUP_OPACITY` cannot stand in for it: Blend2D and PlutoVG lack it.[^engines] Each of the four libraries has a call of its own for an image's opacity, each traced on the engines page.
* **`$part`** is `[x, y, width, height]` in the image's own pixels, whole numbers, inside the image: the part that is drawn, with its top-left at the origin. Null is the whole image. This is Qt's `source` rect: "Draws the rectangular portion source of the given image".[^qt] **No pixel outside the part is read:** a part drawn larger takes no color from its neighbors in the image, whatever the sampling.
* **`$sampling` is null by default: the library's own way.** `SMOOTH` asks for a smooth transform of the image, such as bilinear; `NEAREST` asks for the nearest pixel, which keeps the hard squares of pixel art. It is a hint, as it is in Qt: a library that has one way draws its way. See [What an engine can lack](/design/images-engines.md#what-an-engine-can-lack).
* **`PictureReader` and `GlyphReader` do not change.** `ImageReader` holds `image()` and nothing else, and extends neither: a reader that draws images implements it as well.
* **A picture passes an image over for a reader that is not an `ImageReader`.** `Picture::replay()` makes every other call in order and no call for the image, and throws nothing. The image is reported as left out, by the pipeline: see [An engine that draws no images](/design/images-engines.md#an-engine-that-draws-no-images).
* **A recorder keeps the image it is handed,** as it keeps a run. Nothing is copied, converted or measured: the image's box is `[0, 0, width, height]`, or the part's size, from numbers it already has.
* **`Picture::holdsImages(): bool`** says whether an image was recorded, from the painter, as `holdsGlyphs()` does. **`DrawList::images(): bool`** says it of a tree, worked out once for each revision and kept, as `runs()` is.
* **`Picture::bounds()` and `DrawList::changed()`** put the image's box through the transforms, as they do a run's ink box.
* **The `php` recorder** keeps the call as a list, with a new kind beside `GLYPHS`, and `PHPPicture::extent()` takes its box. It trusts its caller, as it does everywhere.[^graphics]
* **The `c` recorder records its own image,** as it records its own run: `CImage` extends the store's `DrawImage`, implements `Image`, holds the image it was handed and answers each call from it. The store hands that object to a reader, so an `ImageReader` is given an `Image` by either recorder.
* **What the `c` recorder refuses,** as the store's other refusals: an opacity that is not finite or is outside 0 to 1, and a part that is not four whole numbers inside the image, each a `GraphicsException` that names the value. A refused call records nothing.
* **Both recorders give the same program for the same calls,** and `SameProgramTest` gains the `image` instruction.

The design goes on in [engines](/design/images-engines.md).

[^code]: `src/Surface/Contracts/Graphics/Painter.php` (`fill()`, `stroke()`, `save()`, `restore()`, `transform()`, `clip()`, `glyphs()`, and no `image()`); `Picture.php` (`replay()`, `holdsGlyphs()`, `bounds()`); `GlyphReader.php`, "A reader that draws glyph runs, beside PictureReader"; `src/Surface/Contracts/NutsAndBolts/GlyphRun.php`, whose `mask()` is asked "in the depth an engine's library takes"; `src/Surface/Graphics/DrawList.php` (`runs()`); `Drivers/PHP/PHPPainter.php` and `PHPPicture.php`; `Drivers/C/CPainter.php`, `CPicture.php` and `CGlyphRun.php`; `src/Surface/Engines/PixelMemory.php`; `src/Surface/NutsAndBolts/FormatSpec.php` (`bgra8Premultiplied()`, `rgba8Premultiplied()`, `bgra8Straight()`, `rgba8Straight()`); `src/Surface/Contracts/Targets/PixelMuxer.php` and `src/Surface/Contracts/Gpu/CopyPass.php`, which both take a `PixelMemory`.
[^graphics]: `.okf/design/graphics.md:584`: "Two more calls were agreed, `image()` and `glyphs()`. Each takes a type that has no design yet." and `:714`. [The php driver trusts its caller](/design/graphics.md#the-php-driver-trusts-its-caller).
[^engines]: [What an engine cannot draw](/design/engines.md#what-an-engine-cannot-draw), the capability table, where Blend2D and PlutoVG have no `GROUP_OPACITY`.
[^skia]: https://raw.githubusercontent.com/google/skia/main/include/core/SkImage.h, the comment of `class SK_API SkImage`.
[^qt]: https://doc.qt.io/qt-6/qimage.html, `QImage::copy(const QRect &rectangle)`. https://doc.qt.io/qt-6/qpainter.html, `drawImage(const QRectF &target, const QImage &image, const QRectF &source, ...)`, and `enum QPainter::RenderHint`.
