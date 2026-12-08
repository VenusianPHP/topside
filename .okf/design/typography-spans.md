---
type: Design
title: The Typography component, spans
description: The design for Surface\Typography, third part, approved and built - stage 9, several fonts and paints in one paragraph. What mature libraries do, offsets as bytes of the text given, a styled text, how it is set, clusters kept whole, what setStyled() answers, what is refused, what each package changes, the tests and the build order. The fourth part, typography-points.md, is stage 10.
tags: [topside, rendering, typography, fonts, design]
status: stable
generated: { by: claude-fable/5.2, at: 2026-12-07T23:30:00Z }
sources:
  - id: setter
    resource: src/Surface/Typography/TextSetter.php
    title: TextSetter as it stands at 54c72e9 - set(), shapeParagraph(), fallback(), lines(), hangingFrom(), place(), keepNewGlyphs(); read 2026-12-07
  - id: values
    resource: src/Surface/Typography/TypesetText.php
    title: TypesetText, TypesetLine, ShapedParagraph, ShapedPiece and Font; GlyphRun, TypesetRun, GlyphMemory, ShapedMemory, BreakMemory and BreakValues; read 2026-12-07
  - id: fit
    resource: ../../php-io-extensions/letters/src/setting.c
    title: lt_fit(), lt_advance() and lt_place() in ext-letters, and stubs/LetterShaped.stub.php; read 2026-12-07
  - id: painter
    resource: src/Surface/Contracts/Graphics/Painter.php
    title: Painter::glyphs(GlyphRun, Paint) and the Paint contract in Contracts\NutsAndBolts; read 2026-12-07
  - id: pango
    resource: https://docs.gtk.org/Pango/method.Layout.xy_to_index.html
    title: Pango - Layout.xy_to_index, Layout.get_cursor_pos, Layout.index_to_pos, Layout.move_cursor_visually, LogAttr, GlyphItem.apply_attrs, GlyphString.index_to_x and x_to_index; read 2026-12-07
  - id: skia
    resource: https://raw.githubusercontent.com/google/skia/main/modules/skparagraph/include/Paragraph.h
    title: Skia's SkParagraph - Paragraph.h, DartTypes.h and ParagraphBuilder.h; read 2026-12-07
  - id: dwrite
    resource: https://learn.microsoft.com/en-us/windows/win32/api/dwrite/nf-dwrite-idwritetextlayout-setdrawingeffect
    title: DirectWrite - IDWriteTextLayout::SetDrawingEffect, HitTestPoint and HitTestTextRange; read 2026-12-07
  - id: qt
    resource: https://doc.qt.io/qt-6/qtextlayout.html
    title: Qt 6 - QTextLayout (setFormats, FormatRange, isValidCursorPosition, nextCursorPosition, previousCursorPosition, leftCursorPosition, rightCursorPosition) and QTextLine (xToCursor, cursorToX); read 2026-12-07
  - id: css
    resource: https://www.w3.org/TR/css-text-3/#boundary-shaping
    title: CSS Text Module Level 3, sections 1.4 and 7.3, Shaping Across Element Boundaries; read 2026-12-07
  - id: uax14
    resource: https://www.unicode.org/reports/tr14/tr14-55.html
    title: UAX 14 revision 55, Unicode Line Breaking Algorithm, for Unicode 17.0.0 - rule LB5; read 2026-12-07
  - id: harfbuzz
    resource: https://harfbuzz.github.io/clusters.html
    title: HarfBuzz - Clusters, and Working with HarfBuzz clusters; read 2026-12-07
