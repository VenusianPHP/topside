---
type: Design
title: The places a frame goes
description: The design for Targets, Windows, Panels and the toolkit canvas, a draft being written with Angel one section at a time - what is agreed so far, and the first section, pixel muxing, approved (how a frame's pixels are stated with a FormatSpec, and how topside converts them when the drawer and the place differ).
tags: [topside, rendering, targets, panels, design]
status: draft
generated: { by: claude-fable/5.2, at: 2026-12-01T18:27:50Z }
sources:
  - id: engines
    resource: /design/engines.md
    title: Engines design, revision 2 with its amendments (the drawing kernel, the layout of pixel memory, what a frame holds)
  - id: study
    resource: ../../rendering-study/
    title: Rendering pipeline study, with the page "From a frame to the glass"
  - id: reviewer
    resource: answers from the Engines reviewer, 2026-11-30, checked against topside 0a20b68
    title: What the drivers and the kernel do as built, and the check of the kernel amendment below
  - id: panels
    resource: ../../dept-of-scrapyard-robotics/
    title: The ten panel drivers and the FormatSpec each builds
  - id: fb
    resource: ../../php-io-extensions/fb/
    title: ext-fb's format and conversion code, the source the muxer is ported from
  - id: formatspec
    resource: ../../rejected/surface/src/Surface/Contracts/Framebuffers/
    title: FormatSpec and its parts as the panel drivers import them today
---

# Status: draft

The document is written one section at a time, each after it is worked out with Angel in conversation, and each approved on its own. It has one section so far, [Pixel muxing](#pixel-muxing), which is approved. Of it, the format words, the extension's five calls, the Engines amendments and the muxer's contract are built; the muxer's manager, its two drivers and its middleware are not. The second, [Targets](#targets), is a draft for Angel to read. The sections for the toolkit canvas, staged windows and embedded panels are not written, and the build stages are written when every section is.

**How to read it**

* **Agreed:** decided in conversation on 2026-11-30, with what Angel said.
* **Proposed:** a detail the conversation did not settle, with its reason. Each is listed again in [Proposals to approve](#proposals-to-approve).
* Every class name is a working name and his to change.

# What is agreed so far

These are decided in conversation and are written out in full in their own sections later. They are here because the muxing section leans on them.

* **One class holds a place's frame and its pipeline.** A class in `Surface\Targets`, the same for every place, keeps the frame, the pipeline and whether a new frame is wanted. A place lends its memory, says when it can take a frame, and shows a finished one. Angel: "I suppose so, till it proves to have been the wrong move."
* **A place is handed a tree once.** The author keeps a tree and changes it; asking for a redraw means "look again". No closure runs for each frame. Angel: "yes, hand it the tree once."
* **Input is not in this design.** Angel: "Input does not go in this slice because it is a whole thing. it's separate in the rendering-study and it would be in a real app, think godot." A place states its size and scale, which is what an input design will read.
* **The panels at launch** are the ten in `dept-of-scrapyard-robotics`, in seven packages. Angel: "All the panels that I would support at launch sit in dept-of-scrapyard-robotics".

# Pixel muxing

**Status: approved.** Angel, 2026-11-30, after the Engines reviewer checked the section against the code twice: "I approve your end and Viz's end, but Viz's team can't start yet". The approval covers proposals 1 to 10 below, the two amendments to the Engines design among them. The Engines team builds nothing from it until Angel says so.

A drawer makes pixels in the format its library draws. A place shows pixels in the format its glass takes. When the two are the same, nothing is done. When they differ, the pixels are converted from one to the other. Angel's word for that is muxing, and this section uses it.

## What is agreed

* **A format is a `FormatSpec`.** Angel: "If you see the value of the FormatSpec then yes we can keep it. If that doesn't cause performance hits, that is."
* **Muxing is optional.** Angel: "The muxing would have to be optional though and only if the drawer and the target don't speak the same pixel format." And: "if muxing needs to be added cuz a drawer speaks french and the target speaks Rotokas, then the muxer runs, probably as after-middleware."
* **Topside owns it, in its own extension.** Angel: "ext-fb is a subtree split of ext-lustrous, and ext-fb's continuted existence is up for debate so it's logic can move, be ported from or just informed for a new implementation that's owned by topside and lives in a topside-sponsored extension, just as ext-drawlist, which can be renamed at some point to desctibe its multi use."
* **Its drivers are `c`, `php` and `auto`, apart from the recorder's.** Angel: "don't make a design where one config picks both drivers. just make the options c, php and auto, just like recording does and leave it at that."
* **The `php` driver may use FFI.** Angel: "I will allow the PHP muxer to fuck with some FFI since like ther recorder, is not recommended for prod but for dev only".
* **It is to be designed in full.** Angel: "you have room to really design pixel muxing".

## Why a FormatSpec

A panel's memory is several separate facts: how pixels are packed, how many bits each takes, which bit and which byte comes first, which row comes first, and for an ink panel, which inks it has and the code of each. A list of whole formats needs one case for every combination. `FormatSpec` states each fact once, and all ten panel drivers already build one.[^panels]

| Panels | The FormatSpec each builds |
|---|---|
| ST7735, ST7789, ST7796, GC9A01 | rows, 12, 16 or 18 bits by the panel's color mode, high byte first |
| SSD1306, SH1106 | 1-bit vertical pages, low bit first |
| SSD1680 black and white | 1-bit rows, high bit first |
| SSD1680 black, white and red | two 1-bit planes, black inverted, with a palette |
| JD79661 | 2-bit rows of ink codes, a palette of four |
| Spectra 6 | 4-bit rows of ink codes, a palette of six |

The cost Angel asked about is none for each frame. Two formats are compared with `FormatSpec::equals()` once, when a place is joined to its drawer. A pair that matches has no muxer in its pipeline at all.

## Where the format words live

**Proposed.** `FormatSpec`, `ChannelPalette` and `ChannelSpec` are classes, so they live in `Surface\NutsAndBolts`. Their enums live in `Surface\Contracts\NutsAndBolts`: `PixelFormat`, `BitDepth`, `BitOrder`, `Endianness`, `PageAxis`, `ScanDirection`, `ChannelOrder`, `EInkColor`.

* They are operands under every component, as `Color` and `Path` are: a chip driver, an engine, a place and the muxer all name them, and none of those owns them.
* The ten panel drivers import them today from `Surface\Contracts\Framebuffers`, a namespace that exists only in the rejected `surface` package, and require `venusian-surface/contracts` at `^0.10.0`.[^formatspec] None of them loads beside topside as it is. Each driver changes its imports and requires `venusian-surface/nuts-and-bolts` and `venusian-surface/contracts` at the current version. Nothing else in a driver changes.
* `DisplayPanel`'s docblock in `gpio/contracts` names `Surface\Contracts\Framebuffers\FormatSpecification`. It is corrected to the new names, and the rule it states stands: how bytes are packed is Surface's vocabulary, so `gpio/contracts` does not carry it.

**Proposed.** `FormatSpec` gains one fact and loses nothing:

```php
namespace Surface\Contracts\NutsAndBolts;

/** What a pixel's color holds of its alpha, in a format that has an alpha. */
enum AlphaKind: string
{
    case STRAIGHT = 'straight';
    case PREMULTIPLIED = 'premultiplied';
}
```

```php
namespace Surface\NutsAndBolts;

readonly class FormatSpec
{
    public function __construct(
        public PixelFormat $pixel_format,
        public BitDepth $bit_depth,
        public ScanDirection $scan_direction = ScanDirection::TOP_TO_BOTTOM,
        public ?BitOrder $bit_order = null,
        public ?Endianness $endianness = null,
        public ?PageAxis $page_axis = null,
        public ?ChannelPalette $palette = null,
        public ?ChannelOrder $channel_order = null,
        public ?AlphaKind $alpha = null,
    ) {}
}
```

* `$alpha` is null for a format with no alpha, and `equals()` compares it. The engines' four layouts need it: the same bytes mean two different pictures with and without it.
* `FormatSpec` becomes readonly, and `setFormatSpec()` on a panel driver stays the driver's own.
* What comes in from the rejected package is changed in four ways on the way: `rgba8()` and `bgra8()` come in as the four named formats [below](#one-vocabulary-for-the-engines-too), each with its `AlphaKind`, so the same bytes never have two specs; `named()` takes those four names; it throws a `FormatSpecException` of `Surface\Contracts\NutsAndBolts`; and the docblocks are respelled in American English.

**Proposed.** One format has one spelling, and a format can be compared, named and used as a key.

```php
readonly class FormatSpec
{
    /** Whether both describe the same bytes. */
    public function equals(FormatSpec $other): bool;

    /** The same string for two specs that are equal, and for no two that are not. For an array key. */
    public function key(): string;

    /** The format in words, for a message: "16-bit rows, high byte first". */
    public function describe(): string;
}
```

* A `FormatSpec` is a value, not a case of an enum: two made alike are two objects. Nothing compares formats with `===` or a strict `in_array()`; everything uses `equals()` or `key()`.
* The constructor fills each part a pixel format uses with that part's default when it is left null, and refuses a part the pixel format does not use, with a `FormatSpecException` naming the part. So a 32-bit format spelled with a byte order is refused and cannot be unequal to the same bytes spelled without one.

| Pixel format | Parts it uses, with each default |
|---|---|
| rows, 32 bits | channel order (RGBA), alpha kind (straight) |
| rows, 12 to 24 bits | channel order (RGB), byte order (high byte first) |
| rows of index codes, 2 to 8 bits | bit order (high bit first), palette (none: gray levels) |
| 1-bit rows | bit order (high bit first) |
| 1-bit vertical pages | bit order (low bit first), page axis (vertical) |
| planes | bit order (high bit first), palette (required) |

Every format uses the scan direction, top to bottom by default. The defaults are the ones the rejected package's layout code resolved a null part to. A horizontal page axis on 1-bit vertical pages is refused: those bytes are 1-bit rows, and one format has one spelling. Low byte first is accepted at 16 bits only: the byte order changes no byte at 12, 18 or 24 bits, so there it is refused. Low bit first is refused the same way where no bit order changes a byte: 8-bit index rows. In a palette, an ink's `inverted` is a fact of planes and its `code` a fact of index rows, and each is refused on the other. Two inks of one palette cannot share a code, and a code has to fit the bit depth.
* A scan from right to left is not added. `ScanDirection` has the two row orders, no panel of the ten stores its rows mirrored, and a case is added by the design that has something making or taking it, as the Engines design rules for its own enums.[^engines]

## One vocabulary for the engines too

**Proposed.** An amendment to the Engines design: `PixelMemory` and `FrameRequest` state a format with a `FormatSpec`, in place of `PixelLayout`.

Nothing a driver can do is removed. The four words of `PixelLayout` become four named formats, and a driver names the same ones it names today:

```php
FormatSpec::bgra8Premultiplied();   // PixelLayout::BGRA_PREMULTIPLIED
FormatSpec::rgba8Premultiplied();   // PixelLayout::RGBA_PREMULTIPLIED
FormatSpec::bgra8Straight();        // PixelLayout::BGRA_STRAIGHT
FormatSpec::rgba8Straight();        // PixelLayout::RGBA_STRAIGHT
```

```php
namespace Surface\Engines;

readonly class PixelMemory
{
    public function __construct(
        public int $address,
        public int $width,
        public int $height,
        public int $stride,          // bytes from one row to the next
        public FormatSpec $format,
        public object $owner,
    ) {}
}

readonly class FrameRequest
{
    /** @param list<FormatSpec> $formats The formats pixel memory is wanted in, most wanted first; empty when any will do. */
    public function __construct(
        public Frame $frame,
        public array $lists,
        public array $accepts = [],
        public array $formats = [],
        public FrameHolds $holds = FrameHolds::NOTHING,
    ) {}
}
```

* The reason is that memory below 32 bits has to be stated. The Engines design left this to this one: "The layouts a panel takes are added by the design for the places a frame goes".[^engines] With two vocabularies, a frame the muxer answers with could not say what it holds.
* The kernel's eighth rule reads as before with `equals()` in place of enum identity: memory in none of the formats asked for is `DROPPED`, and the report names the format it has and those asked for with `describe()`.
* Every place a driver or the converter compares a layout with `===`, prints its `->value`, uses it as an array key or matches on it changes to `equals()`, `describe()` and `key()`. They are listed under [What it changes in what is built](#what-it-changes-in-what-is-built).
* A driver's own checks stay its own. A driver that draws 32-bit memory keeps refusing a stride under four bytes a pixel; that is a fact of its library, not of `PixelMemory`.

**Proposed.** An engine says which formats it draws, in two statements:

```php
interface Engine
{
    /** @return list<FormatSpec> The formats of lent pixel memory this engine draws into, most wanted first; empty when it draws into none. */
    public function draws(): array;

    /** @return list<FormatSpec> The formats a frame of its own comes in, on a surface that lends nothing, most wanted first; empty when it gives no pixel memory. */
    public function makes(): array;
}
```

* Whether a pair needs muxing is decided when a place is joined to its drawer, before any frame. Without this the only way to learn it is to lend memory and catch the refusal.
* They are two statements because a drawer may make a format it cannot draw into lent memory, as a library does that lays its pixels at an offset from the address it is given. In what is built the two agree: ThorVG answers BGRA premultiplied then RGBA premultiplied to both, and makes the one a surface's `formats()` asks for; Blend2D and PlutoVG answer BGRA premultiplied to both.[^reviewer]
* They are the statements `gives()` and `takes()` make for forms, one level down.
* A shared format does not promise that a driver takes lent memory. A driver still refuses memory its library cannot draw into for a reason a format does not state: a stride, an alignment. `Engine::frame()` refuses that as today, and [the join](#the-middleware) says what follows.

## The muxer

**Proposed.** The contract in `Surface\Contracts\Targets`, the manager and its drivers in `Surface\Targets`, as the recorder's are laid out in Graphics.

```php
namespace Surface\Contracts\Targets;

interface PixelMuxer
{
    /** Whether this driver reads $from and writes $to. */
    public function muxes(FormatSpec $from, FormatSpec $to): bool;

    /** Memory for an image of that size in $format. The driver allocates it, and it lives as long as the object answered. */
    public function memory(FormatSpec $format, int $width, int $height): PixelMemory;

    /**
     * Writes the pixels of $source inside each rect into $target, in $target's format. Both are the same size.
     *
     * @param list<array{int, int, int, int}> $rects x, y, width, height
     * @return list<array{int, int, int, int}> The rects written: each one given, grown to what $target's format can address.
     *
     * @throws MuxException When the pair is one this driver does not mux, or the two differ in size.
     */
    public function mux(PixelMemory $source, PixelMemory $target, array $rects, Dither $dither): array;

    /** One pixel of $memory as 0xRRGGBBAA, straight. For a check that reads a few chosen pixels. */
    public function pixel(PixelMemory $memory, int $x, int $y): int;
}

enum Dither: string
{
    case NONE = 'none';
    case ORDERED = 'ordered';
    case DIFFUSED = 'diffused';
}
```

| Piece | Where | What it is |
|---|---|---|
| `PixelMuxer`, `Dither`, `MuxException` | `Surface\Contracts\Targets` | the contract, the dither word, the exception |
| `MuxerManager` | `Surface\Targets` | registered as `muxer`; `createCDriver()`, `createPHPDriver()`, `createAutoDriver()`, as `RecorderManager` has them |
| `CPixelMuxer` | `Surface\Targets\Muxers` | the extension's calls |
| `PHPPixelMuxer` | `Surface\Targets\Muxers` | PHP, on FFI memory; for development |
| `MuxPixels` | `Surface\Targets\Middleware` | the `DrawingMiddleware` that runs a muxer in a pipeline |

`config/targets.php`:

```php
return [
    'muxer' => 'auto',       // c, php or auto
    'dither' => 'ordered',   // none, ordered or diffused
];
```

* **Added at the build, 2026-12-01.** The contract states three more refusals, each a `MuxException`: `memory()` for a format the driver does not hold or a size under one pixel; `mux()` for a rect that is empty or lies outside the image; `pixel()` for a point outside it. A driver's own refusal says "this muxer"; only the join's refusal names the driver.
* `auto` picks `c` when topside's extension is loaded, else `php` when FFI is, else throws naming both, as the recorder's does.
* The key is the muxer's alone. Nothing reads `graphics.recorder` to choose it.
* `pixel()` is the call the smoke tests asked for: one pixel of what a place was handed, read in the muxer's own driver, with no pixel string and no FFI in a test.[^reviewer]

## The middleware

**Proposed.** `MuxPixels` is a `DrawingMiddleware`: stage `CONVERSION`, takes `PixelMemory`, gives `PixelMemory`, `writes()` false.

**When it is in a pipeline.** The class that holds a place's pipeline adds it when the place is joined to its drawer, and only then:

| In this order | The pipeline |
|---|---|
| 1. The place lends memory in a format the drawer `draws()`, and `Engine::frame()` takes it | no muxer. The drawer draws straight into what the place lends |
| 2. The place takes a format the drawer `makes()` | no muxer. The drawer draws into a frame of its own, and the place is handed that memory |
| 3. The muxer `muxes()` from a format the drawer `makes()` to one the place takes | `MuxPixels` is added. The drawer draws into a frame of its own |
| 4. None of these | refused when the place is joined, naming the formats the drawer makes, the place's, and the muxer's driver |

* In rows 2 and 3 the drawer has to be told which of the formats it makes is wanted, since a drawer may make several. The surface it is handed says so with `DrawingSurface::formats()`, of the Engines contract: the formats a frame of the engine's own is wanted in, most wanted first, read only when the surface lends nothing. In row 2 that is the place's formats; in row 3 it is the format the muxer was chosen to mux from. The engine makes the first of them it can and never refuses for a format.
* Any refusal by `Engine::frame()` in row 1 is reported once and the join goes on to row 2. A refusal has one exception class whatever its reason, and nothing is decided on a message's text. A refusal of the frame in row 2 or 3 is not caught: it goes up to whoever joined the place, so a real failure still surfaces.
* `MuxPixels` is added last, so of what the pipeline holds when the place is joined it is the innermost in its stage and converts first. A converter the application had put there then finds the memory in a wanted format and passes it on. A converter the application adds afterwards lands inside the muxer and converts first; the muxer then passes on, or muxes from that converter's frame, under the same rules.

So the cases Angel named fall out of one walk: a panel drawn by a library that speaks its format has no muxer, the same panel drawn by a 32-bit library has one, and a window is the mirror of that.

**What it does**, on the way out and nowhere else:

* It passes the response on untouched when `$formats` is empty, when the request is answered in a form listed before `PixelMemory`, or when the frame's memory is already in a wanted format.
* Otherwise it takes the first wanted format its muxer muxes from the memory's own. It keeps one image for a source frame and a wanted format, made with `PixelMuxer::memory()`, for as long as the source frame lives, and answers with the same frame of its own each time. The address a place is handed does not move from one draw to the next.
* It remembers, for each source frame, the frame it answered with on its last pass, and none when it passed the response on. It muxes the rects in the response's `changed` only into that frame, and answers with the rects `mux()` wrote. Any other image, a new one or one for another format, it muxes whole. This is the duty of [a middleware that keeps](#the-regions-have-to-survive).
* With no pair it can mux it passes on untouched, and the kernel's rule answers for a frame nobody converted. It never throws for what it lacks.
* `release()` on its frame frees its image and nothing else.

A panel then sends from the muxer's memory at its address, with no copy between the muxer and the wire.

## The regions have to survive

A panel sends only what changed, down a slow wire. Measured on the Pi on 2026-11-30: a whole 320 by 480 frame at 16 bits took 172.3 ms at 16 MHz, and a whole 128 by 64 1-bit frame took 28.6 ms over I2C.

As built, a frame that comes back in place of the one sent in is marked wholly changed by the kernel. The muxer answers with a frame of its own, so a muxing pipeline would send the whole glass for every frame, whatever the drawer changed.

**Proposed.** An amendment to the Engines design, worked out with the Engines reviewer, who checked it against `FramePipeline` as built.[^reviewer] The reviewer's finding: the kernel has to judge before the middleware converts, because only the kernel knows whether another pipeline drew the same frame in between.

One more thing is read from a middleware when it joins a pipeline, beside its stage, its forms and `writes()`:

```php
interface DrawingMiddleware
{
    /**
     * Whether it answers with a frame of its own that it keeps from one draw to the next, and brings up to date.
     * One that answers true writes the rects it is handed only into the frame it answered with on its last pass for
     * that source frame. Any other frame of its own it brings up to date whole.
     */
    public function keeps(): bool;
}
```

**The record.** For each pipeline, for each middleware that says it keeps, and for each request frame, weakly: the stamp of the last draw that middleware ran in, and the frame it answered with, weakly. It is written on every draw the middleware runs in, with no frame when it answered with the frame it was handed. The record holds for a draw only when its stamp is the stamp the request frame carries as that draw begins, read where the mark is read, before the draw's own touch.

**The rule, in place of "a replaced frame is wholly changed" for a middleware that keeps:**

| When | What the kernel does |
|---|---|
| On the way out, before the middleware's work | the response it is handed carries `changed` as the whole frame, unless the driver was told `LAST_DRAW` in this draw and the record holds |
| After the middleware answers with a frame other than the one it was handed | its `changed` stands only when that held and the frame it answered with is the frame in the record. Otherwise the whole frame, as today |

* The one comparison of stamps covers what a middleware cannot see: another pipeline that drew the same frame in between, a draw made while the middleware was out of the pipeline, and a draw it passed through.
* A keeping middleware that hands back the frame it was handed is judged as any middleware: its `changed` stands as it answered, and the record is written with no frame. So a draw `MuxPixels` passes on untouched keeps the driver's regions, and a mux, then a pass-on, then a mux again answers the whole frame at the third draw.
* One case the kernel cannot see, and the middleware can: requests that want format X, then Y, then X. At the third the record holds and the middleware is handed small rects, and its image for X missed the second draw. Before the middleware works, the kernel cannot know which of its frames it will answer with. The duty in the `keeps()` docblock closes it: the image for X is not the frame it answered with last, so it is muxed whole, and the second row above answers the whole frame for it.
* The kernel's two rows and the middleware's duty together leave no case where an image is behind its source.
* A middleware that does not keep is judged as today.
* Every `DrawingMiddleware` gains the method, and answers false unless it keeps.

**Two consequences, as the rules are approved:**

* A pipeline with a middleware that `writes()` never tells its driver `LAST_DRAW`, so a place behind a writing effect is always handed the whole frame.
* Of the three drivers built, only ThorVG answers regions. Blend2D and PlutoVG answer the whole frame for every draw, so their places are handed whole frames with or without a muxer.

## How it converts

fb's code, the source this is ported from, turns color into one bit by a threshold at half brightness, and into an ink by the nearest palette entry in plain RGB.[^fb] That is right for flat colors and poor for a gradient or a picture. The rules below are the muxer's own, and both drivers follow them.

**Proposed.**

1. **Alpha lands on a background.** A source with alpha is put over a background before anything else. The background is white when the target format has paper, and black otherwise. A format has paper when its palette has `EInkColor::WHITE`, and every format of planes has it: a pixel with no plane set is paper. A target with an alpha is given full alpha, in its own `AlphaKind`. It is done in stored values, not in linear light: the drawing libraries blend and premultiply in stored values, so that is the one space a premultiplied pixel can be put over a background in, and a translucent pixel then looks the same on a panel as in a window.
2. **A dither is worked in linear light.** Stored color is gamma-encoded, so half the stored value is not half the light, and a dither averages light. Both dithers read their levels through one fixed 256-entry table, with a second fixed table to go back.
3. **An ink is chosen by how colors look.** Distance is measured in a perceptual color space, not in RGB. A table from color to ink is built once for a palette, at 5 bits a channel, and kept with the format; a pixel then costs one read. For a format of planes, paper is the first ink considered, before the palette's in their order, and an earlier one wins a tie.
4. **`Dither::ORDERED`** adds to each pixel a threshold taken from a fixed 64 by 64 blue-noise tile, by the pixel's own position on the image, before it is reduced. A pixel's result depends on nothing but itself, so a region muxed alone gives the same bytes as the same region inside a whole frame. It applies to every reduction: one bit, inks, and color under 8 bits a channel.
5. **`Dither::DIFFUSED`** carries each pixel's error to its neighbors, in linear light, alternating direction by row. A pixel depends on its neighbors, so a region cannot be muxed alone: under it, every mux is the whole frame, and `mux()` answers the whole frame. It is for a panel that takes whole frames.
6. **`Dither::NONE`** reduces each pixel to its nearest level or ink. Nothing is averaged, so nearest is measured in stored values, which follow how brightness looks: a 1-bit target is white from the middle stored value up.
7. **A rect grows to what the format can address,** and `mux()` answers the grown rect:

| Target format | A rect grows to |
|---|---|
| 1-bit vertical pages | rows in eights |
| 1-bit rows, and each 1-bit plane | columns in eights |
| 2-bit index | columns in fours |
| 4-bit index, and 12-bit color | columns in twos |
| every format with whole bytes for a pixel | nothing |

8. **All of it is integer arithmetic on shared tables.** The gamma table and the blue-noise tile are fixed data, the same bytes in both drivers, and the ink table is built with integers only. Each driver is tested against the same expected bytes.

**Proposed.** One dither for the application, from `targets.dither`. A place that states its own, which an application with both a region panel and a whole-frame ink panel needs, is decided in the panels section, where those panels are.

## The extension

**Agreed.** The `c` driver's code lives in topside's own extension, the one named ext-drawlist today. It is not renamed by this design.

**Proposed.** What it binds for the muxer, ported from fb's format and conversion code and nothing else of fb:[^fb]

| Call | What it does |
|---|---|
| `MuxFormat` | a format in C, made from a `FormatSpec`'s parts and its palette; holds the ink table |
| `MuxImage` | an image the extension allocates: address, stride, size |
| `mux_rects()` | two formats, two addresses and strides, a size, the rects, the dither: writes them and answers the rects written |
| `mux_pixel()` | one pixel at an address as `0xRRGGBBAA` |
| `mux_fill()` | one color into a rect of an image at an address |

**Added at handoff, 2026-11-30.** `mux_fill()` was not among the four calls approved. A test has no other way to put pixels into an image, since a pixel string and FFI are both refused there. Angel left it to the architect: "mux you decide".

**Agreed.** Angel, 2026-11-30: "its expected that the c driver is just a faster version of the PHP muxer. Since the muxer can't implement any topside contracts, the output of both is wrapped or is that memory address or whatever is needs to be to hand off to the next job seemlessly". The extension knows nothing of topside, so it answers addresses and its own objects. `CPixelMuxer` and `PHPPixelMuxer` are the classes that implement `PixelMuxer`: each wraps what its side made in a `PixelMemory`, with the address, the stride, the format and the object that keeps the memory alive, and that is what the next step is handed. The two give the same bytes.

* Pixels never cross as a PHP string or array, in or out.
* fb's general route sends each pixel through one path. The pairs the ten panels need from the two premultiplied 32-bit formats get loops of their own: 16-bit and 18-bit color, 1-bit pages and 1-bit rows.

**What was measured**, on one Mac, PHP 8.4.27 ZTS with pcov off, with fb's code as it is, from 32-bit BGRA:

| | A whole frame | A region one twenty-fifth of it |
|---|---|---|
| 320 by 480 to 16-bit color, high byte first | 1.423 ms | 0.057 ms |
| 320 by 480 to 18-bit color, high byte first | 1.624 ms | 0.066 ms |
| 128 by 64 to 1-bit pages, low bit first | 0.070 ms | 0.003 ms |
| 320 by 480 to the same format | 0.010 ms | 0.001 ms |

The arithmetic alone of 32-bit to 16-bit color for 153,600 pixels in PHP, with no memory read or written, took 6.58 ms on the same machine. The `php` driver is slower than that, which is why it is for development. Nothing was measured on the Pi then.

**What the built muxer measures**, in topside's extension at `6e2b384`, PHP 8.4.27 ZTS with pcov off, the median of 200, from 32-bit premultiplied BGRA, in milliseconds for a whole frame and for a region one twenty-fifth of it:

| | On the Mac | On the Pi |
|---|---|---|
| 320 by 480 to 16-bit color, no dither or ordered | 0.18 and 0.008 | 0.55 and 0.022 |
| 320 by 480 to 18-bit color, no dither or ordered | 0.20 and 0.008 | 0.55 and 0.022 |
| 128 by 64 to 1-bit pages, ordered | 0.013 and 0.001 | 0.044 and 0.002 |
| 320 by 480 to 16-bit color, diffused | 5.7, a region the same | 13.8, a region the same |

The ordered dither costs nothing over none, and on the Pi a whole 320 by 480 frame is muxed in about half a millisecond, against the 172.3 ms the wire took to send it.

## The house rules it touches

* **FFI.** Allowed in `PHPPixelMuxer` and nowhere else in Targets, Windows or Panels, tests included. Agreed above.
* **Pixels in PHP.** The rule against a PHP loop over pixels names `PHPPixelMuxer` as it names the recorder's `php` driver. No other class loops over pixels.
* **Naming the extension.** Topside names its extension only under `Surface\Graphics` today. `CPixelMuxer` is the second place.

## How it is checked

* Each driver against expected bytes for each pair the ten panels need, with each dither: a flat color, a gradient, a rect at an odd position that has to grow.
* A region muxed alone against the same region of a whole-frame mux, under `ORDERED`: the same bytes.
* The kernel's amended rule, a test for each row of its table and for each of the three cases the stamps cover.
* `MuxPixels`' duty: requests that want one format, then another, then the first again; the third answers the whole frame, and every pixel of it is current.
* `FormatSpec`: a part a pixel format does not use is refused; two specs of the same bytes are equal and share a key.
* On the two panels on the Pi, an ST7796 on SPI and an SSD1306 on I2C: a frame drawn by a built driver, muxed, and sent; the smoke tests of engines against places are the Engines team's.

## What it changes in what is built

* **Topside.** `FormatSpec`, `ChannelPalette`, `ChannelSpec`, their enums and `FormatSpecException`, new in NutsAndBolts. `PixelLayout` gives way to four named formats in `PixelMemory`, `FrameRequest` (its `$formats`, its constructor's check, and `EngineException::layoutsWithoutMemory()` renamed with it), `EngineException`'s messages, and the eighth rule's check in `FramePipeline`. `Engine::draws()` and `makes()`, in `RenderingEngineAdapter` too. `DrawingMiddleware::keeps()`, the record and the amended rule in `FramePipeline`. The muxer, its manager, its two drivers, its middleware and `config/targets.php`. In the tests: `FakeEngine`, `FakeMiddleware`, `DrawingKernelTest`, `FrameHoldsMarkTest` and the kernel suites beside them.
* **The three drivers.** `venusian-blend2d`, `venusian-pluto`, `venusian-thor`: the engine and frame class of each, `tests/Unit/FrameTest.php` and `tests/Support/scene.php`. Where a layout is compared, as in `Blend2DEngine`, `PlutoVGEngine`, `ThorVGEngine` and `ThorVGFrame`, which picks the library's colorspace by it: `equals()`. Where a message prints one: `describe()`. `draws()` and `makes()`.
* **The Pixman converter.** `PixmanLayoutConverter` and `PixmanConvertedFrame`, with `tests/Support/SuiteEngine.php`, `SuiteFrame.php`, `SuiteLookalike.php`, `scene.php` and `tests/Unit/ConverterTest.php`: formats in place of layouts, its frames kept by `key()`, its `format()` by `equals()`, and `keeps()`. Its conversion does not change: it composites the whole frame on every draw, so its image is always current, and it answers `keeps()` true. Its response then carries the driver's regions to the place, and its own work for a draw is the same as today.
* **The four jovians' requirements.** Each requires `venusian/topside` whole, so only the version changes.
* **Topside's extension.** The five calls above, and rule 2 of its `AGENTS.md`, its README and its bundle, which say today that it holds no pixels.
* **The ten panel drivers.** Their imports and their two requirements.
* **`gpio/contracts`.** One docblock.

# Targets

**Status: draft.** Its contracts are built, as the first step of the order below; the rest is not approved and nothing of it is built. It comes before the muxer's remaining parts. Angel, 2026-12-01: "What needs to happen now before any engine work continues is building shit for the engines to present to."

**The order of work.** Angel, 2026-12-01:

1. The Target contracts are built.
2. The toolkit canvas, the staged window and the embedded panel are built, each in its own component, in no set order.
3. The design of how a target meets the event loop is made final, with the three targets in hand.
4. The Engines team plugs the targets into the engines. The two panel packages on the Pi, the SSD1306's and the ST77xx's, are brought up to date here.
5. Muxing, the other panels, and how an e-paper panel is drawn.

So of this section, [The contracts](#the-contracts) are step 1. [The frame loop](#the-frame-loop), [The join](#the-join) and [The offscreen target](#the-offscreen-target) are a draft: they are made final at step 3 and built at step 4, and nothing of them is built before.

A target is what a frame is presented on: a toolkit canvas, a staged window, an embedded panel, and the offscreen target. The word is the study's and Angel's. Where the muxing section above says "place", it means a target; a place is the Engines design's word for what a target lends.

## What the proposal names, and what holds each

The study's proposal gives `Surface\Targets` six contracts.[^study] Four are already built in Engines, so this section adds only what is missing and says where each one lives.

| The proposal's contract | What holds it |
|---|---|
| `Target (receive)` | `Target`, new, below |
| `Lends (optional)` | built: `DrawingSurface::lends()` and `lend()`. A target is a `DrawingSurface`, and one that lends nothing answers an empty list |
| `Paced (optional)` | `Paced`, new, below |
| `PixelMemory and Layout` | built: `PixelMemory` and `FormatSpec` |
| `FrameResult` | built: `FrameResponse` and `FrameOutcome` |
| `Offscreen` | `OffscreenTarget`, new, on the built `OffscreenSurface` |

Beside them, "the frame lifecycle" and "pacing", which the proposal gives to this component, are the one class of [The frame loop](#the-frame-loop).

## The contracts

**For step 2, a target is two methods.** In `Surface\Contracts\Targets`:

```php
/** What a frame is presented on. */
interface Target
{
    /** What an engine is handed to draw on: the size in pixels, the scale, what is lent, and the formats wanted. Asked again after a resize. */
    public function surface(): DrawingSurface;

    /** Shows a drawn frame: the rects of $response->changed, from its frame. Never called for a dropped frame. */
    public function present(FrameResponse $response): void;
}
```

Using one is three lines, and all three work with what Engines has built:

```php
$frame    = Gfx::engine()->frame($target->surface());                     // the hand-off
$response = Gfx::pipeline()->draw(new FrameRequest($frame, [$list], [PixelMemory::class], $target->surface()->formats()));
$target->present($response);                                             // the target shows it
```

* **A target has a surface; it is not one.** A toolkit primitive already has `size()`, the allocation in the toolkit's own units, and a `DrawingSurface` has `size()` in pixels. One class cannot answer both. So a target hands out its surface, and a canvas stays a primitive.
* **At step 2 a target lends nothing.** Its surface is the built `OffscreenSurface`: a size, a scale and the formats wanted. The engine draws into a frame of its own and `present()` shows from that frame's `PixelMemory`. Every library surveyed can show memory at an address, so nothing is lost, and no target has to allocate. A target that lends its own memory or a view is step 3's, where it is measured.
* **What was built at step 1 and is cut back:** `Target` extended `DrawingSurface` and carried `accepts()`, `holds()` and `listen()`, with `Paced` and `TargetListener` beside it. Those say who runs the three lines and when, which is step 3. They leave the contracts now and come back there, designed with the three targets in hand.

## The frame loop

**Agreed.** One class holds a target's frame and its pipeline, the same for every target, and a target is handed a tree once.

`Surface\Targets\FrameLoop`. The name is the common one for this job; it is his to change.

```php
class FrameLoop implements TargetListener
{
    /** The lists it draws, the first under the rest. Handed once; the author changes the trees behind them. */
    public function shows(DrawList ...$lists): static;

    /** Look again. On a paced target it asks for a frame; on any other it draws now. */
    public function redraw(): void;

    /** Called before each draw with the frame's time, to change the tree. */
    public function each(Closure $tick): static;

    /** While true, every frame asks for the next. */
    public function animate(bool $on = true): static;

    public function due(float $time): void;
    public function resized(): void;
    public function gone(): void;

    /** The last response it was handed, drawn or dropped; null before the first. */
    public function last(): ?FrameResponse;

    /** How many frames it has presented. */
    public function presented(): int;
}
```

It is made by `Targets::loop(Target $target, ?string $engine = null, array $middleware = [])`, as `Gfx::pipeline()` makes a pipeline, and it calls `listen()` on the target with itself.

**What a frame is, in its four beats.**

1. **Stale.** `redraw()`, `resized()` and the first `shows()` set one flag. Setting it draws nothing. Ten `redraw()` calls before a frame are one frame.
2. **Ready.** On a `Paced` target, setting the flag calls `await()`, and the target answers with `due()`. On any other target `redraw()` is its own `due()`, with the time of the call: nothing is due, and whoever holds the target asks.[^study]
3. **Drawn.** On `due()`, when the flag is set:
   * `each()`'s closure is called with the time.
   * When no frame is held, one is made by [the join](#the-join).
   * **Nothing is drawn when nothing changed:** every list's `revision()` is the one last drawn, the frame is the one last drawn into, and that draw was `DRAWN`. The flag is cleared and the beat ends. This is one integer compared for each list.
   * Otherwise a `FrameRequest` goes through the pipeline: the frame, the lists, the target's `accepts()`, its `formats()` when it accepts `PixelMemory`, and what the frame holds. That is `LAST_DRAW` only when the target's `holds()` says so and this loop's last draw into this frame was `DRAWN`; `BACKDROP` when the target says so; else `NOTHING`.
4. **Shown.** A response that is `DRAWN` goes to `present()` and is counted. A response that is `DROPPED` is not shown and its `changed` is not applied.[^reviewer] Either is what `last()` answers. The flag is cleared. While `animate()` is on, it is set again at once.

**On `resized()`** the frame is released and the flag is set; the next frame is made new and drawn from `NOTHING`.[^reviewer] **On `gone()`** the frame is released, the pipeline is let go, and nothing is asked of the target again.

**Three behaviors, each as the mature libraries do it.**

* **A frame that cannot be made is skipped, not retried.** wgpu answers a frame that timed out or is hidden with "skip", and sokol skips a pass whose swap chain is invalid; neither draws the same frame again in place.[^study] So after a dropped response the loop draws nothing more by itself. The kernel has already reported why, and the same lists through the same pipeline would drop again. The next `redraw()` or `resized()` draws, from `NOTHING`; under `animate()` the next frame comes in its turn, as any other.
* **A frame has one time, and it is the target's.** Flutter's host hands back each frame request with the frame's start time, and a browser's animation callback and Android's frame callback are handed the same kind of value: the display tick the frame belongs to, the same for everything drawn in it.[^study] `due()` carries that, and `each()` is handed it. An application that reads its own clock inside `each()` would place motion by when PHP happened to run.
* **A target with no clock is drawn when it is asked.** Godot's offscreen viewport draws nothing by itself and has an update mode of "once", and LVGL's refresh can be called directly with its timer removed.[^study] So on a target that is not `Paced`, `redraw()` draws.

## The join

**Agreed in the muxing section:** the table of [When it is in a pipeline](#the-middleware). This is the class that walks it. Rows 1 and 2 are built with the loop. Row 3 is built with the muxer, after Panels, as Angel ruled on 2026-12-01; until then a pair that needs it is refused by row 4, naming the formats.

| In this order | The frame |
|---|---|
| 1. The target lends a form the engine `takes()`, in a format it `draws()` when the form is `PixelMemory` | `Engine::frame($target)`: the engine draws straight into what is lent |
| 2. The target accepts a form the engine `gives()`, in a format it `makes()` when the form is `PixelMemory` | `Engine::frame()` on a surface of the target's size and scale that lends nothing and states the target's `formats()`: the engine draws into a frame of its own |
| 3. The muxer | deferred |
| 4. None of these | `TargetException`, naming what the target lends and accepts and what the engine takes and gives |

A refusal by `Engine::frame()` in row 1 moves on to row 2, as the muxing section says. The join runs again for each new frame, so a target that changes what it lends is joined again.

## The offscreen target

`Surface\Targets\OffscreenTarget`, an `OffscreenSurface` that is a `Target`: it lends nothing, accepts `PixelMemory`, is not `Paced`, and `present()` keeps the response. `memory()` answers the `PixelMemory` it was last presented, for whoever reads it.

* It is the first thing an engine can present to, and it needs no window, toolkit or chip.
* It is what the checks of engines against targets read without a screen: `last()`, `presented()` and the memory presented.[^reviewer] Reading one pixel of that memory is a call of whoever made the memory; topside adds none here.

## Where it lives

| Piece | Where |
|---|---|
| `Target`, `Paced`, `TargetListener`, `TargetException` | `Surface\Contracts\Targets` |
| `FrameLoop`, `OffscreenTarget`, `Targets` | `Surface\Targets` |
| `TargetsServiceProvider` | `Surface\Targets`, in `TopsideServiceProvider`'s list |

* `Surface\Targets` requires `venusian-surface/engines` and `venusian-surface/graphics`.
* It names no toolkit, stager, chip or clock. A target's pacing, its `present()` and how it meets the event loop are its own section's: the toolkit's paint for a canvas, the stager's display sync for a window, a timer and the chip's busy line for a panel.
* The kernels `StagedApplication` and `EmbeddedPanelApplication` are the windows' and panels' sections'.

## How it is checked

With the suite's fake engine and a fake target, in `tests/Unit/Targets`:

* Ten `redraw()` calls and one `due()`: one draw, one `present()`.
* `due()` with nothing stale: no draw, no `present()`.
* A tree that did not change: no draw. One changed picture: a draw whose request says `LAST_DRAW`.
* `holds()` answering `NOTHING`: the request says `NOTHING`.
* `resized()`: the old frame released, a new one made, `NOTHING`.
* A dropped response: no `present()`, `last()` answers it, the next `redraw()` draws from `NOTHING`.
* `gone()`: the frame released; a later `redraw()` asks nothing of the target.
* `animate()`: each frame asks for the next. `each()`: called once for each draw, with the target's time.
* The join: a row 1 target, a row 2 target, a row 1 refusal that lands in row 2, and a row 4 refusal by name.
* The offscreen target: a draw at `redraw()`, and `memory()` is the response's.

Then with a built driver and `OffscreenTarget`, by the Engines team: a frame drawn, presented and read.

## What is built now, and what waits

* **Now:** `Target`, with `surface()` and `present()`.
* **At step 2:** the three targets below.
* **At step 3, made final; at step 4, built:** the frame loop, the join and the offscreen target, with `Paced`, `TargetListener` and what a target's memory holds. They are written above as a draft, and they change with what the three targets teach.

# The toolkit canvas

**Status: draft, for Angel to read.** Step 2. A canvas is a primitive that is a target: a view places it, layout sizes it, and an engine's frame is shown in it.[^study]

```php
$canvas = $column->canvas('sky');        // a TKCanvas, placed like any primitive
```

| Piece | Where | What it is |
|---|---|---|
| `TKCanvas` | `Surface\Contracts\Toolkits\UI` | `extends TKPrimitive, Target`. It no longer extends an input interface; input is its own design |
| `canvas(string $name): TKCanvas` | `TKPrimitiveGroup`, contract and abstract | made as `image()` is, through the driver's map |
| `TKCanvas` | `Surface\Toolkits\UI` | the abstract: `surface()`, built from the primitive's `size()`, the toolkit's scale and the toolkit's format |
| a canvas class | each toolkit package | the widget, `scale()`, `format()` and `present()` |

The abstract asks a toolkit package for three things: `nativeScale(): float`, `nativeFormat(): FormatSpec`, and `present()`. Everything else a primitive needs is already the primitive's.

**What each toolkit package builds.** Each call was read in the extension's stubs; the last column is built in the extension as part of this step.

| Toolkit | The widget | `present()` | Its format | Built in its extension |
|---|---|---|---|---|
| AppKit | an `NSView` with a layer | a `CGImage` over the frame's memory through `CGDataProvider::createDirect()`, set as the layer's contents; `setNeedsDisplayInRect()` for each rect | BGRA premultiplied | nothing |
| GTK | a `GtkPicture` | a `GdkMemoryTexture` over the frame's memory, built with `GdkMemoryTextureBuilder` and its update region, set as the paintable | BGRA premultiplied | a `GBytes` over an address with no copy |
| Qt | a widget that paints an image | a `QImage` over the frame's memory, painted in the widget's paint, with `update()` for each rect | BGRA premultiplied | a widget that calls PHP to paint, `QPainter::drawImage()`, and `update()` with a rect |
| Raven | a viewport with a texture | the texture updated from the frame's memory | RGBA straight | a texture update that takes an address and a rect |

* Each canvas states the format its toolkit shows, and nothing else about formats is the canvas's. Which engine draws for it is settled where a target is joined to an engine.
* Raven's library updates a whole texture. The rect update is built in the library with its binding, so a Raven canvas presents rects as the other three do.
* **How it is checked at step 2,** with no engine: a frame of the suite's own that gives `PixelMemory` filled by the toolkit's own library, presented; the widget is then read back with the toolkit's own call, or seen in a window Angel opens with a probe that reports what it shows.

# The staged window

**Status: being built.** Rewritten 2026-12-02 from what Angel ruled in conversation, and ordered built by him that day in the order below. A staged window is a whole window from a windowing library, with no toolkit in it, and it is a target.[^study]

```php
$window = Windows::open('Orrery', 1024, 768);    // a StagedWindow, from the configured stager, opened hidden
$window->setShown($sky);                         // a draw list, drawn by the configured engine
$window->show();                                 // on screen, with its first frame already drawn
```

## What is agreed

* **No stager is the default.** `config('windows.default')` is `env('WINDOW_DRIVER')`, null when unset, and using the manager while it is null throws. Angel: "None is the default. null throws when used. The 3 need to register with topside."
* **Each stager package registers itself** with topside's manager from its own provider: `glfw`, then `appkit`, then `sdl3`. Topside names none of them.
* **A stager's kinds of surface are its own package's config and its own drivers.** For GLFW: `opengl`, `vulkan` and `native`, by manager and driver inside the package. The kind is fixed when a window is created.
* **`native` throws as currently unsupported.** Nothing generic takes an `NSView` or a Linux window handle when the application has no toolkit extension.
* **The `opengl` and `vulkan` drivers use `ext-opengl` and `ext-vulkan`,** named in the package's `suggest` and never in its `require`. A driver that is picked checks `extension_loaded()` for its extension, then that the library is there, and throws for each with its own message. Angel: "a jovian has more of a justification of using 2 extensions over an extension being coupled with another."
* **`ext-glfw` stays 1:1.** It gains no call of its own for this.
* **No GPU engine work is in this slice.** The demo draws with Blend2D.

## Topside

| Piece | Where | What it is |
|---|---|---|
| `StagedWindow` | `Surface\Contracts\Windows` | `extends Target`: `title()`, `setTitle()`, `size()` in the stager's units, `resize()`, `show()`, `hide()`, `close()`, `isOpen()`; and what a canvas has for a list: `setShown()`, `shown()`, `setEngine()`, `engine()`, `redraw()` |
| `Stager` | `Surface\Contracts\Windows` | `open(string $title, int $width, int $height): StagedWindow` and `pump(): void`, which hands the library its turn to deliver events |
| `WindowException` | `Surface\Contracts\Windows` | its refusals, with `noStagerNamed()` listing the ones registered |
| `StagedWindow` | `Surface\Windows` | the abstract. `surface()` and `present()` as `TKCanvas` has them, over four hooks: `readPixelSize()`, `readScale()`, `readFormats()`, `applyMemory(PixelMemory $memory, array $rects)`. It holds a `Presenter` over itself, and draws when shown a list, on `redraw()`, and when its pixel size or scale changes. `sizeChanged()` and `closed()` are what a stager's window calls from its library's callbacks |
| `WindowManager`, `Windows` | `Surface\Windows` | registered as `windows`, as `EngineManager` is; `getDefaultDriver()` answers `config('windows.default')` or throws |
| `config/windows.php` | topside | `'default' => env('WINDOW_DRIVER')` |

* **The window's own controls are the small set a first window needs.** Display modes, full screen and limits come when something asks for them, each in every stager.
* **`readFormats()` is a list,** where the canvas has one format, because a stager may show more than one byte order.
* **`pump()` joins the event loop as a poller,** as the toolkit poller does, so an application's timers and the window's events share one loop. It is built with the first demo, which needs it.
* **What a window lends.** In this slice a window lends nothing: an engine draws a frame of its own in one of the window's formats, and the window shows that memory. Lending the context or the surface itself to an engine that draws on it is written with the GPU engines, where the form that is lent gets its name.

## The GLFW package

`jovian/venusian-glfw`, rebuilt on these contracts. Its `require` holds `ext-glfw` and the topside components it uses. Its `suggest` holds `ext-opengl` ("the 'opengl' kind of surface") and `ext-vulkan` ("the 'vulkan' kind of surface").

| Piece | What it is |
|---|---|
| `config/glfw.php` | `'surface' => env('GLFW_SURFACE', 'opengl')` |
| the provider | registers `glfw` with topside's `windows` manager |
| `GlfwStager` | `glfwInit()` once; `open()` asks the surface manager for the configured kind, lets it set its window hints, calls `glfwCreateWindow()`, and hands the window to the kind; `pump()` is `glfwPollEvents()` |
| `GlfwWindow` | the concrete window. Pixel size from `glfwGetFramebufferSize()`, scale from `glfwGetWindowContentScale()`; the framebuffer-size, content-scale and close callbacks call `sizeChanged()` and `closed()`; formats and `applyMemory()` are its kind's |
| `GlfwSurfaceManager` | the package's own manager, with a driver for each kind |
| `GlfwSurface` | the package's own contract for a kind: `hint()` before the window is made, `attach(GLFWwindow)` after, `formats()`, `show(PixelMemory, array $rects)`, `release()` |

| Kind | Checks, each with its own throw | The window | Showing a frame |
|---|---|---|---|
| `opengl` | `extension_loaded('opengl')`; then window creation, where `glfwGetError()` answering that the API or the version is unavailable means the library is missing | GLFW's own context, of the API `ext-opengl` is built for on that platform: OpenGL 3.2 core on macOS; OpenGL ES 3.0 through EGL on Linux | `glfwMakeContextCurrent()`; the changed rects go from the frame's address into a texture with `glPixelStorei(GL_UNPACK_ROW_LENGTH)` and `glTexSubImage2D()`; the texture, attached to a framebuffer, is copied to the window with `glBlitFramebuffer()`; `glfwSwapBuffers()`. No shader, and no pixel becomes a PHP value |
| `vulkan` | `extension_loaded('vulkan')`; then `glfwVulkanSupported()` | no client API; the surface from `glfwCreateWindowSurface()` | the changed rects are copied from the frame's address into a staging buffer, one copy command moves them into the swapchain's image, and it is presented. No shader |
| `native` | always: currently unsupported | | |

* **Its formats.** The `opengl` kind takes BGRA premultiplied where its context uploads it, then RGBA premultiplied. Blend2D makes the first.
* **BGRA by platform.** `ext-opengl` is desktop OpenGL on macOS and OpenGL ES on Linux. On macOS it gains the constant `GL_BGRA`, part of OpenGL since 1.2, bound where the platform's header has it. OpenGL ES has no `GL_BGRA`; there BGRA is the extension `GL_EXT_texture_format_BGRA8888`, and whether the Linux kind states BGRA is settled by a probe on the gaming PC before the kind is built.
* **The texture and the framebuffer are the kind's,** made at `attach()`, made again when the pixel size changes, and deleted at `release()`.
* **The old package's code** stays in `deprecated/` as Angel moved it. Its key maps and input classes move with the input design.

## The SDL3 stager

**Status: being built.** Ordered by Angel on 2026-12-02: "surface kind only in the fresh jovian I setup for it". It lives in `jovian/venusian-sdl3`, on Angel's scaffold, and uses `ext-sdl3` only. macOS and Linux.

| Piece | What it is |
|---|---|
| the package's config | the kind of surface, `env('SDL3_SURFACE', 'surface')` |
| the provider | registers `sdl3` with topside's `windows` manager, and the package's surface manager |
| the stager | `SDL_Init()` for video once, at the first window; `open()` makes a hidden window with the configured kind; `pump()` drains `SDL_PollEvent()` and hands each window its own events |
| the window | size from `SDL_GetWindowSize()`, pixel size from `SDL_GetWindowSizeInPixels()`, scale from `SDL_GetWindowPixelDensity()`, the ratio of the two; a close request closes it; a change of size, pixel size or display scale calls `sizeChanged()` |
| the surface manager and contract | the package's own, as the GLFW package has them, with one driver: `surface` |

* **The `surface` kind is SDL's own way to show memory:** a surface made over the frame's address with `SDL_CreateSurfaceFrom()`, with no blending, blitted to the window's surface with `SDL_BlitSurface()`, the changed rects only, then `SDL_UpdateWindowSurfaceRects()`. SDL converts to the window surface's format itself. Its formats: BGRA premultiplied, then RGBA premultiplied.
* **The window's surface is asked for again after a change of size,** as SDL makes a new one.
* **The `opengl`, `vulkan` and `metal` kinds** are built with the GPU engines. Every call they need is bound today.
* **The demo:** the staged demo application with `WINDOW_DRIVER=sdl3`, on the Mac and the gaming PC.

## The AppKit stager

**Status: being built.** Ordered by Angel on 2026-12-02: "layer driver only on appkit to stage the window demo with blend2d". It lives in `jovian/venusian-appkit`, beside the toolkit adapter, and uses `ext-appkit` only. macOS only.

| Piece | What it is |
|---|---|
| `config/appkit.php` | gains `backend.stage.surface`, `env('APPKIT_SURFACE', 'layer')` |
| the provider | also registers `appkit` with topside's `windows` manager, and the package's surface manager |
| `AppkitStager` | starts the application through the package's own `Appkit` class (activation policy, `finishLaunching()`), which the toolkit adapter already uses; `open()` makes the window with the configured kind; `pump()` is `Appkit::pump(0)`, a turn of AppKit's event queue without waiting |
| `AppkitStagedWindow` | an `NSWindow` with a title bar, opened hidden, with a content view. Pixel size and scale from the content view's backing conversion; formats and the showing of a frame are its kind's |
| `AppkitSurfaceManager`, `AppkitSurface` | the package's own manager and contract for a kind, as the GLFW package has them, with one driver: `layer` |

* **The `layer` kind is the AppKit canvas's way:** the content view is layer-backed; an image over the frame's memory through a direct data provider is set as the layer's contents at the backing scale. One format, BGRA premultiplied. The canvas and the kind share that code in one trait of the package.
* **What the window hears:** its delegate's `windowWillClose:` calls `closed()`, as the toolkit window's does; the resize, backing-properties and screen notifications call `sizeChanged()`. AppKit has no rule against closing a window from its own callbacks, so nothing is deferred.
* **The `metal`, `vulkan` and `opengl` kinds** are built with the GPU engines. Every call they need is bound today.
* **In an application that also runs the AppKit toolkit,** the session and the stager share the package's one `Appkit` object, held once for the process. Every event then passes through one dispatch, whoever pumps, and the application leaves the Dock only when the last of the two lets go.
* **The demo:** the staged demo application with `WINDOW_DRIVER=appkit`, on the Mac.

## The order it is built in

1. `ext-glfw` and `jovian/venusian-glfw` made ready: the extension built and installed on the Mac and the gaming PC, with `ext-opengl` and its `GL_BGRA`; the package's `composer.json`, provider and `config/glfw.php` on the new contracts' names, the old code left in `deprecated/`.
2. Topside: the contracts in `Surface\Contracts\Windows`, the abstract `StagedWindow` with a fake stager of the suite's own, `WindowManager`, `Windows`, `config/windows.php`, and the poller.
3. The GLFW concrete: the stager, the window, the surface manager, the `opengl` kind, and `native`'s throw.
4. The demo: an application with `WINDOW_DRIVER=glfw` and `ENGINE_DRIVER=blend2d` that opens a window and shows an animated list, on the Mac and the gaming PC.
5. The `vulkan` kind, and the same demo with `GLFW_SURFACE=vulkan`.
6. AppKit, then its demo. SDL3, then its demo.

* **How it is checked:** the abstract by the fake stager, through the public API. The GLFW package by what it reads back from GLFW's own calls. Nothing depends on the machine's screens, and no window suite is run.

# The embedded panel

**Status: draft, for Angel to read.** Step 2. An embedded panel is the wire to a display chip, as a target. Topside holds it; the chip drivers stay where they are.[^study]

```php
$panel = new EmbeddedICPanel($chip);     // $chip is a DisplayPanel that states its format
```

| Piece | Where | What it is |
|---|---|---|
| `EmbeddedICPanel` | `Surface\Panels` | a `Target` over a `DisplayPanel` of `gpio/contracts` |
| `PanelException` | `Surface\Contracts\Panels` | its refusals |

**Its surface** is the panel's width and height, scale 1, and one format: the chip's own `FormatSpec`. An engine that makes that format draws for it directly.

**`present()`** reads what the chip says about itself, as its contracts already state it:[^panels]

1. The rects to send: each changed rect, grown to whole bytes of the chip's format; or the whole panel when the chip is not `WindowAddressable`.
2. For each rect: `openWindow()`, then the rows go out with `writeFrom()`, one span for each row, each an address and a length inside the frame's memory. No pixel becomes a PHP value.
3. `refresh()` when the chip is `RefreshesOnCommand`.

* **Every bus a panel is on sends from memory.** SPI does today. I2C gains the same: `WritesFromMemory` on the I2C transport in `gpio/contracts`, implemented by the I2C package with a call in its extension that writes spans read at addresses. It is built in this step, so a panel on either bus is presented the same way and `transmit()`'s PHP list is never used for a frame.
* **Growing a rect is arithmetic on four integers,** by the chip's bit depth and page axis. It is not the muxer's work and loops over no pixel.
* **What it draws with.** The color panels take 16-bit color, which the panel engine makes, so they need no muxer. The mono and ink panels wait for step 5.
* **How it is checked at step 2:** a fake chip that is `PipeablePanel`, with a bus that records each window and each span; and the I2C send from memory on the Pi's bus, by its own package's suite.

# Proposals to approve

The two amendments to the Engines design, proposals 3 and 7 with `Engine::draws()` and `makes()`, are written into [the Engines design](/design/engines.md) itself when Angel approves them, by the Engines reviewer, from the wording approved here: what is read once when a middleware joins, and the eighth and ninth rules.

Pixel muxing:

1. `FormatSpec`, `ChannelPalette` and `ChannelSpec` in `Surface\NutsAndBolts`, their enums in `Surface\Contracts\NutsAndBolts`; the ten panel drivers import them from there.
2. `AlphaKind` and `FormatSpec::$alpha`; `FormatSpec` readonly, with `equals()`, `key()` and `describe()`, one spelling for a format, and `FormatSpecException`; no right-to-left scan until something makes or takes it.
3. An amendment to the Engines design: `PixelMemory::$format` and `FrameRequest::$formats` as `FormatSpec`, in place of `PixelLayout`, whose four words become four named formats.
4. `Engine::draws()` and `Engine::makes()`.
5. `PixelMuxer`, `Dither`, `MuxerManager` with `c`, `php` and `auto`, and `config/targets.php` with `muxer` and `dither`.
6. `MuxPixels` as written: added by the four-row join only when the drawer and the place share no format, refused when no pair can be muxed, one kept image for a source frame and a format, and rects written only into the frame it answered with last.
7. An amendment to the Engines design: `DrawingMiddleware::keeps()` with its duty, the record, and the rule that lets a keeping middleware's regions stand.
8. The eight conversion rules, with `ORDERED` as the default and `DIFFUSED` muxing whole frames.
9. The five calls in topside's extension, `mux_fill()` added at handoff, and loops of their own for the pairs the ten panels need.
10. The three house rules as written above.

[^engines]: Engines design, revision 2 with its amendments
[^study]: Rendering pipeline study: its proposal, and the page "From a frame to the glass"
[^reviewer]: Answers from the Engines reviewer, 2026-11-30
[^panels]: The ten panel drivers
[^fb]: ext-fb's format and conversion code
[^formatspec]: FormatSpec and its parts as the panel drivers import them today
