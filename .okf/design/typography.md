---
type: Design
title: The Typography component
description: The design for Surface\Typography, a draft, first part - what the phase is, what mature libraries do, the path of a line of text, the contracts, the managers and how a library's jovian package plugs in, memory in topside's layouts, the typesetter, and Painter::glyphs(). The second part is typography-build.md.
tags: [topside, rendering, typography, fonts, design]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-05T21:40:00Z }
sources:
  - id: graphics
    resource: /design/graphics.md
    title: Graphics design (glyphs() agreed and left to this design; a path gives its memory)
  - id: phase
    resource: https://raw.githubusercontent.com/google/skia/main/src/core/SkGlyph.h
    title: Skia's SkPackedGlyphID and WebRender's GlyphKey, a glyph kept by its quarter of a pixel
  - id: pathbuilder
    resource: src/Surface/Contracts/NutsAndBolts/PathBuilder.php
    title: PathBuilder and Outline, whose memory() answers a path's memory; the recorders' path(), read 2026-12-04
  - id: engines
    resource: /design/engines.md
    title: Engines design (the three cases of a capability, what is left out, the mail)
  - id: study
    resource: ../../rendering-study/src/content/media.js
    title: Rendering pipeline study, "Text stacks", and the proposal's Surface\Typography
  - id: extensions
    resource: ../../php-io-extensions/
    title: The stubs, SUPPORT.md and vendored sources of ext-fontconfig, ext-freetype, ext-harfbuzz, ext-blend2d, ext-plutovg, ext-thorvg, ext-lvgl and ext-drawlist, read 2026-12-03
  - id: packages
    resource: ../../jovian/
    title: venusian-fontconfig, -freetype and -harfbuzz as they stand (0.11.0, written for the earlier Typography contracts), and the four engine packages
  - id: earlier
    resource: ../../rejected/topside/src/Surface/Typography/
    title: The earlier Typography component and its contracts, whose names this design keeps
  - id: fonts08
    resource: ../docs/surface/architecture/fonts.md
    title: Fonts in Surface 0.8 to 0.10 (bitmap faces, masks when upright and paths when turned, the 8 MiB glyph cache)
  - id: cairo
    resource: https://www.cairographics.org/manual/cairo-text.html
    title: Cairo, the toy text API and the glyph API
  - id: qt
    resource: https://doc.qt.io/qt-6/qpaintengine.html
    title: Qt, QPaintEngine::drawTextItem and QGlyphRun
  - id: gsk
    resource: https://docs.gtk.org/gsk4/ctor.TextNode.new.html
    title: GTK 4, gsk_text_node_new
  - id: skia
    resource: https://raw.githubusercontent.com/google/skia/main/include/core/SkTextBlob.h
    title: Skia, SkTextBlob and SkShaper's run handler
  - id: harfbuzz
    resource: https://harfbuzz.github.io/what-harfbuzz-doesnt-do.html
    title: HarfBuzz, what it does not do; hb_buffer_get_glyph_infos
  - id: pango
    resource: https://blogs.gnome.org/mclasen/2019/05/25/pango-future-directions/
    title: Pango 1.44, font loading through HarfBuzz and what it meant for bitmap fonts
  - id: freetype
    resource: https://freetype.org/freetype2/docs/reference/ft2-sizing_and_scaling.html
    title: FreeType, bitmap strikes, glyph objects and render modes
---

# Status: draft