---
This is the third part of [the Typography design](/design/typography.md): the detail of stage 9 of [its stages](/design/typography-build.md#stages). The second part is [drawing and build](/design/typography-build.md), and the fourth, [points and characters](/design/typography-points.md), is stage 10.

# Status: built

Written for Angel to read on 2026-12-07, at his asking: "Can you please build a design for steps 9 and 10?" He approved it and had it built the same day: `cluster()` in `ext-letters` is committed as `83fe1da`, and topside's part as `4b6c46f`. Its proposals, 34 to 39 of [Proposals to approve](/design/typography-build.md#proposals-to-approve), are each marked approved there. Each line about a library was read in its own documentation or header. The page was read against `4b6c46f` on 2026-12-07, line by line, and says what that code does; the one thing of this page the code lacks is under [Stage 9's tests](#stage-9s-tests). What was run is in [what the code holds today](/design/typography-build.md#what-the-code-holds-today); nothing was run on Linux.

Where the page says "today" it means the code at `54c72e9`, which this stage changes: seven roles, each with its drivers. Where it says "both typesetters" or "every line breaker" it means every driver of that role answers the call; how a driver reaches its steps is that driver's, as it is for `fit()`.

# Stage 9: several fonts and paints in one paragraph

## What it is

A text whose parts differ in font, size or paint, set as one paragraph: lines break across the parts, a line is as tall as its tallest part, and the bidirectional order is worked out over the whole paragraph. Today `Typography::set()` takes one `Font` for the whole text and answers runs with no paint, so a bold word inside a sentence cannot be set.[^setter]

## What mature libraries do

| Library | How a text takes several styles | How a paint comes back |
|---|---|---|
| DirectWrite | Each setter takes a range: `SetDrawingEffect(effect, textRange)`, "The text range to which this change applies." | The effect is "Application-defined drawing effects that apply to the range", and "This data object will be passed back to the application's drawing callbacks for final rendering."[^dwrite] |
| Qt | `QTextLayout::setFormats()` takes `FormatRange`s: "used to apply extra formatting information for a specified area in the text layout's content", each a `start`, a `length` and a `format`.[^qt] | in the format |
| Pango | A text and a list of attributes, each over a byte range. A shaped item is split by them afterwards: "Splits a shaped item (`PangoGlyphItem`) into multiple items based on an attribute list."[^pango] | in the item's attributes |
| Skia | A builder: "Push a style to the stack. The corresponding text added with AddText will use the top-most style."[^skia] | in the style |

Three things follow, and this stage takes each.

* **A style is a range of the text.** Three of the four take ranges; Skia's builder appends pieces and comes to the same thing. This stage has both ways in, over one form.
* **The layout does not read a paint.** DirectWrite's is the clearest case: an object the layout carries over a range and hands back with the glyphs. `Painter::glyphs($run, $paint)` already takes its paint beside the run,[^painter] so a paint rides with a range of the text and comes back beside each run.
* **A change of paint does not cut shaping.** CSS: "Text shaping must not be broken across inline box boundaries when there is no effective change in formatting, or if the only formatting changes do not affect the glyphs (as in applying text decoration)."[^css] Pango shapes first and splits by attributes after. So a font cuts a paragraph before it is shaped, and a paint cuts it after.

## Offsets are bytes of the text given

Every range in this component is a byte range, and from this stage on an application names ranges too. Pango does the same: `xy_to_index` converts "to the byte index to the character at that logical position."[^pango] So a byte offset has to mean the same thing to the application and to the setter.

It does not today. `TextSetter::set()` cuts paragraphs with `explode("\n", str_replace("\r", '', $text))`,[^setter] which removes every carriage return before anything is measured. After the first one, every offset inside the setter is one less than the application's.

Nothing is removed from the text. A paragraph is a range of it.

* **A paragraph ends before a line feed, before a carriage return and the line feed right after it, or before a carriage return alone.** The separator is in no paragraph: it is the bytes between one paragraph's last byte and the next one's first. A text of `n` separators has `n + 1` paragraphs, the last one empty when the text ends with a separator, as today.
* **What changes for an application** is a carriage return alone. Today it disappears and the text either side is joined on one line. From this stage it ends the paragraph. UAX 14's rule LB5 is: "Treat CR followed by LF, as well as CR, LF, and NL as hard line breaks."[^uax14] The text orderer already takes a carriage return and its line feed as one separator.[^setter]
* **Every other character a line must end after stays inside its paragraph,** as today. Unicode 17.0.0 gives seven characters a class a line must end after, BK, CR, LF or NL: U+000A to U+000D, U+0085, U+2028 and U+2029.[^uax14] Two are separators now, so five can be in a paragraph: U+000B, U+000C, U+0085, U+2028 and U+2029. They are shaped with their paragraph, the line breaker writes its "must" value after them, and `fit()` ends a line there. [Stage 10](/design/typography-points.md) calls these five the line-ending characters.
* **A paragraph keeps its first byte.** Ranges handed to the shaper, the orderer, the breaker and the typesetter stay bytes of the paragraph, as their contracts say; the setter adds the paragraph's first byte to make a byte of the text.

## A styled text

`Surface\Typography\StyledText`: a text and, for every byte of it, a font and a paint.

```php
$text = Typography::styled($body)                    // the base font; a base paint is optional
    ->add('Total: ')                                 // in the base font
    ->add('42', $body->at(18.0), $accent)            // its own font and paint
    ->add(' items');

$text->style(0, 5, paint: $muted);                   // bytes 0 up to 5 take a paint; their font stays

$set = Typography::setStyled($text, width: 320.0);
$set->draw($painter, $ink);                          // each run in its paint; $ink where a span has none
```

| Call | What it does |
|---|---|
| `__construct(Font $font, ?Paint $paint = null)` | an empty text with its base font and base paint |
| `add(string $text, ?Font $font = null, ?Paint $paint = null): static` | appends the text; a null font is the base font and a null paint the base paint |
| `style(int $from, int $to, ?Font $font = null, ?Paint $paint = null): static` | gives bytes `$from` up to `$to` the font, the paint or both; a null leaves what the bytes had. A later call is applied over an earlier one |
| `text(): string` | the whole text |
| `spans(): array` | the text as spans in order, each a first byte, a byte after the last, a `Font` and a paint or null: no gap, no overlap, and no two neighbors with the same font and the same paint |

* **Both calls answer the object they were called on,** as a `PathBuilder`'s do.
* **Two fonts are the same when their `key()` is equal; two paints when they are the same object.** `Paint` is an interface with no members,[^painter] so there is nothing else to compare. Two equal colors made twice are two spans and two runs, which draws the same.
* **A null paint is the paint handed in when the text is drawn.** A text with no paint anywhere is drawn in one paint, as today.
* **`Surface\Contracts\NutsAndBolts\Paint` is in the contracts component,** which the typography component already requires. Nothing of the graphics component is named.

`Typography` gains two calls and keeps `set()` as it is:

```php
public static function styled(Font $font, ?Paint $paint = null): StyledText;

public static function setStyled(
    StyledText $text,
    string $language = 'und',
    ?float $width = null,
    ?TextAlignment $alignment = null,
    TextDirection $direction = TextDirection::LEFT_TO_RIGHT,
): TypesetText;
```

`Typography::set($text, $font, ...)` is `setStyled()` of a styled text with that base font and that text added; it has no path of its own. `TextSetter` gains `setStyled()` the same way.

## How a styled text is set

The setter's steps, in order. Where a step is as today, it says so.

1. **Check.** The width as today. For each font of the text, once: its face is its source's, else the catalog's `match()` at the font's size; a face with fixed sizes that lacks the font's size is refused, as today, naming the font's bytes.
2. **Paragraphs,** as [above](#offsets-are-bytes-of-the-text-given). The spans are cut at each paragraph's ends.
3. **Order,** as today: `TextOrderer::order()` once for a paragraph, over its text. A font does not change a direction.
4. **Shape.** Each stretch the orderer answers is cut where the font changes, and each part is shaped with its font's face at its font's size. A paint does not cut. A part its face lacks glyphs for is shaped again with a fallback face, as today, asked of the catalog with that part's font: its request and its size.
5. **Breaks,** as today: one `breaks()` call for a paragraph. A font does not change where a line may end.
6. **Keep.** A shaped paragraph is kept by what it is kept by today and, in place of the one font's key, by each font range of the paragraph: its first byte, the byte after its last and its font's `key()`. Paints are not in the key, so a text set again with other paints shapes nothing.
7. **Fit,** as today: `fit()` over the paragraph's runs in the order of the text. Each run's advances are already in drawing units at its own size,[^fit] so parts of different sizes need nothing more.
8. **Lines,** as today: each line asked of the paragraph's `OrderedText`, its pieces in the order they are drawn.
9. **Cut at paints.** Each piece of a line is cut where the paint changes inside it. Each part is placed by one `place()` call and is one `GlyphRun`. The parts of a left-to-right piece are placed lowest bytes first, and those of a right-to-left piece highest bytes first, so they run left to right as they are drawn.
10. **Line boxes.** A line is as tall as the tallest face in it, each at its own part's size: its baseline is its top plus the largest ascent, and the next line starts below the largest descent and line gap. This is today's rule with the size taken from the part and no longer from the one font. A line with no characters takes the font of the byte at its paragraph's start; a paragraph at the text's end takes the font of the text's last byte; an empty text takes the base font.
11. **New glyphs,** as today, each run asked at its own size.

`ShapedPiece` gains its size, and `TextSetter::place()` and `keepNewGlyphs()` take the size from the piece.[^values]

## A cluster is never divided

A shaper's glyphs come in clusters: "a sequence of characters that needs to be treated as a single, indivisible unit."[^harfbuzz] A ligature is one: "When two letters form a ligature, however, they combine into a single glyph.", and: "They are then part of the same cluster and are treated as a unit by the shaping engine".[^harfbuzz] A paint can change between the two letters of a ligature, and a line can end there.

The typesetter already has a rule for the glyphs. `place()` and `advance()` take the glyphs whose cluster lies in the range, and `fit()` adds a cluster's whole width at its first byte,[^fit] so a cluster's glyphs go with its first byte. What is missing is the bytes: a run placed for bytes 0 up to 1 of `fi` draws both letters, and [stage 10](/design/typography-points.md) has to know that.

No cluster is divided between two placed runs. A cluster lies whole in the run that holds its first byte, with every byte of it, and takes that run's paint.

* **The typesetter gains one call:**

    ```php
    /**
     * The first byte of the cluster that holds byte $at, and the byte after its last.
     *
     * @return array{int, int}
     *
     * @throws TypographyException When $at does not lie in the run's bytes.
     */
    public function cluster(ShapedRun $run, int $at): array;
    ```

* **A run's clusters** are its glyphs' cluster values, each once, in rising order. A cluster's bytes run from its value up to the next larger value, or to the run's `to()` for the last. The first cluster's bytes start at the run's `from()`, whatever its value: a character whose glyph a shaper took out belongs to the cluster before it, and one at the run's start to the first.
* **A cut inside a shaped run is asked once.** Three things cut a shaped run: a paint that changes, a line that ends, and a line's order, where the spaces a line ends with take the paragraph's direction by rule L1 of UAX 9. At a byte that is not the end of a shaped run, the setter asks `cluster()` for that byte. If the cluster starts there, the cut stands. If not, the cut moves to the byte after the cluster's last; when that leaves a part with no bytes, there is no cut. `place()` and `advance()` are handed the moved bytes: a first cluster whose value is past the run's first byte holds the bytes before it, and the bytes as cut would give its glyphs to the next part.
* **A line's end moves before the line is ordered,** so a line's order, its hanging end and its bytes are all worked out from where it ends. A line whose bytes the cluster before it holds is not made, so only an empty paragraph has a line with no characters.
* **This is one native call for each byte a shaped run is cut at,** and none for a glyph.
* **What an application sees:** a ligature whose letters have two paints is drawn in the first letter's. Skia draws such a ligature once for each paint, clipped to that letter's share of its width. CSS leaves the case open, "The rendering characteristics of a typographic character unit divided by an element boundary is undefined", and Pango gives the cluster both attributes;[^css][^pango] one paint has no "both".
* **A font cuts before shaping,** so no cluster crosses a change of font. A font that changes between a letter and its accent shapes each by itself, and the accent is not attached. That is the case CSS warns of: "Authors are forewarned that dividing grapheme clusters or ligatures by element boundaries may give inconsistent or undesired results."[^css] It is not refused.

## What `setStyled()` answers

`Surface\Typography\PlacedRun`, one for each `place()` call:

| Field | What it is |
|---|---|
| `run` | the `GlyphRun` |
| `paint` | its span's paint, or null |
| `from`, `to` | the bytes of the text it holds, whole clusters |
| `left` | where it starts on its line, in drawing units from the text's left |
| `advance` | how far it advances |
| `direction` | its `TextDirection` |
| `shaped` | the `ShapedRun` its glyphs came from |
| `base` | its paragraph's first byte, which a byte of the text less this is a byte of `shaped` |

`TypesetLine` gains three fields and keeps the six it has.[^values] It is made from its placed runs, and its `runs` are worked out from them, so the two cannot differ:

| Field | What it is |
|---|---|
| `placed` | its `PlacedRun`s, in the order they are drawn, left to right |
| `from`, `to` | the bytes of the text it holds: from its runs' least `from` to their greatest `to`. A line with no characters has both at its paragraph's first byte |

* **`runs` stays,** each placed run's `GlyphRun` in the same order, so what reads it today reads it unchanged.
* **A line's runs lie side by side.** The first starts at the line's `left`, or left of it by the hanging end for a right-to-left paragraph, as today; each next one starts where the one before ends.
* **A paragraph's lines hold all its bytes between them,** each byte in one line, since no cluster is divided.

`TypesetText` gains one call:

```php
/** Records every run with its span's paint, or with $paint where its span has none. */
public function draw(Painter $painter, Paint $paint): void;
```

It is one `glyphs()` call for a run, in the order of the lines. Every mature layout has this call: Skia's `Paragraph::paint(canvas, x, y)`,[^skia] and DirectWrite's layout draws through the callbacks its effects are passed back to.[^dwrite] It places nothing: the text's top-left is where the painter's transform puts it, as for a run today. `runs()` stays for an application that draws its runs itself.

## What stage 9 refuses

| What | Where | Refusal |
|---|---|---|
| Text that is not UTF-8 | `StyledText::add()` | says so |
| A range that is not within the text's bytes, whose first byte is past its last, or with an end inside a character | `StyledText::style()` | names the range, and the byte that is inside a character |
| A font whose face has fixed sizes and lacks the font's size | `setStyled()` | names the face, its sizes, and the font's bytes |
| A byte that does not lie in the run | `Typesetter::cluster()` | names the byte and the run's bytes |

All are a `TypographyException`. `style()` over no bytes, with its two ends equal, changes nothing and is not refused.

## What stage 9 changes

| Where | What changes |
|---|---|
| Topside's contracts | `Typesetter::cluster()` |
| Topside's typography component | `StyledText` and `PlacedRun`; `Typography::styled()` and `setStyled()`; `TextSetter::setStyled()`, with `set()` over it; paragraphs as ranges of the text; `ShapedPiece`'s size; `TypesetLine`'s `placed`, `from` and `to`; `TypesetText::draw()`; `cluster()` in both typesetters |
| `ext-letters` | `LetterShaped::cluster(int $at): array`, its steps on the bundle's setting page |
| Topside's test fakes | `FakeTypesetter::cluster()` |
| Every other package | nothing. No engine package, font package or application changes: a run is recorded and drawn as it is today |

## Stage 9's tests

In `tests/Unit/Typography/StyledTextTest.php`. Each case runs for both typesetters, with the fake shaper that writes one glyph for a character and, where a cluster of two characters is needed, one that writes one glyph for two.

* **Offsets.** A text with a carriage return and line feed, one with a line feed and one with a carriage return alone each give two paragraphs whose bytes are the text's; the second paragraph's first run starts at the byte after the separator. A carriage return in the middle of a line now ends it.
* **Spans.** `add()` three times and `style()` over the middle give the same spans; a later `style()` is applied over an earlier one; a null font leaves the font; neighbors with the same font and paint are one span.
* **Fonts.** Two fonts in one paragraph give two shaped pieces cut at the font's change, each at its own size; the line breaks where the widths of both add up to the width. A change of size cuts and two fonts with one key do not; each paragraph's stretches are cut at its own fonts; a part its face lacks falls back by that part's own font.
* **Paints.** A paint that changes inside a shaped piece gives two runs and one shaping; the two runs' glyphs are those of the one run set with no paint, at the same positions. A space of its own paint hangs at a line's end.
* **Right to left.** A right-to-left piece of two paints has its second paint's run to the left of its first's.
* **A cluster.** A paint that changes inside a cluster of two characters gives the first run both bytes and the cluster's glyph, and the second run starts after it; when that leaves the second run no bytes, there is one run. A line that ends inside a cluster has the cluster's bytes in the line of its first, a line left no bytes is not made, and a cluster that a line's order would divide is whole.
* **Line boxes.** A line with a 12 and a 24 unit part has the 24's ascent; an empty line takes the font of the byte at its paragraph's start.
* **Kept.** The same text and fonts with other paints shapes nothing; another font over one word shapes that paragraph again.
* **`draw()`.** Each run is recorded once with its span's paint, and with the given paint where it has none, in the order of the lines. **This case is not written:** no test of topside calls `TypesetText::draw()`, and nothing else does.
* **Refusals.** Text that is not UTF-8, which leaves the styled text as it was; a range that is not the text's or ends inside a character; a font whose face lacks its size, naming its bytes.
* **`set()`.** Every case of `SetTest` and `ParagraphTest` passes unchanged. `ParagraphTest`'s carriage return has its line feed after it, so only its name changes.

## Stage 9's build order

The order it was built in. Each step ended with its tests passing on NTS and ZTS, with `ext-letters` loaded and without.

1. **Paragraphs as ranges.** `TextSetter` cuts paragraphs without removing a byte, and each keeps its first byte. The offset cases.
2. **`cluster()`.** In `ext-letters` with its bundle page and its own cases, then in the contract, both typesetters and the fake.
3. **`StyledText`.** The class, its refusals, and `Typography::styled()`. The span cases.
4. **`setStyled()`.** Steps 1 to 8 and 10 to 11 of [how a styled text is set](#how-a-styled-text-is-set): fonts cut before shaping, the kept paragraph's key, line boxes by each part's size. `set()` goes over it.
5. **Paints and placed runs.** Step 9, `PlacedRun`, `TypesetLine`'s three fields and `TypesetText::draw()`.
6. **The first part of this design** takes the changed lines: its path of a line of text, its table of classes, and its rule that "`\r` is dropped".

[^setter]: `src/Surface/Typography/TextSetter.php` at `54c72e9`: line 90, `foreach (explode("\n", str_replace("\r", '', $text)) as $paragraph)`; `set()` takes one `Font`; `place()` makes one `place()` call for each piece of a line. Commit `54c72e9`, "one paragraph for CR LF", is the orderer's.
[^values]: `src/Surface/Typography/TypesetLine.php` (`top`, `baseline`, `height`, `left`, `width`, `runs`), `TypesetText.php` (`lines`, `width`, `height`, `runs()`), `ShapedPiece.php` (`run`, `face`, `direction`), `ShapedParagraph.php`, a readonly class of `text`, `pieces`, `ordered`, `breaks` and `values`: each as it was at `54c72e9`. At `4b6c46f` a `TypesetLine` is made from `top`, `baseline`, `height`, `left`, `width`, `placed`, `from` and `to`, and a `ShapedPiece` from `run`, `face`, `size` and `direction`.
[^fit]: `php-io-extensions/letters/src/setting.c`, `lt_fit()`: `sums[c] += lt_shaped_x_advance(&runs[r], i)` for a glyph's cluster `c`, then `w[b] = w[b] + (double) sums[b] / (double) runs[r].unit`; `PHPTypesetter::fit()` does the same. `stubs/LetterShaped.stub.php`: `advance()` is "How far the glyphs whose cluster lies in bytes $from up to $to advance", and `place()` takes "The glyphs whose cluster lies in bytes $from up to $to". The extension's bundle page on setting says a glyph's advance is "distributed by cluster span", which the code does not do.
[^painter]: `src/Surface/Contracts/Graphics/Painter.php`: `glyphs(GlyphRun $run, Paint $paint): static`. `src/Surface/Contracts/NutsAndBolts/Paint.php`: `interface Paint {}`, "What fills or strokes: a SolidPaint or a GradientPaint."
[^pango]: https://docs.gtk.org/Pango/ at 1.59.1: `method.Layout.xy_to_index`, `method.Layout.get_cursor_pos`, which answers "the strong and weak cursors" and describes the strong one as "the location where characters of the directionality equal to the base direction" go, `struct.LogAttr`, `method.GlyphItem.apply_attrs` ("All attributes that start or end inside a cluster are applied to that cluster"), `method.GlyphString.index_to_x` ("Character positions are obtained using font metrics for ligatures where available, and computed by dividing up each cluster into equal portions, otherwise.") `method.GlyphString.x_to_index` and `method.Layout.move_cursor_visually`. `struct.LogAttr`'s `is_word_boundary`: "Is a word boundary, as defined by UAX#29."
[^skia]: `modules/skparagraph/include/Paragraph.h` (`paint(SkCanvas* canvas, SkScalar x, SkScalar y)`, `getRectsForRange`, `getGlyphPositionAtCoordinate`: "Returns the index of the glyph that corresponds to the provided coordinate, with the top left corner as the origin, and +y direction as down"), `DartTypes.h` (`Affinity`, `PositionWithAffinity`, `TextBox`, `RectHeightStyle`) and `ParagraphBuilder.h` (`pushStyle`, `addText`), on Skia's main branch.
[^dwrite]: `IDWriteTextLayout::SetDrawingEffect`, `HitTestPoint` and `HitTestTextRange` under https://learn.microsoft.com/en-us/windows/win32/api/dwrite/. `HitTestTextRange`'s remarks give "maxHitTestMetricsCount = lineCount * maxBidiReorderingDepth".
[^qt]: https://doc.qt.io/qt-6/qtextlayout.html, https://doc.qt.io/qt-6/qtextlayout-formatrange.html and https://doc.qt.io/qt-6/qtextline.html (`cursorToX`: "Converts the cursor position cursorPos to the corresponding x position inside the line, taking account of the edge.").
[^css]: https://www.w3.org/TR/css-text-3/, the Candidate Recommendation Draft of 14 August 2026: section 7.3, "Shaping Across Element Boundaries", and section 1.4.
[^uax14]: https://www.unicode.org/reports/tr14/tr14-55.html, revision 55, for Unicode 17.0.0, rule LB5. `php-io-extensions/letters/.okf/api/linebreak.md`: "LB4, LB5: must after BK; none between CR and LF; must after CR, LF or NL."
[^harfbuzz]: https://harfbuzz.github.io/clusters.html and https://harfbuzz.github.io/working-with-harfbuzz-clusters.html. At its default level a mark takes its base's cluster: "those marks are reassigned to the same initial cluster value as the base character." `/opt/homebrew/include/harfbuzz/hb-ot-layout.h` declares `hb_ot_layout_get_ligature_carets(hb_font_t *font, hb_direction_t direction, hb_codepoint_t glyph, unsigned int start_offset, unsigned int *caret_count, hb_position_t *caret_array)`; no stub of ext-harfbuzz names it.
