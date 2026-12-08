---
type: Design
title: The Typography component, features and lines
description: The design for Surface\Typography, a draft, seventh part - stage 13, OpenType features an author turns on or off, stroked glyphs, justified lines, hyphenated words and vertical text. What mature libraries do, what a font, a shaper, a painter, the typesetter and a typeset text gain for each, the hyphenator role, the writing modes, what is refused, what each package changes, the tests and the build order.
tags: [topside, rendering, typography, fonts, design]
status: draft
generated: { by: claude-fable/5.2, at: 2026-12-07T23:50:00Z }
sources:
  - id: code
    resource: src/Surface/Typography/TextSetter.php
    title: TextSetter, TextQueries, PlacedRun, TypesetLine, Caret, Font, ShapedMemory, the Typesetter and FontShaper contracts, Painter and both painters at 4b6c46f; read 2026-12-07
  - id: implementers
    resource: ../../jovian/venusian-harfbuzz/src/HarfBuzzFontShaper.php
    title: The packages that implement FontShaper, ShapedRun, FontFace, GlyphRun and OrderedText; the 51 files of jovian that name TextAlignment; read 2026-12-07
  - id: bindings
    resource: ../../php-io-extensions/harfbuzz/stubs/hb_shape.stub.php
    title: ext-harfbuzz - hb_shape() with a list of hb_feature_t, hb_buffer_set_direction() and HB_DIRECTION_TTB, all bound; read 2026-12-07
  - id: harfbuzz
    resource: https://harfbuzz.github.io/shaping-opentype-features.html
    title: HarfBuzz - OpenType features, and hb_feature_t and hb_direction_t in hb-common; read 2026-12-07
  - id: opentype
    resource: https://learn.microsoft.com/en-us/typography/opentype/spec/features_uz
    title: OpenType 1.9.1 - the vert and vrt2 features, vmtx and VORG; read 2026-12-07
  - id: uax50
    resource: https://www.unicode.org/reports/tr50/
    title: UAX 50, Unicode Vertical Text Layout - the Vertical_Orientation values; VerticalOrientation.txt at 17.0.0; read 2026-12-07
  - id: css
    resource: https://www.w3.org/TR/css-writing-modes-4/
    title: CSS Writing Modes Level 4 - vertical-rl, vertical-lr, text-orientation mixed and the dominant baseline; CSS Text Level 3, section 5.3; read 2026-12-07
  - id: pango
    resource: https://docs.gtk.org/Pango/method.Layout.set_justify.html
    title: Pango - Layout.set_justify, Layout.set_justify_last_line and Gravity; read 2026-12-07
  - id: patterns
    resource: https://raw.githubusercontent.com/hyphenation/tex-hyphen/master/hyph-utf8/tex/generic/hyph-utf8/patterns/txt/hyph-en-us.pat.txt
    title: hyph-utf8's pattern and exception files for US English, and the README of the Hyphen library; read 2026-12-07