Written for Angel to read on 2026-12-03. Part of it is built: [what the code holds today](/design/typography-build.md#what-the-code-holds-today) says which part, and where the code differs from this text. Revised the same day after an adversarial review by The Orchestrator, whose findings were each read against the source before they were taken. Every class name is a working name and his to change; where the earlier Typography component had a name for the same thing, that name is kept, since three packages are written to it.[^earlier] Amended on 2026-12-04, for him to read: the typesetter draws a run's outline into a path it is handed and asks a rasterizer for coverage, so [it makes neither a path's memory nor a pixel itself](#what-the-typesetter-is-handed); a glyph's coverage is kept by its quarter of a pixel; a reader takes a run through [a contract of its own](#recording-a-run), with `PictureReader` as it was; and an engine that draws runs says so with a contract of its own, the pipeline reporting a run left out for one that does not; proposals 15, 16, 17 and 18. Corrected the same day after a second adversarial review, each finding checked against the source, a standard or a run before it was taken: a face's glyph memory is lent, a bitmap face's pixels are kept as long as its face, every range is a byte range of the paragraph, lines are fitted before they are ordered, a fallback face is chosen by shaping, and a kept paragraph is keyed by its language and direction as well; proposals 19 to 25. Amended again the same day, for him to read, when ext-unibreak and ext-sheenbidi were written: libunibreak makes no memory and writes into what its caller gives, so a text's break points are written into [memory the typesetter makes](#the-typesetter) and the line breaker answers which values it wrote; SheenBidi's runs and script agents are read through records ext-sheenbidi adds, as ext-freetype's `FT_Outline`, one for each stretch; proposals 26 and 27.

**How to read it**

* **Agreed:** said by Angel in conversation on 2026-12-03, with his words.
* **Proposed:** a detail the conversation did not settle, with its reason. Each is listed again in [Proposals to approve](/design/typography-build.md#proposals-to-approve).

# What this phase is

**Agreed.**

* **Fonts in the rendering pipeline.** Angel: "what I want is the ability to support fonts in the rendering pipeline."
* **Both kinds.** Typefaces, whose letters are outlines, and bitmap fonts, whose letters are pixels at fixed sizes. Angel: "I need both finds of fonts supported".
* **Text is laid out once, and every engine draws the same glyphs in the same places.** No engine lays out a string with its own library. Angel, on doing it this way: "I'm only okay with it, if that is how mature libraries do this." It is; see [What mature libraries do](#what-mature-libraries-do).
* **Each job is a manager with drivers.** Angel: "each extension is a manager/driver that yes, you would be able to pick between it, ext-typog (more than likely now ext-drawlist since it's a topside feature and not a velvet feature) and a slower, dev-only ffi-driven php-driver".
* **`ext-typog` is not in this phase.** Angel: "ext-typog is not part of this phase, this slice, or possibly even this project".
* **Every role has three drivers, all built in this phase:** the library's, in its jovian package; topside's own in C, in the typography component Angel scaffolded, with its C in `ext-letters`, an extension of its own, by Angel's ruling of 2026-12-04 that it is built there first and merged into the `drawlist` extension later; and topside's own in PHP over FFI, slower and for development only. Angel: "you would be able to pick between it, ext-typog (more than likely now ext-drawlist since it's a topside feature and not a velvet feature) and a slower, dev-only ffi-driven php-driver", and: "drawlist is not a font reader. It's topside's inhouse (but still standalone) extension for implementing the draw recording and the pixel muxing. it will eventually be renamed, but it will be where you implement the the c-land logic for the 3 drivers that will need to be built in the typography component which I scaffolded." That holds for the fourth role, the line breaker, as for the catalog, the shaper and the face. FFI in a PHP driver of this component is settled by those words and is not asked again.
* **A library's extension is its library, one to one.** Angel: "You can't write conveniences in my library bindings." Each extension's own rules say it: "One PHP function = one FreeType function", "no composites, no conveniences", "A need of code built on the extension is solved in that code, not here."[^oneToOne] A library's extension gains only calls its library has. Every other piece of C in this design is topside's own, in the `drawlist` extension, and names no library. Where a library has no call for something, that is its answer and it stands.
* **Every engine draws both kinds where its library can.** Angel, on a capability for each kind of font: "unless they should already be able to support both with the right best-practiced logic." An engine never learns what kind of font a glyph came from; see [How an engine draws a run](/design/typography-build.md#how-an-engine-draws-a-run).

This is for what is drawn through the pipeline: a toolkit canvas, a staged window, a panel. A toolkit's own labels and fields keep `FontSpec` and are drawn by the toolkit.

# What mature libraries do

| Library | What its documentation says |
|---|---|
| Cairo | Drawing a string directly is "a toy text API, for testing and demonstration purposes. Any serious application should avoid them." The real call takes "an array of glyphs", each an index with an x and a y, and "relies on the user to convert text to a set of glyph indexes and positions".[^cairo] |
| Qt | "When Qt displays a string of text encoded in Unicode, it will first convert the Unicode points into a list of glyph indexes and a list of positions based on one or more fonts." A paint engine that does nothing for text still shows it: "The default implementation of this function converts the text to a QPainterPath and paints the resulting path."[^qt] |
| GTK 4 | The node a renderer is handed for text is `gsk_text_node_new(font, glyphs, color, offset)`: "a render node that renders the given glyphs."[^gsk] |
| Skia | "SkTextBlob combines multiple text runs into an immutable container. Each text run consists of glyphs, SkPaint, and position." Shaping is a module of its own that fills buffers of glyphs and positions.[^skia] |
| HarfBuzz | It shapes one run on one line. It "won't help you with bidirectionality", "with text that contains different font properties", or "with line breaking, hyphenation, or justification."[^harfbuzz] |

Three jobs come before any drawing, and each is a different library's:

| Job | Its question | The library | Its package |
|---|---|---|---|
| Catalog | Which file and face is "Helvetica Neue, bold"? Which face has this character? | fontconfig | `jovian/venusian-fontconfig` |
| Shaper | For this stretch of text in this face at this size, which glyphs, and how far apart? | HarfBuzz | `jovian/venusian-harfbuzz` |
| Face | What are this face's metrics, and what does glyph 19 look like, as an outline or as pixels? | FreeType | `jovian/venusian-freetype` |

Splitting text into stretches, ordering mixed directions and breaking lines belong to none of the three. Putting them together is the typesetter's, which is topside's; where a line may break and how mixed directions are ordered are roles with drivers of their own.

# The path of a line of text

```php
$font = Typography::font('body');                              // a named font, from config/typography.php
$text = Typography::set("AV 漢", $font, width: 320.0);          // found, shaped, broken into lines: data only
$text->width;  $text->height;                                  // measured before anything is drawn

$picture = $recorder->record(function (Painter $p) use ($text, $ink) {
    $p->save()->transform(Affine::translation(16.0, 24.0));    // the text's top-left at (16, 24)
    foreach ($text->runs() as $run) {
        $p->glyphs($run, $ink);
    }
    $p->restore();
});
```

1. **Find.** The catalog answers the request with a `FontSource`: a file, a face index and, for a variable font, its coordinates.
2. **Split.** The typesetter cuts the text into stretches of one face, one direction and one script. A character the font's face lacks goes to the face the catalog finds for it.
3. **Shape.** The shaper turns each stretch into glyph numbers, advances and offsets, written into memory laid out as topside says.
4. **Set.** The typesetter breaks lines at the width, aligns them and writes each glyph's position. The result is a `TypesetText` of lines, each a list of glyph runs with the bytes, the paint and the place of each.
5. **Record.** `Painter::glyphs()` records a run with a paint, as `fill()` records a path. A run is placed by the transform, as a path is.
6. **Draw.** Each engine's reader draws the run with its own library, from the form it takes.

Steps 1 to 4 happen when the text or its width changes. A frame that redraws the same text does none of them again.

# The contracts

**Proposed.** Interfaces, enums and the exception in `Surface\Contracts\Typography`. The classes that say where memory lies, and the run, in `Surface\NutsAndBolts`, beside `PathMemory`, since `Painter` and every engine read them. The managers, the facade and what `Typography::set()` answers in `Surface\Typography`. The component is `venusian-surface/typography`; the design needs the contracts and nuts-and-bolts components of it, and neither graphics, engines nor targets: the one thing the `php` typesetter is handed from outside the component, an empty path, it takes by a contract, [PathMaker](#what-the-typesetter-is-handed). Angel's scaffold of the component, `src/Surface/Typography/composer.json`, renamed from the windows component's, also requires engines, targets and three voyager components; the design uses none of them and leaves his file as it is.

| Contract | What it is |
|---|---|
| `FontCatalog` | `match(FontRequest, float $size): FontSource`, `covering(FontRequest, float $size, int $codepoint, int $skip = 0): ?FontSource`, the face that has the character after `$skip` earlier ones in the request's order, `describe(FontSource): FontRequest`, the family, weight and slant a face's own tables declare. `$size` is the font's, in pixels per em; faces are ranked by the family, then by how near the nearest of a face's sizes is to it, a face that scales having every size, then by weight, then by slant, which is fontconfig's own order. Each size of a bitmap family is a file of its own, as [Bitmap faces](/design/typography-build.md#bitmap-faces) says |
| `FontShaper` | `shape(string $text, int $from, int $to, FontSource, float $size, TextDirection, ?string $script, string $language): ShapedRun`. `$text` is a whole paragraph and the run is of its bytes `$from` up to `$to`; the paragraph is handed whole so a shaper can read the characters either side where a script's own rules ask for them, as joining does, and the font's lookups match within the range, as HarfBuzz's match within its buffer; a cluster is a byte of the paragraph. With no script the shaper takes the script of the first character of the range that has one, as HarfBuzz's `hb_buffer_guess_segment_properties()` does, and Common, OpenType's `DFLT`, when none has[^packages] |
| `ShapedRun` | `from()`, `to()`, the bytes of the paragraph it was shaped from; `count()`, `memory(): ShapedMemory`. It owns its memory, which lasts as long as it is held |
| `FontFace` | `source()`, `unitsPerEm()`, `glyphCount()`, `metrics(float $size): FaceMetrics`, `sizes()`, `outlines()`, `outline(int $glyph): ?OutlineMemory`, `mask(int $glyph, float $size): ?GlyphMask` |
| `CaretBreaker` | `stops(string $text, string $language, BreakMemory $into): int` and `words()` with the same arguments, where a caret may stand and where a word ends, written as a line breaker writes; a line breaker implements it as well. See [caret stops](/design/typography-points.md#caret-stops-are-a-breakers) |
| `LineBreaker` | `breaks(string $text, string $language, BreakMemory $into): BreakValues`, the byte offsets a line may end at, written into memory the typesetter made, and the values it wrote for "may" and "must" |
| `TextOrderer` | `order(string $text, TextDirection $paragraph): OrderedText`, a paragraph's directions worked out once |
| `OrderedText` | `stretches(): array`, each a first byte, a byte after the last, a `TextDirection` and a script, in the order of the text, which is the order they are shaped and fitted in; `line(int $from, int $to): array`, the stretches of one line's bytes, each a first byte, a byte after the last and a `TextDirection`, in the order they are drawn. It holds what its driver worked out for as long as it is held |
| `Typesetter` | topside's own layout, over memory; see [The typesetter](#the-typesetter) |
| `Rasterizer` | `cover()`, `enlarge()`, `image()` and `add()`: a glyph's outline as coverage, a bitmap glyph at a scale, and coverage joined in one image; see [What the typesetter is handed](#what-the-typesetter-is-handed) |
| `CaretAffinity` | `UPSTREAM`, `DOWNSTREAM` |
| `FontSlant` | `UPRIGHT`, `ITALIC`, `OBLIQUE` |
| `TextDirection` | `LEFT_TO_RIGHT`, `RIGHT_TO_LEFT` |
| `MaskDepth` | `ONE_BYTE`, `FOUR_BYTES` |
| `TypographyException` | every refusal of the component and of its drivers |

| Class | Where | What it holds |
|---|---|---|
| `FontSource` | `NutsAndBolts` | a path, a face index, variation coordinates by axis tag; `key()` |
| `ShapedMemory` | `NutsAndBolts` | where a shaper's answer lies; see [Memory, not arrays](#memory-not-arrays) |
| `OutlineMemory` | `NutsAndBolts` | where one glyph's outline lies, in the form a font file keeps it; see [Memory, not arrays](#memory-not-arrays) |
| `GlyphMemory` | `NutsAndBolts` | where a run's glyph numbers and positions lie |
| `BreakMemory` | `NutsAndBolts` | where a text's break points are written: the address of one byte for each byte of the text, the length, and an `owner`, the typesetter's, which made it |
| `BreakValues` | `NutsAndBolts` | what a line breaker wrote: the byte value that means a line may end after that byte, and the one that means it must; any other value means it may not |
| `GlyphMask` | `NutsAndBolts` | coverage of one glyph or of a whole run, one byte a pixel or the same byte four times a pixel as its `MaskDepth` says: an address, a width, a height, a stride, how far its left and top lie from the origin, `full`, the byte value that is full coverage, and an `owner`. `full` is 255 in everything the rasterizer makes; a face says what it is in the pixels it hands over |
| `GlyphRun` | `Contracts\NutsAndBolts` | an interface, the operand `glyphs()` takes, as `Outline` is the operand `fill()` takes: `face(): FontFace`, `size(): float`, `memory(): GlyphMemory`, `source()`, `count()`, `box()`, `outline(FillRule): ?PathMemory`, `mask(float $scale, MaskDepth): ?GlyphMask` |
| `TypesetRun` | `NutsAndBolts` | the `GlyphRun` a typesetter's `place()` makes: its `FontFace`, its size, its `GlyphMemory` and its typesetter, which answers its box, outline and mask |
| `PathMaker` | `Contracts\NutsAndBolts` | an interface: `path(): PathBuilder`, an empty path that owns its memory and belongs to no recorder; see [What the typesetter is handed](#what-the-typesetter-is-handed) |
| `FontRequest` | `NutsAndBolts` | families in order of preference, a weight from 1 to 1000, a `FontSlant` |
| `Font` | `Typography` | a `FontRequest`, a size in drawing units, and a `FontSource` when the font names a file |
| `FaceMetrics` | `NutsAndBolts` | ascent, descent and line gap at a size |
| `StyledText` | `Typography` | a text with a font, and a paint or null, for every byte: `add()`, `style()`, `text()`, `spans()` |
| `PlacedRun` | `Typography` | a `GlyphRun` of a line with its paint, its bytes of the text, its left and advance, its direction, and the `ShapedRun` and paragraph it came from |
| `TypesetLine` | `Typography` | top, baseline, height, left, width, its `PlacedRun`s, their `GlyphRun`s, and the bytes of the text it holds |
| `TypesetText` | `Typography` | the lines, the width and the height; `runs()`, `draw(Painter, Paint)`, and [the ten calls](/design/typography-points.md#what-a-typeset-text-answers) for a caret, a selection and a word |
| `TextPosition` | `Typography` | a place in a text: its offset, its `CaretAffinity`, and whether the point was inside |
| `Caret` | `Typography` | where a place is drawn: x, top, height and direction |
| `TextQueries` | `Typography` | the steps of the ten calls, which `TypesetText` hands them to |

* **A size is in drawing units,** the units a path's numbers are in. The scale of a surface is applied by the engine, as for a path.
* **A glyph's position is its origin on its baseline,** from the top-left of the typeset text, y down.
* **Glyph numbers are the font file's own.** Every driver opens a `FontSource` by itself, so a face the catalog found is shaped by one library and drawn by another and all three agree on glyph 19.[^earlier]
* **A `FontSource` is an OpenType file,** a TrueType or CFF face or a bitmap-only one. A catalog answers no other kind, since a shaper reads no other.[^pango] In this phase it answers no face whose glyphs are in color either: such a face has no outlines and scales by its own rule, and color glyphs are stage 11.[^color]
* **A script is an ISO 15924 code and a language a BCP 47 tag,** as Skia's shaper takes them.[^skia] `Typography::set()` takes the text's language and hands it to the shaper and the line breaker; it is `'und'`, BCP 47's "undetermined", when the application does not give one.
* **A glyph is read from its font once.** FreeType reads one glyph a call, and none has a call for a run.[^perGlyph] So a face answers one glyph, and the typesetter keeps every glyph it has been given, by face, glyph and size. A run is put together from kept glyphs in one native call. Topside's `c` typesetter reads a glyph from topside's `c` face natively, both being in `ext-letters`, so with the default drivers no PHP is called for a glyph at all. With a library's face, PHP asks the face for the glyphs a run has that are not kept, when the run is placed and never in a frame: a glyph's outline once for the life of its face, or, for a face with no outlines, its pixels once for each size. Both are kept as long as the face is. A mask of a face with outlines is made by the typesetter from the outline it keeps, whichever face gave it.
* **A run holds its face,** and a face is closed when nothing holds it. A recorded run can always be drawn.
* **Two names that are not reused.** `Surface\Contracts\Toolkits\Styling\FontMetrics` is what a toolkit measured for a `FontSpec`, with an average character width and a fixed-pitch flag, and is marked "Windows only, never Drawing"; a face's metrics are `FaceMetrics`. Alignment takes the `TextAlignment` enum that exists, which has the three cases; there is no second enum.[^toolkits]

# The managers and their drivers

**Proposed.** Three managers as the earlier component had them, under the names the three packages already register on, and four more.[^packages]

| Manager | Registered as | Config key | Drivers in this phase |
|---|---|---|---|
| Catalogs | `typography.catalogs` | `typography.catalog` | `fontconfig`, `c`, `php`, `auto` |
| Shapers | `typography.shapers` | `typography.shaper` | `harfbuzz`, `c`, `php`, `auto` |
| Faces | `typography.faces` | `typography.face` | `freetype`, `c`, `php`, `auto` |
| Breakers | `typography.breakers` | `typography.breaker` | `unibreak`, `c`, `php`, `auto` |
| Orderers | `typography.orderers` | `typography.orderer` | `sheenbidi`, `c`, `php`, `auto` |
| Typesetters | `typography.typesetters` | `typography.typesetter` | `c`, `php`, `auto` |
| Rasterizers | `typography.rasterizers` | `typography.rasterizer` | `c`, `php`, `auto` |

* **Topside registers `c`, `php` and `auto` on every manager;** a library's driver registers beside them from its package. `auto` gives `c` where `ext-letters` is loaded and `php` otherwise; the `php` shaper, face and line breaker need `ffi` and refuse without it, and `auto` refuses where neither is loaded. A manager asked for a driver that is not registered refuses and lists what is, as `EngineManager` does.
* **The typesetter is topside's and has the recorder's three drivers:** `c` on `ext-letters`, `php` for development, and `auto`, which gives `c` where `ext-letters` is loaded, `php` where only `ffi` is, and refuses where neither is, as `RecorderManager` does.[^recorder]
* **The rasterizer is topside's too, with the same three drivers** and the same `auto`. No library's package registers one: an engine's library draws a mask and does not make one.
* **A `c` or `php` driver answers its whole contract,** as the library's does. What each does is in [Topside's own drivers](/design/typography-build.md#topsides-own-drivers).

`config/typography.php`:

| Key | What it is | Default |
|---|---|---|
| `catalog`, `shaper`, `face`, `breaker`, `orderer` | the driver each manager gives. The `c` and `php` catalogs know the fonts of `files` and no others, so with the default an application draws with the fonts it ships and answers alike on every machine; the fonts installed on a machine come with the `fontconfig` catalog. `c`, `php` or `auto`, each, or a library's name | `auto` |
| `typesetter`, `rasterizer` | `c`, `php` or `auto`, each | `auto` |
| `fonts` | the fonts an application names: `name => [families, weight, slant, size]` or `name => [file, index, size]`. A file font's request is the catalog's `describe()` of that face, and families, a weight or a slant the entry gives take the place of what the face declares, as a CSS `@font-face` rule's descriptors do | none |
| `default` | the name `Typography::font()` gives with no name | none |
| `files` | font files and directories the application ships, added to the catalog | none |
| `kept` | how many shaped paragraphs the typesetter keeps, the least recently used out first | 512, the earlier typesetter's number[^earlier] |
| `masks` | bytes of the coverage the typesetter keeps that the rasterizer made: a glyph's coverage from its outline, a bitmap glyph enlarged, a run's image; the least recently used out first. Each can be made again from what is kept. The pixels a bitmap face handed over are not under it | 8 MiB, the glyph cache of Surface 0.10[^fonts08] |

# How a library plugs in

**Proposed.** Topside names no library. A library's driver is a jovian package of its own, over the one extension it is named for, and the package puts itself on topside's manager, as the three font packages and every engine package do today.[^plug]

* **The package ships a service provider,** named under `extra.venusian.providers` in its `composer.json`, so installing the package is all an application does.
* **The provider's `boot()` extends the manager:** `app('typography.shapers')->extend('harfbuzz', fn () => new HarfBuzzFontShaperDriver())`. The manager knows the name only once a package has given it.
* **An application picks by name** in `config/typography.php`. A name no installed package gave is refused with the names that are registered.
* **A driver whose extension is not loaded** refuses when it is made, saying which extension, as the three packages do today.

| Role | Library | Extension | Package | Driver name |
|---|---|---|---|---|
| Catalog | fontconfig | `ext-fontconfig` | `jovian/venusian-fontconfig` | `fontconfig` |
| Shaper | HarfBuzz | `ext-harfbuzz` | `jovian/venusian-harfbuzz` | `harfbuzz` |
| Face | FreeType | `ext-freetype` | `jovian/venusian-freetype` | `freetype` |
| Line breaker | libunibreak | `ext-unibreak`, new | `jovian/venusian-unibreak`, new | `unibreak` |
| Text orderer | SheenBidi | `ext-sheenbidi`, new | `jovian/venusian-sheenbidi`, new | `sheenbidi` |

The four engine packages take `glyphs()` in the reader each already registers on the engines manager, which then implements [`GlyphReader`](#recording-a-run) beside `PictureReader`. No package requires another's extension.

# Memory, not arrays

**Proposed.** A glyph never becomes a PHP array, and no PHP code is called for a segment, a glyph of a run, a word or a pixel. The `harfbuzz` package as it stands copies every glyph into PHP lists, and the `freetype` package walks an outline through PHP closures, one call a segment; both go.[^packages]

The layouts are topside's, as `PathMemory`'s is, and each is made so that a library's own memory can be read where it lies, with no call the library lacks.

**`ShapedMemory`** is a shaper's answer:

| Field | What it is |
|---|---|
| `count` | how many glyphs |
| `glyphs` | the address of the first glyph number and the bytes from one to the next; each a 32-bit unsigned integer |
| `clusters` | the same, for the byte of the paragraph each glyph came from |
| `xAdvances`, `yAdvances`, `xOffsets`, `yOffsets` | the same for each, an address and a step of its own; each a 32-bit signed integer |
| `unit` | how many of those integers make one drawing unit |
| `owner` | what keeps the memory alive |

An address and a step for each field describe values laid side by side or apart, in records of any size. A driver whose library keeps its answer in records hands over where they lie; a driver that fills memory of its own lays it out as it likes.

**`GlyphMemory`** is a run as an engine reads it: the address of the glyph numbers, 32-bit unsigned; the address of the positions, a 64-bit float x and y for each glyph; the count; an `owner`.

**`OutlineMemory`** is one glyph's outline as a font file keeps it, points and not segments, so a library's record is read where it lies and topside's C makes the segments:[^outline]

| Field | What it is |
|---|---|
| `points`, `contours` | how many points and how many contours |
| `xy` | the address of the first point, the bytes from one point to the next, and the bytes of each signed integer coordinate |
| `tags` | the address of one byte for each point; the bits that are read, and the values that mean a point on the curve, a quadratic control point and a cubic one |
| `ends` | the address of each contour's last point number, and the bytes of each |
| `unit` | how many of those integers make one em |
| `rule` | the `FillRule` the outline is filled by |
| `owner` | what keeps the memory alive |

Its y axis points up, as a font's does.

**What a face hands over is lent.** An `OutlineMemory`, and the `GlyphMask` of `FontFace::mask()`, hold until that face is next asked for a glyph and no longer. FreeType keeps one glyph in a face's slot and loads the next over it,[^perGlyph] so `owner` keeps the memory from being freed and not from being written over. The typesetter copies each inside `keepOutline()` and `keepMask()`, and `Typography::set()` keeps one glyph before it asks the face for the next, so nothing reads a lent glyph after another is loaded. A driver may answer memory that lasts longer; no reader counts on it.

A `ShapedMemory` is not lent: as with a path's memory, it does not change or move while `owner` is held.[^graphics] A `ShapedRun` owns its memory: a driver whose library reuses one buffer makes a buffer for each run it answers.

# The typesetter

**Proposed.** The typesetter is topside's own, and it is the only place glyph memory is read or written. Its `c` driver is in `ext-letters`; its `php` driver does the same through FFI.

| Call | What it does, natively |
|---|---|
| `missing(ShapedRun): array` | the byte ranges of the paragraph whose glyph is 0: characters the face lacks |
| `cluster(ShapedRun, int $at): array` | the first byte of the cluster that holds a byte, and the byte after its last |
| `advance(ShapedRun, int $from, int $to): float` | how far the glyphs that came from bytes `$from` up to `$to` advance |
| `breakMemory(int $length): BreakMemory` | memory of one byte for each byte of a paragraph, for a line breaker to write its break points, caret stops or word boundaries into; it lasts as long as what it answers is held |
| `reach(ShapedRun, int $from, int $at, BreakMemory $stops, int $stop): float` | how far the caret stop at a byte lies past `$from` |
| `stop(ShapedRun, int $from, int $to, float $distance, BreakMemory $stops, int $stop): array` | the caret stop nearest a distance, and whether the point lies in the character after it |
| `around(BreakMemory $stops, int $stop, int $at): array` | the stop at or before a byte, the one before that, and the one after |
| `fit(string $text, array $runs, BreakMemory, BreakValues, float $width): array` | where each line of a paragraph ends, as byte offsets of the paragraph: at the last place a line may end whose width is within `$width`, and where one must, unless the line is past `$width` there and a place it may end came before. A line's width leaves out the characters of `Typesetter::HANGING` it ends with: a space, a tab and the characters that end a line |
| `place(ShapedRun, int $from, int $to, FontFace, float $size, float $x, float $y): GlyphRun` | the glyphs of a byte range as a run, a `TypesetRun`; the only maker of one |
| `lacking(GlyphRun, ?float $maskSize): array` | the glyph numbers of the run it does not yet keep an outline for, or a mask at that size; none for a face it reads natively |
| `keepOutline(FontFace, int $glyph, OutlineMemory)` and `keepMask(FontFace, int $glyph, float $size, GlyphMask)` | keeps one glyph, copied into its own memory |
| `outline(GlyphRun, FillRule): ?PathMemory` | the kept outlines of the run's glyphs that are filled by that rule, each scaled to the run's size and moved to its position, as one path; null when the run has none |
| `mask(GlyphRun, float $scale, MaskDepth): GlyphMask` | the kept coverage of the run's glyphs as one image: each glyph's made by the rasterizer from the kept outline at that scale, or enlarged by it from the kept pixels of a face with no outlines, and joined by it |
| `ink(GlyphRun): array` | the box around every glyph's ink |

Every range is in bytes of the paragraph, which is what a break point is and what a `ShapedRun` says of itself with `from()` and `to()`. `$runs` in `fit()` are a paragraph's `ShapedRun`s in the order of the text, whatever their directions: widths are added up in that order to find where a line ends, and a line is ordered for drawing only after, as UAX #9 has it.[^uax9] Two runs never hold the same byte, so a line's end is one byte of the paragraph whichever run it falls in, and a run's last cluster ends at its `to()`.

`Typography::set(string $text, Font $font, string $language = 'und', ?float $width = null, ?TextAlignment $alignment = null, TextDirection $direction = TextDirection::LEFT_TO_RIGHT)` is PHP over those calls. What it does itself is counted in stretches, lines and glyphs seen for the first time, never in the glyphs of a run, in words or in break points:

* **Paragraphs.** A paragraph is a range of the text, ending before `"\r\n"`, `"\n"` or `"\r"`, and nothing is removed from the text, so [every offset is a byte of it](/design/typography-spans.md#offsets-are-bytes-of-the-text-given). Text that is not UTF-8 is refused.
* **Several fonts and paints.** `set()` is `setStyled()` of a [`StyledText`](/design/typography-spans.md#a-styled-text) in one font: a font cuts a stretch before it is shaped and a paint cuts a run after.
* **Stretches.** With no orderer in use a paragraph is one stretch, left to right. A stretch is shaped with the font's face, as a range of the paragraph. `missing()` answers the ranges it lacks, and each is shaped again, as the same range, with the faces `FontCatalog::covering()` answers for its first character at the font's size, `$skip` counting up from 0: the first face is taken whose shaping of the range lacks nothing, and that has the font's size if it has fixed sizes. A character is not always one glyph of one face, so shaping the range is what says a face has it. A face passed over never refuses the text. When `covering()` answers null the range is drawn with the font's own face, which draws its missing glyph.
* **Lines.** The typesetter makes a paragraph's `BreakMemory` and the line breaker writes the break points into it, in one call for a paragraph, answering the `BreakValues` it wrote. The memory is the typesetter's because the typesetter is what reads it: libunibreak makes no memory of its own and writes into what its caller gives,[^unibreak] as a layout engine's line breaker does. `fit()` answers where each line ends, in one native call for a paragraph. A line breaks at the last break point before the width. With no width a paragraph is one line but where a line must end. A word wider than the width keeps a line to itself. The spaces a line ends with hang: they take no room in its width. Each line is then asked of the paragraph's `OrderedText`: `line()` answers its stretches in the order they are drawn, and each is placed in that order, the shaped runs within a right-to-left stretch last first. A paragraph's directions are worked out once, and no stretch is shaped again for a line.
* **Alignment.** Each line is aligned in the width by `TextAlignment`, or with no width in the widest line; with none given, at the start of a line in the paragraph's direction. A line's hanging spaces lie outside it, after its content in the paragraph's direction.
* **Line boxes.** A line is as tall as the tallest face in it, each at its own part's size: its baseline is its top plus the largest ascent, and the next line starts below the largest descent and line gap. This is the earlier typesetter's rule.[^earlier]
* **New glyphs.** When a run is placed, `lacking()` answers the glyphs whose outline is not kept, or whose pixels are not for a face with no outlines, and each is asked of the face and kept; the run's ink box needs them. A mask of a face with outlines is made at a pixel scale, and a scale is a frame's and not a text's, so it is made when a run's mask is first asked at that scale: the run asks the typesetter that placed it, which makes it natively from the outlines it keeps. No face is asked and no PHP is called for a glyph. Topside's `c` face has to turn an outline into coverage to answer its own contract, and that C is what the typesetter uses. `Typography::set()` takes no scale, one typeset text is drawn on a canvas, a window and a panel alike, and nothing has to be told when a surface is made, changes or goes: a mask no frame asks for again goes out under `masks`. The keep is bounded by `masks` for what the rasterizer made. Outlines, and the pixels a bitmap face handed over at each size, are kept as long as their face is: a recorded run never asks its face again, so what only the face can give is not put out.
* **Kept.** A shaped paragraph is kept by its text, its fonts (the bytes of each, its request, source and size), its language, its paragraph direction and the drivers it was shaped with, `typography.kept` of them, the least recently used out first, so a paragraph set again at another width is not shaped again. The language is in the key because a font's tables choose glyphs by it: the same Cyrillic text in one italic face gives a first glyph 1301 units wide under `ru` and another, 1286 wide, under `sr`.[^language]

# What the typesetter is handed

**Proposed.** The typesetter places glyphs and keeps them. Two things it needs are jobs of their own, each with one owner, and it is handed both by contract.

**A path.** A run's outline is a `PathMemory`, and a path's memory already has an owner: a `PathBuilder` lays it out and answers it with `memory()`.[^pathbuilder] A second place that wrote kinds and numbers would be a second copy of that layout to keep in step.

* **`PathMaker`**, in `Surface\Contracts\NutsAndBolts`: `path(): PathBuilder`, an empty path that owns its memory.
* **It is not a recorder's path.** `Recorder::path()` and `Painter::path()` answer a path "kept the way this recorder keeps paths": the `php` recorder's lies in that recorder's blocks and carries its number.[^pathbuilder] A glyph's outline belongs to no recording and outlives every one.
* **The graphics component implements it and binds it** under the contract's name, as the component whose drivers hold path memory: over FFI for `php`, over the store's path for `c`, and by `graphics.recorder` for `auto`. Typography asks the container for the contract and names no class of graphics; with nothing bound, the `php` typesetter refuses to be made and says which contract.
* **The `php` typesetter's `outline()` draws.** For each kept glyph of the run it calls `moveTo()` once for a contour, then the builder once for each segment, then `close()`: a point on the curve ends a line or a curve, and two quadratic control points in a row have the point halfway between them on the curve. It answers the path's `memory()`. The `c` typesetter writes the same kinds and numbers in its extension, with no builder.

**Coverage.** Turning an outline into pixels of coverage is rasterizing, and it is a role: `Rasterizer`, in `Surface\Contracts\Typography`, with `c`, `php` and `auto` drivers, as the typesetter has. It keeps nothing: each call reads the memory it is handed and answers memory it owns.

| Call | What it does |
|---|---|
| `cover(OutlineMemory $outline, float $pixelsPerEm, int $phase): ?GlyphMask` | one glyph's coverage by exact area, by the outline's own fill rule, one byte a pixel, with the glyph's origin `$phase` quarters of a device pixel right of a whole one; `left` and `top` are from that whole pixel; null for a glyph that covers nothing |
| `enlarge(GlyphMask $pixels, float $scale): ?GlyphMask` | a bitmap face's glyph at a pixel scale: each of the font's pixels covers the device pixels whose centers fall in its square at the exact scale, as [Recording a run](#recording-a-run) says; one byte a pixel, each value `v` of the font's brought to `(v * 255 + full / 2) / full` in whole numbers, so the answer's `full` is 255 whatever the font's was |
| `image(int $width, int $height, MaskDepth $depth): GlyphMask` | an image of that size and depth with no coverage in it |
| `add(GlyphMask $image, GlyphMask $coverage, int $x, int $y): void` | adds the coverage into the image with its `left` and `top` from that pixel, each pixel's sum held at full coverage; in an image of `FOUR_BYTES` the byte is written four times |

* **A glyph's coverage is made once and kept,** as its outline is. The typesetter keeps it under `masks` by face, glyph, pixels per em and phase, so a glyph that comes again, in this run or in another text, is not rasterized again. A bitmap face's enlarged glyph is kept the same way, by face, glyph, size and scale, and is made again from the font's own pixels when it has gone out, since those are kept with the face.
* **A glyph lies on a quarter of a device pixel along the line and on a whole one across it.** Its origin in device pixels is its position times the scale. Along the line, `floor(4x + 1/2)` is its place in quarters: that number divided by 4, rounded down, is the whole pixel, and the remainder is the phase. Across the line, `floor(y + 1/2)` is the whole pixel. Skia keeps two bits of sub-pixel position for an axis in a glyph's key, and WebRender's glyph key holds an offset of zero, a quarter, a half or three quarters.[^phase] A bitmap face's glyph lies on a whole pixel both ways, since a font's pixels are not moved by part of one.
* **A run's mask is put together from kept coverage.** `Typesetter::mask()` works out the image's size from the glyphs' boxes, asks `cover()` or `enlarge()` for each glyph it does not keep, asks `image()` once and `add()` once for each glyph, and keeps the image under `masks`. Kerned glyphs overlap, and `add()` is where their coverage is joined.
* **Every step that visits a pixel is the rasterizer's.** The typesetter works in glyphs: which it keeps, where each lies, how large the image is.
* **The `c` typesetter reaches the `c` rasterizer natively,** both being in the extension, as it reaches the `c` face: one native call makes a run's mask and no PHP is called for a glyph. With any other rasterizer it makes the calls above.
* **The `php` rasterizer works a pixel at a time in PHP,** for development only. It is a Rasterize driver class, which is where topside's rules put such a loop.

The `php` typesetter then reads and writes glyph memory through FFI, copies a kept outline with one native copy, draws into a path and asks for coverage. It writes no path memory and visits no pixel, and it uses nothing of the `c` typesetter's.

# Recording a run

**Agreed.** Angel, on 2026-12-04: "17 and 18 approved". `Painter` gains one call, and a reader takes a run through a contract of its own, `GlyphReader`, in `Surface\Contracts\Graphics`:

```php
public function glyphs(GlyphRun $run, Paint $paint): static;   // Painter
public function glyphs(GlyphRun $run, Paint $paint): void;     // GlyphReader
```

* **`PictureReader` does not change.** It keeps the six calls it had: `fill()`, `stroke()`, `save()`, `restore()`, `transform()` and `clip()`. A reader written before runs existed loads and reads as it did, in every package and application, with nothing added to it. `GlyphReader` holds `glyphs()` and nothing else, and does not extend `PictureReader`: a reader that draws runs implements both.
* **A package adds `GlyphReader` to its reader in the stage that makes it draw runs,** and not before. Until then its reader is a `PictureReader` alone.
* **A picture passes a run over for a reader that is not a `GlyphReader`.** `Picture::replay()` makes every other call in order and no call for the run, and it throws nothing: the rest of the picture is drawn and the frame is shown. This is the engines design's rule that a missing capability never stops a frame. The run is reported as left out, by the pipeline: see [An engine that draws no runs](/design/typography-build.md#an-engine-that-draws-no-runs).
* **No position.** `fill()`, `stroke()` and `clip()` take none; a run is placed by `transform()`, and its glyphs' positions are from the text's top-left.[^painter]
* **A recorder keeps the run it is handed,** as it keeps a path: the run's memory does not change, so nothing is copied and nothing is computed. A recorder does not build a run's outline.
* **`GlyphRun::box()` is the run's ink box:** the smallest box around every glyph's ink, from the typesetter's `ink()`, one native call. It is not the line box. A picture's bounds are never smaller than what is drawn, and an accent above the ascent or an italic's overhang lies outside the line box.[^bounds] `Picture::bounds()` and `DrawList::changed()` put it through the transforms as they do a path's box.
* **`GlyphRun::outline()` is the whole run as one path** in a `PathMemory`, in drawing units, y down, for each fill rule its glyphs name. A font's outlines are filled by the non-zero rule unless the font says even-odd, so an engine asks for both and fills what it is answered, two fills at most.[^outline] `GlyphRun::mask()` is the whole run as 8-bit coverage at a scale. Both come from the typesetter that placed the run, out of the glyphs it keeps. The run holds its outline once asked; a mask is kept only under the `masks` bound. No frame asks a face for anything. An engine asks for a mask only at its frame's scale, which changes when a window moves to another screen and not from frame to frame; under a transform inside a picture that scales or turns, it draws the run by another form or by its library's own transform of the mask it has. A face with no outlines always has a mask: each of the font's pixels covers the device pixels whose centers fall in its square at the exact scale. So a glyph keeps its size at every scale, whole or not, meets its advance and stays in its ink box; no pixel is blended or made up; and at a whole scale each font pixel is a whole square. The typesetter lays them so natively out of the pixels it keeps, with nothing asked of the face.
* **The `c` recorder records its own run,** as it records its own path: `CGlyphRun` extends the drawlist extension's `DrawGlyphRun`, implements `GlyphRun` and holds the run it was handed, answering each call from it. The store hands that object to a reader, so a `GlyphReader` is given a `GlyphRun` by either recorder and no reader is wrapped.
* **Both recorders give the same program for the same calls,** and `SameProgramTest` gains the `glyphs` instruction.

The design goes on in [drawing and build](/design/typography-build.md): how an engine draws a run, bitmap faces, direction and scripts, topside's own drivers, the bindings, the stages and the proposals.

[^phase]: Skia's `src/core/SkGlyph.h`, `SkPackedGlyphID`: `kSubPixelPosLen = 2u`, with `kSubPixelX` and `kSubPixelY`. WebRender's `wr_glyph_rasterizer/src/rasterizer.rs`: `enum SubpixelOffset { Zero, Quarter, Half, ThreeQuarters }`, "Skia quantizes subpixel offsets into 1/4 increments", and `GlyphKey(index | (sox as u32) << 28 | (soy as u32) << 30)`. Both read 2026-12-04.
[^pathbuilder]: `src/Surface/Contracts/NutsAndBolts/PathBuilder.php` and `Outline.php` (`memory(): PathMemory`); `src/Surface/Contracts/Graphics/Recorder.php` (`path()`: "An empty path kept the way this recorder keeps paths"); `src/Surface/Graphics/Recorders/PHPDrawListRecorder.php`, `path()`, which sets the path's `block` to the recorder's current one and its `maker` to the recorder's number.
[^earlier]: `rejected/topside/src/Surface/Contracts/Typography/` and `rejected/topside/src/Surface/Typography/`: `FontCatalog`, `FontFace`, `FontShaper`, `FontSource`, `FontRequest`, `Font`, `FontSlant`, `GlyphRun`, `ShapedRun`, `TypesetText`, `TypesetLine`, `Typesetter` (512 kept paragraphs, its line box rule), `FontRegistry`.
[^packages]: `jovian/venusian-fontconfig`, `-freetype` and `-harfbuzz` 0.11.0 register `fontconfig` on `typography.catalogs`, `freetype` on `typography.faces` and `harfbuzz` on `typography.shapers`. `HarfBuzzFontShaper` copies `hb_buffer_get_glyph_infos()` and `hb_buffer_get_glyph_positions()` into PHP lists, sets direction left to right and calls `hb_buffer_guess_segment_properties()`. `FreeTypeFontFace` (lines 83 to 108) walks an outline through four PHP closures handed to `FT_Outline_Decompose`, into the `PathBuilder` it is given.
[^graphics]: [Graphics, a path's memory](/architecture/graphics.md#a-paths-memory) and `src/Surface/NutsAndBolts/PathMemory.php`.
[^painter]: `src/Surface/Contracts/Graphics/Painter.php`: `fill(Outline, Paint, FillRule)`, `stroke(Outline, Paint, StrokeStyle)`, `clip(Outline)`, `transform(Matrix)`.
[^bounds]: `src/Surface/Graphics/Drivers/PHP/PHPPicture.php`, `extent()`: "the box is never smaller than what is drawn".
[^recorder]: `src/Surface/Graphics/RecorderManager.php`, `createAutoDriver()`.
[^toolkits]: `src/Surface/Contracts/Toolkits/Styling/FontMetrics.php` and `TextAlignment.php`.
[^fonts08]: `venusian/docs/surface/architecture/fonts.md`: a glyph cache of 8 MiB, the least recently used out first.
[^cairo]: https://www.cairographics.org/manual/cairo-text.html
[^qt]: https://doc.qt.io/qt-6/qglyphrun.html and https://doc.qt.io/qt-6/qpaintengine.html (`QPaintEngine::drawTextItem`).
[^gsk]: https://docs.gtk.org/gsk4/ctor.TextNode.new.html
[^skia]: `include/core/SkTextBlob.h` and `modules/skshaper/include/SkShaper.h`, whose run iterators say "Should be iso15924 codes" and "Should be BCP-47".
[^harfbuzz]: https://harfbuzz.github.io/what-harfbuzz-doesnt-do.html
[^pango]: https://blogs.gnome.org/mclasen/2019/05/25/pango-future-directions/. `jovian/venusian-harfbuzz` opens a face with `hb_face_create()` over the file's bytes. HarfBuzz's `src/hb-ot-font.cc` asks `sbix`, `CBDT`, `COLR`, `VARC`, `glyf`, `CFF2` and `CFF` for a glyph's extents (lines 829 to 841 on its main branch, read 2026-12-03), and its `CBDT.hh` reads the tables tagged `CBLC` and `CBDT`.
[^color]: `fc-list ':charset=1F600' file outline scalable color fontformat` on macOS 15: `Apple Color Emoji.ttc: outline=False scalable=True fontformat=TrueType color=True`. `FC_COLOR` is in ext-fontconfig's stubs.
[^oneToOne]: `php-io-extensions/freetype/AGENTS.md` and `harfbuzz/AGENTS.md`, rules 2, 3, 4 and 6; `thorvg/AGENTS.md` and `plutovg/AGENTS.md`, rule 2 ("No defaults, no composites").
[^perGlyph]: FreeType's `FT_Load_Glyph` takes one glyph index, and its slot holds one glyph at a time.
[^outline]: `/opt/homebrew/include/freetype2/freetype/ftimage.h:351-362` (`FT_Outline`: `n_contours`, `n_points`, `FT_Vector* points`, `unsigned char* tags`, `unsigned short* contours`, `flags`) and `:474-481` (`FT_CURVE_TAG_ON` 1, `_CONIC` 0, `_CUBIC` 2, read through a mask of 3); `:390-393` (`FT_OUTLINE_EVEN_ODD_FILL`: "By default, outlines are filled using the non-zero winding rule"); `freetype.h:2149-2154` ("To get unrounded font units, don't use FT_LOAD_NO_SCALE but load the glyph with FT_LOAD_NO_HINTING and scale it, using the font's units_per_EM value as the ppem"). `php-io-extensions/freetype/stubs/FT_Glyph.stub.php`: `FT_Outline` has `pointer()` and `fromPointer()` only. `freetype/AGENTS.md` rule 5: "a pointer field an `int` address".
[^plug]: `jovian/venusian-fontconfig/src/Providers/VenusianFontconfigServiceProvider.php` (`app('typography.catalogs')->extend($name, $make)` in `boot()`), the same in `venusian-harfbuzz` and `venusian-freetype`, and each one's `composer.json` (`extra.venusian.providers`).
[^uax9]: https://www.unicode.org/reports/tr9/ (read 2026-12-04): "first, the text in the paragraph is broken into lines, then the resolved embedding levels are used to reorder the text of each line for display"; "The accumulated widths of those glyphs (in logical order) are used to determine line breaks. For each line, rules L1 – L4 are used to reorder the characters on that line."
[^language]: Run 2026-12-04 with HarfBuzz's `hb-shape` on `/System/Library/Fonts/SFCompactItalic.ttf`, script `cyrl`, text `бгдпт`: language `ru` gives `becyrillic` with an advance of 1301, `sr` gives `uni0431.SRB` with 1286.
[^unibreak]: `linebreak.h` of libunibreak, read 2026-12-04 at 8.0 under `/opt/homebrew/include`: `void set_linebreaks_utf8(const utf8_t *s, size_t len, const char *lang, char *brks)`, its only output the caller's `brks`; the library has no call that allocates. `php-io-extensions/unibreak/AGENTS.md` rules 2 and 5: "the caller gives the address the breaks are written to", and the extension "never allocates, copies or frees it".