---
This is the seventh part of [the Typography design](/design/typography.md): the detail of stage 13 of [its stages](/design/typography-build.md#stages), the last.

# Status: draft

Written for Angel to read on 2026-12-07, with the parts for stages [11](/design/typography-color.md) and [12](/design/typography-fitted.md). Nothing on this page is built. Its proposals are 59 to 66 of [Proposals to approve](/design/typography-build.md#proposals-to-approve). It is held to [the rules every part is held to](/design/typography-color.md#the-rules-every-part-is-held-to), and says where each bears.

Three of those rules shape every section here. No call is added to `FontShaper`, `ShapedRun`, `FontFace`, `GlyphRun`, `OrderedText` or a reader's contract, since packages implement them:[^implementers] what one of them gains is a contract of its own. `TextAlignment` gains no case, since 51 files of the toolkit packages name it. And `Typesetter`, which topside's drivers alone implement, gains calls directly.

# What it is

Five things a paragraph can ask for that it cannot today:

1. **Features.** A font's small capitals, old-style figures or stylistic sets turned on, or its ligatures turned off.
2. **Stroked glyphs.** Text drawn as its outline's stroke.
3. **Justified lines.** Each line stretched to the width.
4. **Hyphenated words.** A word divided at a line's end, with a hyphen.
5. **Vertical text.** Lines that run down the page, as Japanese and Chinese are set.

```php
$small = $body->with(['smcp' => 1, 'liga' => 0]);

$set = Typography::setStyled($text, 'en-us', width: 320.0, justify: true, hyphenate: true);

$tall = Typography::set($japanese, $mincho, 'ja', width: 400.0, mode: WritingMode::VERTICAL_RIGHT_TO_LEFT);
$tall->draw($painter, $ink);          // lines down the page, the first at the right
$tall->stroke($painter, $ink, $pen);  // the same runs, stroked
```

# Features

**What mature libraries do.** "By default, HarfBuzz activates several of these features on every text run." An author changes that with a list: "You can adjust the set of features that HarfBuzz applies to a buffer by supplying an array of hb_feature_t features", each a tag and a value, "0 disables the feature, non-zero (usually 1) enables the feature."[^harfbuzz]

**Proposed.**

* **A font carries its features.** `Font` gains `features`, a map of a four-letter tag to a whole number at or above 0, and `with(array $features): static`, the same font with these over what it had. `key()` takes them in, so a kept paragraph and a styled text's spans tell two fonts apart by them. A span of small capitals inside a sentence is a span in a font with `smcp`, and is cut before shaping as any font is.
* **A shaper takes them through a contract of its own,** `Surface\Contracts\Typography\FeatureShaper`, implemented as well:

    ```php
    interface FeatureShaper
    {
        /**
         * As FontShaper::shape(), with the features an author set, over the shaper's own defaults for the range, and
         * for an upright part of a vertical line when $vertical.
         *
         * @param array<string, int> $features a tag to its value: 0 for off, 1 for on, more for an alternate
         */
        public function shapeWith(string $text, int $from, int $to, FontSource $source, float $size, TextDirection $direction, ?string $script, string $language, array $features, bool $vertical): ShapedRun;
    }
    ```

* **The setter calls `shapeWith()` of a `FeatureShaper`, and `shape()` of any other.** A font with features, or a vertical line, over a shaper that is not one is refused with its class.
* **The `harfbuzz` shaper** hands each as an `hb_feature_t` over the whole buffer to `hb_shape()`, which its extension binds with the list.[^bindings] A tag's number is worked from its four bytes in PHP, four scalars.
* **Topside's `c` and `php` shapers** take the list where they collect a font's lookups: a feature set to 0 is left out of the defaults, one set above 0 is added, and its value picks the alternate of an Alternate Substitution.

# Stroked glyphs

A run's outline is a path, and `Painter::stroke()` takes a path. But a recorder strokes only a path it made itself: the `c` painter refuses one that is not its own.[^code] So a stroked run is recorded as a run.

**Proposed.**

| Contract | Where | What it holds |
|---|---|---|
| `GlyphStrokePainter` | `Contracts\Graphics` | `strokeGlyphs(GlyphRun $run, Paint $paint, StrokeStyle $stroke): static`; both recorders' painters implement it as well |
| `GlyphStrokeReader` | `Contracts\Graphics` | `strokeGlyphs(GlyphRun $run, Paint $paint, StrokeStyle $stroke): void`; a reader that draws stroked runs implements it as well |
| `StrokedGlyphEngine` | `Contracts\Engines` | no call: an engine whose reader is a `GlyphStrokeReader` |

* **`TypesetText::stroke(Painter $painter, Paint $paint, StrokeStyle $stroke): void`** records every run stroked, in its span's paint or in `$paint`, as `draw()` records them filled. A painter that is not a `GlyphStrokePainter` is refused with its class.
* **An engine strokes the run's outline,** for each fill rule `outline()` answers, with the stroke its library already draws a path's with. A run with no outline, a bitmap face's or a color glyph's, has nothing to stroke and is passed over; that is the font's and not the engine's, and nothing is reported.
* **A reader that is not a `GlyphStrokeReader`** is passed over for the call, as a reader that is not a `GlyphReader` is for a run. `DrawList::strokedRuns(): bool` says whether a list holds one, and for an engine that is a `GlyphEngine` and not a `StrokedGlyphEngine` the pipeline adds `RunCapability::STROKES`, `'glyph-strokes'`, to what was missed: the enum [stage 11](/design/typography-color.md#what-a-run-and-an-engine-gain) adds, which no package matches on.
* **`ext-drawlist`** gains the instruction, and both recorders give the same program for it.

# Justified lines

**What mature libraries do.** Pango keeps it beside alignment, as a switch: it "Sets whether each complete line should be stretched to fill the entire width of the layout", and "Stretching is typically done by adding whitespace". The last line is left alone unless asked: `set_justify_last_line`'s "default value is FALSE."[^pango]

**Proposed.** `justify: true` on `Typography::set()` and `setStyled()`. `TextAlignment` is not touched.

* **Which lines.** Every line of a paragraph but its last, and but one that ends where a line must. Those, and every line of a text set with no width, are aligned as `$alignment` says.
* **Where a line stretches.** At each space, U+0020 or U+00A0, that is a cluster of its own and is not in the line's hanging end. A line with none is aligned.
* **How much.** The width less the line's content, shared equally among those spaces. A line wider than the width is not shrunk.

The typesetter gains two calls:

```php
/** How many of the run's clusters in bytes $from up to $to are one space, U+0020 or U+00A0. */
public function gaps(string $text, ShapedRun $run, int $from, int $to): int;

/** Bytes $from up to $to of the run as a run of its own, each such space's advance wider by $each drawing units. */
public function spread(string $text, ShapedRun $run, int $from, int $to, float $each): ShapedRun;
```

* **The spread run is a `ShapedRun`,** in memory the typesetter owns, copied natively. So `place()`, `advance()`, `reach()` and `stop()` take it as they take any run: a justified line's carets, boxes and points need no rule of their own, and a `PlacedRun`'s `shaped` is the spread run.
* **The setter counts in a line's parts:** `gaps()` once for each part of a justified line, and `spread()` once for each part that has one.

# Hyphenated words

**What mature libraries do.** A word divided at a line's end shows it, "usually by inserting a hyphen, U+2010".[^css] Where a word may divide is found from patterns written for a language: the Hyphen library is a "hyphenation library to use converted TeX hyphenation patterns", and asks its caller to "convert your words to lowercase before hyphenation".[^patterns] The patterns' own source is hyph-utf8, a file of patterns and a file of exceptions for a language: `hyph-en-us.pat.txt` begins `.ach4`, `.ad4der`, and `hyph-en-us.hyp.txt` begins `as-so-ciate`.[^patterns]

**Proposed.** Two things, the first of which needs no patterns.

**A soft hyphen shows.** U+00AD is where an author says a word may divide. The line breaker already lets a line end after it, and nothing is drawn there today. From this stage a line that ends after one ends with a hyphen. This is always on.

**`hyphenate: true`** also divides words at the points a hyphenator finds.

## The hyphenator

A role of its own, as the line breaker is: `Surface\Contracts\Typography\Hyphenator`, an eighth manager `typography.hyphenators`, the config key `typography.hyphenator`, and topside's `c`, `php` and `auto` drivers.

```php
interface Hyphenator
{
    /**
     * Writes one byte for each byte of the UTF-8 text into memory the typesetter made, and answers the byte value
     * that says a word may be divided after that byte. A language it has no patterns for gets none.
     */
    public function hyphens(string $text, string $language, BreakMemory $into): int;
}
```

* **No library's package registers one,** as none does on the typesetter or the rasterizer. The Hyphen library takes one prepared word a call, so a package over it would find each word and fold its case in PHP, a step for every word of a text, which no driver here does.
* **Patterns are files an application ships,** in hyph-utf8's two forms, named in `typography.hyphenation`: a language tag to its patterns file, its exceptions file where it has one, and its `left` and `right`, the fewest characters a word keeps before and after a point. Those two are the patterns' own, which hyph-utf8 gives in each language's header: US English's are "left: 2" and "right: 3".[^patterns] An entry without them is refused: patterns divide wrongly at numbers they were not made for. Topside ships none: each language's file has a license of its own. A text's language is matched by its whole tag in lower case, then with its last subtag dropped, and so on; a language with no entry is not hyphenated and not refused.
* **The steps,** for each word of the paragraph, in one native call for the paragraph:
    1. A word is a run of characters whose general category is a letter or a mark. A word with any other character in it, a digit or an apostrophe, is two words.
    2. Its characters are brought to lower case by Unicode's simple mapping, from `UnicodeData.txt`, which both repositories keep.
    3. A word the exceptions file lists divides where the file's hyphens are, and nowhere else.
    4. Any other word is set between two full stops, and every pattern found in it lays its digits between its letters, the larger digit staying where two meet. An odd digit is a point.
    5. A point with fewer than the language's `left` characters before it in the word, or fewer than its `right` after it, is dropped.
* **A paragraph's points are found once,** the first time it is set with `hyphenate`, and kept with its `ShapedParagraph`, as its caret stops are.
* **The `php` hyphenator** uses nothing of `ext-letters` (rule 2). It reads the files into a table in FFI memory once, walks the text's bytes, and writes each point in place at the memory's address, with scalars alone in PHP (rules 1 and 5).

## Fitting with hyphens

The typesetter gains one call beside `fit()`:

```php
/**
 * As fit(), with a line also ending after a byte $hyphens marks with $hyphen, or after a soft hyphen the breaker
 * lets it end after, when the line and its run's hyphen are within $width. A point inside a cluster is passed over.
 *
 * @param BreakMemory|null $hyphens null for soft hyphens alone
 * @param list<float> $widths for each run, how far its font's hyphen advances
 * @return list<array{int, bool}> where each line ends, and whether it ends with a hyphen
 */
public function fitHyphenated(string $text, array $runs, BreakMemory $breaks, BreakValues $values, ?BreakMemory $hyphens, int $hyphen, array $widths, float $width): array;
```

* **The setter calls it** when `hyphenate` is on or the paragraph holds U+00AD, which it finds in its own string; else `fit()`, as today.
* **A font's hyphen** is U+2010 shaped in that font's face at its size, and U+002D where the face lacks it; shaped once for a font and kept with the paragraph. Its advance is that font's entry in `$widths`.
* **A line that ends with a hyphen** gains one `PlacedRun` of the hyphen's glyphs, beside the run that holds the line's last byte, on the side that run's text runs toward. It holds no bytes: its `from` and `to` are the line's end. Stage 10's calls need no change for it: a run of no bytes has no caret and no box, and a point over it answers the line's end.
* **The line's width takes the hyphen in,** for alignment and for justifying.

# Vertical text

**What mature libraries do.**

* **A vertical line mixes two orientations,** and Unicode says which character takes which. `U`: "Characters which are displayed upright, with the same orientation that appears in the code charts." `R`: "Characters which are displayed sideways, rotated 90 degrees clockwise compared to the code charts." `Tu` and `Tr` need "a different glyph than in the code charts".[^uax50] CSS sets by it: "typeseting it upright if its orientation property is `U`, `Tu`, or `Tr`", and "typesetting it sideways (90° clockwise from horizontal) if its orientation property is `R`."[^css]
* **A vertical layout is a horizontal one, turned.** Pango: "the layout is rotated using a non-identity `PangoMatrix`, and then glyph orientation is controlled using `PangoGravity`", whose `EAST` is "Glyphs are rotated 90 degrees counter-clockwise."[^pango]
* **An upright glyph is shaped for a vertical line.** HarfBuzz's `HB_DIRECTION_TTB`: "Text is set vertically from top to bottom", and: "If the text direction is vertical, HarfBuzz applies the `vert` feature by default", which "Transforms default glyphs into glyphs that are appropriate for upright presentation in vertical writing mode." A font gives each glyph "the advance height and the top sidebearing" in `vmtx`.[^harfbuzz][^opentype]
* **Lines go either way across the page.** `vertical-rl`: "Right-to-left block flow direction." `vertical-lr`: "Left-to-right block flow direction." And they are centered on one another: "the central baseline is used as the dominant baseline when text-orientation is mixed or upright".[^css]

**Proposed.** `Surface\Contracts\Typography\WritingMode`: `HORIZONTAL = 'horizontal'`, `VERTICAL_RIGHT_TO_LEFT = 'vertical-rl'` and `VERTICAL_LEFT_TO_RIGHT = 'vertical-lr'`, taken by `Typography::set()` and `setStyled()` as `mode`.

## A vertical text is set as lines, then turned

Everything the setter does today it does in line coordinates: x along the line, y across it. A vertical text is set in those same coordinates, by the same steps: ordered, shaped, broken at `$width`, which is how long a line may be, hyphenated, justified, its lines stacked. Then the whole text is turned a quarter turn clockwise. A sideways character needs nothing more: set as horizontal text and turned with its line, it lies on its side, clockwise, as Unicode's `R` asks.

What differs is the upright characters, the line's box, the stacking, and what a typeset text answers.

## Upright parts

* **The typesetter says which bytes stand upright,** in one native call for a paragraph:

    ```php
    /** @return list<array{int, int}> The byte ranges whose characters stand upright in a vertical line. */
    public function upright(string $text): array;
    ```

    A character is upright when its `Vertical_Orientation` is `U`, `Tu` or `Tr`, from `VerticalOrientation.txt` at 17.0.0, which both repositories add. A mark takes the orientation of the character it follows.
* **The setter cuts each stretch at them,** as it cuts at a font, and shapes an upright part with `shapeWith()` and `$vertical` true, top to bottom whatever its stretch's direction. Its place among its neighbors on the line is its stretch's.
* **`ShapedMemory` gains `vertical`,** false unless a shaper says so, after `owner`, so a `ShapedMemory` made today is made the same. For a vertical run the typesetter takes each glyph's advance along the line from its y advance, in `advance()`, `fit()`, `fitHyphenated()`, `gaps()`, `spread()`, `reach()` and `stop()`. `place()` reads both advances and both offsets already and does not change.
* **The `harfbuzz` shaper** sets `HB_DIRECTION_TTB` on its buffer, which its extension binds, and hands over HarfBuzz's positions where they lie, with `vertical` true.[^bindings]
* **Topside's `c` and `php` shapers** apply `vert` among their defaults, and read `vhea`, `vmtx` and `VORG`: a glyph's advance is its advance height, and its origin is the middle of its width and its vertical origin's height. A face with no `vmtx` advances by its ascent and descent, and one with no `VORG` has its origin at its ascent.
* **An upright run is turned back.** Its glyphs are placed in a frame of their own, where they stand upright and run down. `PlacedRun` gains `turn`, a `Matrix` or null: for an upright run, a quarter turn counter-clockwise that takes its frame's point `(x, y)` to `(left + y, center - x)` of the line, `center` being the line's central line. Turned with its line, the run stands upright again.

## A line's box

In a vertical text a line's parts are centered on one another. Each part reaches half of its face's ascent, descent and line gap, at its size, to each side of the line's central line; the line is as thick as twice the largest. `TypesetLine::baseline` is that central line. A sideways run's own baseline lies below it by half of its ascent less its descent, so the run's box is centered. An upright run's glyphs are centered on it by their origins.

## Stacking, and the text's turn

* **`VERTICAL_RIGHT_TO_LEFT`** stacks lines down, as horizontal text does. **`VERTICAL_LEFT_TO_RIGHT`** stacks them up: each next line lies above the one before, in line coordinates.
* **The text's turn** takes a point `(x, y)` of its lines to `(thickness - y, x)`, `thickness` being all the lines' together. So the first line of the one mode is at the right and of the other at the left, and both read down. `TypesetText` gains `turn`, a `Matrix`, or null for horizontal text.
* **`TypesetText::width` and `height`** are the turned text's: its lines' thickness, and the width it was set in, or its longest line. `TypesetLine`'s and `PlacedRun`'s numbers stay in line coordinates, in every mode.
* **`draw()` and `stroke()` turn.** Each records the text's turn, then each run, under its own turn where it has one, then puts the painter back. An application that records `runs()` itself applies both. An engine draws a turned run as it draws any run under a transform.
* **Alignment** is along the line: `LEFT` is the top of a vertical line and `RIGHT` its bottom.

## Points and carets

Stage 10's calls take and answer the turned text's coordinates, from its top-left, as they do for horizontal text. `TextQueries` puts a point through the turn's inverse before its steps, and a caret and each box through the turn after them.

* **A caret in vertical text lies across its column.** `Caret` gains `width`, 0 for horizontal text. In vertical text its `height` is 0 and its `width` its line's thickness.
* **A box turned a quarter turn is a box.**
* **`stopLeft()` is toward the top of a vertical line and `stopRight()` toward its bottom,** which are left and right along the line.
* **A line is found by its place across the text** in either stacking.

# What is refused

| What | Where | Refusal |
|---|---|---|
| A feature tag that is not four printable ASCII characters, or a value below 0 | `Font` | names it |
| A font with features, or a vertical mode, over a shaper that is not a `FeatureShaper` | `setStyled()` | names the shaper's class |
| A painter that is not a `GlyphStrokePainter` | `TypesetText::stroke()` | names its class |
| `hyphenate` with no hyphenator registered | `setStyled()` | lists what is registered, as every manager does |
| An entry with no `left` or `right`; a patterns or exceptions file that does not exist, is not UTF-8, or has a line that is no pattern | the hyphenator, when it is made | names the file and the line |
| Text that is not UTF-8, memory shorter than the text or at address 0 | `Hyphenator::hyphens()` | as `breaks()` refuses them |
| A range that is not the run's; an `$each` that is not finite; a `$widths` that is not one number for each run | `gaps()`, `spread()`, `fitHyphenated()` | names them |

All are a `TypographyException`.

# What each package changes

| Package | What changes |
|---|---|
| `venusian/topside` | `FeatureShaper`, `Hyphenator`, `WritingMode`, `GlyphStrokePainter`, `GlyphStrokeReader`, `StrokedGlyphEngine`, `RunCapability::STROKES`; `Font`'s features; `ShapedMemory::$vertical`; the typesetter's four calls in both drivers; the `c` and `php` shapers as `FeatureShaper`s; the hyphenators manager and its `c` and `php` drivers; `typography.hyphenator` and `typography.hyphenation`; `TextSetter`'s new steps; `PlacedRun::$turn`, `TypesetText::$turn` and `stroke()`, `Caret::$width`; `TextQueries` through the turn; `strokeGlyphs()` in both painters; `DrawList::strokedRuns()` and the pipeline's report; the tools' orientation and lower-case tables |
| `ext-letters` | features and vertical shaping in its shaper, with `vhea`, `vmtx` and `VORG`; the typesetter's four calls and a vertical run's advances; the hyphenator; the two tables; each one's steps in its bundle |
| `ext-drawlist` | the `strokeGlyphs` instruction, and whether a picture or a group's tree holds one |
| `jovian/venusian-harfbuzz` | its shaper a `FeatureShaper` |
| `jovian/venusian-blend2d`, `-pluto`, `-thor`, `-lvgl` | each engine a `StrokedGlyphEngine`, its reader a `GlyphStrokeReader` |
| every other | nothing. No library's extension gains a binding: `hb_shape()`'s feature list and `HB_DIRECTION_TTB` are bound. The font, breaker and orderer packages do not change: a vertical line's orientation is the typesetter's to say, so any orderer serves |

# Tests

Each case runs for the `c` and `php` drivers of its role. Memory is read with ext-posi, and no test uses FFI (rule 1).

* **Features.** A fixture font with `liga` and `smcp`: with `liga` at 0 the ligature is two glyphs; with `smcp` at 1 the small capital is chosen; a value of 2 picks the second alternate; two fonts that differ by a feature are two spans and two kept paragraphs; a shaper that is not a `FeatureShaper` is refused for a font with features and shapes one with none.
* **Stroked.** Both recorders give the same program for `strokeGlyphs()`; a reader that is not a `GlyphStrokeReader` is handed every other call; a pipeline to an engine that is not a `StrokedGlyphEngine` says `RunCapability::STROKES` was missed, once; a bitmap face's run is passed over. Each engine package's suite strokes a run and reads chosen pixels.
* **Justified.** A line of three words is as wide as the width, its two spaces wider by half the slack each; a paragraph's last line, a line that must end, and a line with no space are aligned; hanging spaces are not counted; a caret after the second word is at the spread run's place for it, and `position()` of that place answers it.
* **Hyphenated.** Patterns the suite writes: a word's points are where the digits worked by hand say; an exception overrides them; the entry's `left` and `right` are kept clear, and an entry with neither is refused; a word with a digit is not divided; a language with no entry is not hyphenated. A line ends at a point when the word's first part and the hyphen are within the width, and not when the hyphen is past it; it ends with a hyphen run of no bytes in the font of the byte before; a soft hyphen shows with `hyphenate` off; a point inside a ligature's cluster is passed over.
* **Vertical.** A line of two ideographs, a Latin word and an ideograph: three parts, the first and last upright with a turn and the middle with none; an upright run's advance along the line is its glyphs' advance heights; each mode's first line is on its side of the text; `draw()` records the text's turn and each run's; a point in the turned text answers the place whose caret is there; a caret's `width` is its line's thickness; a face with no `vmtx` advances by its ascent and descent.
* **Together.** A vertical, justified, hyphenated paragraph of two fonts sets, and every stop's caret and point agree.
* **The `c` and `php` drivers answer the same bytes** for every case.

# Build order

Each of the five is built and committed by itself, in this order, since each later one is set through what the earlier ones made.

1. **Features:** `Font`, `FeatureShaper`, both shapers, then `jovian/venusian-harfbuzz`.
2. **Stroked glyphs:** the contracts, `ext-drawlist`, both recorders, `TypesetText::stroke()`, the pipeline's report, then the four engine packages.
3. **Justified lines:** `gaps()` and `spread()` in `ext-letters` and both typesetters, then the setter.
4. **Hyphenated words:** the soft hyphen and `fitHyphenated()`; then the hyphenator in `ext-letters` and in PHP, its manager and config, and the setter.
5. **Vertical text:** the orientation table and `upright()`; vertical shaping in `ext-letters` and both shapers, with `ShapedMemory::$vertical` and the typesetter's reading of it; `jovian/venusian-harfbuzz`; the line's box, the stacking and the turns in the setter; `TextQueries` through the turn.
6. **The first part of this design** takes the new contracts and classes in its tables.

[^code]: `src/Surface/Graphics/Drivers/C/CPainter.php:95`, `stroke()`: `if (! $path instanceof CPath || $path->maker !== $this->maker)`. `src/Surface/Typography/TextSetter.php`, `PlacedRun.php`, `Caret.php`, `TextQueries.php`; `src/Surface/Typography/Font.php`, `key()`; `src/Surface/NutsAndBolts/ShapedMemory.php`, whose last parameter is `owner`.
[^implementers]: `jovian/venusian-harfbuzz/src/HarfBuzzFontShaper.php` and `HarfBuzzShapedRun.php`, `jovian/venusian-freetype/src/FreeTypeFontFace.php`, `jovian/venusian-sheenbidi/src/SheenBidiOrderedText.php`, and the anonymous `FontFace`, `ShapedRun` and `GlyphRun` classes of each engine package's `tests/Support/fonts.php`. `grep -rl TextAlignment jovian` names 51 files.
[^bindings]: `php-io-extensions/harfbuzz/stubs/hb_shape.stub.php`: `final class hb_feature_t` with `tag`, `value`, `start` and `end`, and `hb_shape(hb_font_t $font, hb_buffer_t $buffer, ?array $features, int $num_features): void`; `hb_buffer_set_direction(hb_buffer_t $buffer, int $direction): void` and `HB_DIRECTION_TTB`.
[^harfbuzz]: https://harfbuzz.github.io/shaping-opentype-features.html and https://harfbuzz.github.io/harfbuzz-hb-common.html (`hb_feature_t`, `HB_FEATURE_GLOBAL_START`: "Special setting for hb_feature_t.start to apply the feature from the start of the buffer."; `HB_DIRECTION_TTB`).
[^opentype]: https://learn.microsoft.com/en-us/typography/opentype/spec/features_uz (`vert`), `/vmtx` ("The vMetrics array contains two values for each entry. These are the advance height and the top sidebearing") and `/vorg` ("This optional table specifies the y coordinate of the vertical origin of every glyph in the font.").
[^uax50]: https://www.unicode.org/reports/tr50/, revision 35, read at Unicode 18.0.0; the tables are written from `https://www.unicode.org/Public/17.0.0/ucd/VerticalOrientation.txt`, whose default is `R`.
[^css]: https://www.w3.org/TR/css-writing-modes-4/, the values of `writing-mode` and sections 4.2 and 5.1.2; https://www.w3.org/TR/css-text-3/, section 5.3.
[^pango]: https://docs.gtk.org/Pango/method.Layout.set_justify.html, `method.Layout.set_justify_last_line.html` and `enum.Gravity.html`.
[^patterns]: `hyph-en-us.pat.txt` and `hyph-en-us.hyp.txt` under https://raw.githubusercontent.com/hyphenation/tex-hyphen/master/hyph-utf8/tex/generic/hyph-utf8/patterns/txt/; https://raw.githubusercontent.com/hunspell/hyphen/master/README. `hyph-en-us.tex`, beside them under `patterns/tex/`, has in its header `hyphenmins:`, `typesetting:`, `left: 2`, `right: 3`.
