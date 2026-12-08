---
type: Design
title: The Typography component, points and characters
description: The design for Surface\Typography, fourth part, approved and built - stage 10, the character at a point and the place of a character, with words and moving a caret. What mature libraries do, a place in a text, caret stops and word boundaries from a breaker, what the typesetter gains, the ten calls of a typeset text and their steps, the rule inside a ligature, what is refused, what each package changes, the tests and the build order. The third part, typography-spans.md, is stage 9.
tags: [topside, rendering, typography, fonts, design]
status: stable
generated: { by: claude-fable/5.2, at: 2026-12-07T23:30:00Z }
sources:
  - id: typesetter
    resource: src/Surface/Contracts/Typography/Typesetter.php
    title: The Typesetter contract, its eleven calls and HANGING; CTypesetter and PHPTypesetter; read 2026-12-07
  - id: breakers
    resource: src/Surface/Contracts/Typography/LineBreaker.php
    title: LineBreaker, CLineBreaker, PHPLineBreaker, the SpaceLineBreaker fake, and jovian/venusian-unibreak's UnibreakLineBreaker; read 2026-12-07
  - id: unibreak
    resource: ../../php-io-extensions/unibreak/stubs/graphemebreak.stub.php
    title: ext-unibreak's set_graphemebreaks_utf8() and set_wordbreaks_utf8() with their constants; libunibreak 8.0's graphemebreak.h and wordbreak.h; run 2026-12-07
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
  - id: uax29
    resource: https://www.unicode.org/reports/tr29/tr29-47.html
    title: UAX 29 revision 47, Unicode Text Segmentation, for Unicode 17.0.0 - grapheme cluster boundaries, rules GB1 to GB999, and word boundaries, rules WB1 to WB999; auxiliary/GraphemeBreakProperty.txt, GraphemeBreakTest.txt, WordBreakProperty.txt and WordBreakTest.txt at 17.0.0; read 2026-12-07
  - id: harfbuzz
    resource: https://harfbuzz.github.io/clusters.html
    title: HarfBuzz - Clusters, and Working with HarfBuzz clusters; read 2026-12-07
---
This is the fourth part of [the Typography design](/design/typography.md): the detail of stage 10 of [its stages](/design/typography-build.md#stages). It builds on the third, [spans](/design/typography-spans.md), which is stage 9.

# Status: built

Written for Angel to read on 2026-12-07, with the third part. He approved it and had it built the same day, and all of it is: committed in `ext-letters` (`22daede`, `73aa602`), in topside (`4b6c46f`) and in `jovian/venusian-unibreak` (`cad5e88`). Its proposals, 40 to 47 of [Proposals to approve](/design/typography-build.md#proposals-to-approve), are each marked approved there. Each line about a library was read in its own documentation or header. The page was read against those commits on 2026-12-07, line by line, and says what that code does. What was run is in [what the code holds today](/design/typography-build.md#what-the-code-holds-today); nothing was run on Linux.

It is written over the third part: where it says "both typesetters" or "every line breaker" it means every driver of that role answers the call, and how a driver reaches its steps is that driver's.

# Stage 10: points and characters

## What it is

Three questions of a typeset text, for a caret and a selection:

1. **Which place in the text is at this point?** A click puts the caret there.
2. **Where is this place drawn?** The caret is drawn there.
3. **Which boxes cover this range?** A selection is filled there.

And three an editor's keys and a double click need:

4. **Which place comes before this one, and which after,** in the order of the text.
5. **Which place is one to the left of this one, and which one to the right,** on the screen.
6. **Which word is this place in,** and where the word before and the word after start.

## What mature libraries do

| Question | Pango | DirectWrite | Skia | Qt |
|---|---|---|---|---|
| A point to a place | `xy_to_index` | `HitTestPoint` | `getGlyphPositionAtCoordinate` | `QTextLine::xToCursor` |
| A place to where it is drawn | `get_cursor_pos` | `HitTestTextPosition` | from `getRectsForRange` | `QTextLine::cursorToX` |
| A range to boxes | from `index_to_pos` | `HitTestTextRange` | `getRectsForRange` | from `cursorToX` |

The other three questions, in the libraries that have a call for them:

* **Before and after.** Qt: `previousCursorPosition` is "the first valid cursor position before oldPos", and `nextCursorPosition` "the next valid cursor position after oldPos".[^qt]
* **Left and right.** Qt: `leftCursorPosition` is "the cursor position to the left of oldPos, next to it. It's dependent on the visual position of characters, after bi-directional reordering." Pango's `move_cursor_visually`: "Computes a new cursor position from an old position and a direction", and "there may be jumps when the cursor is moved off of the end of a run."[^qt][^pango]
* **Words.** UAX 29: "Word boundaries are used in a number of different contexts. The most familiar ones are selection (double-click mouse selection), cursor movement (“move to next word” control-arrow keys), and the dialog option “Whole Word Search” for search and replace."[^uax29] Skia's `getWordBoundary` "Finds the first and last glyphs that define a word containing the glyph at index offset", and Pango's `is_word_boundary` is "a word boundary, as defined by UAX#29."[^skia][^pango]

Five things they agree on, and this stage takes each.

* **A caret stands only between user-perceived characters.** UAX 29: "In implementations, the notion of user-perceived characters corresponds to the concept of grapheme clusters", which are the units for "the implementation of text selection, arrow key movement, forward deletion, and so forth."[^uax29] Pango's attribute for it: "If set, cursor can appear in front of character. i.e. this is a grapheme boundary, or the first character in the text."[^pango] Qt: "In a Unicode context some positions in the text are not valid cursor positions, because the position is inside a Unicode surrogate or a grapheme cluster."[^qt]
* **A point outside the text still answers the nearest place,** and says it was outside. Pango: "If the Y position is not inside the layout, the closest position is chosen", and it returns `FALSE` "If either the X or Y positions were not inside the layout". DirectWrite's `isInside`: "When FALSE, the position nearest the text's edge is returned."[^pango][^dwrite]
* **A point says which side of a character it hit.** Pango's `trailing` is "where in the grapheme the user clicked", and "0 represents the leading edge of the grapheme." DirectWrite's `isTrailingHit` says "whether the hit-test location is at the leading or the trailing side of the character."[^pango][^dwrite]
* **One place can be drawn in two spots.** Where a left-to-right run meets a right-to-left one, and where a line wraps, the same offset is the end of one thing and the start of another. Pango answers two carets, strong and weak.[^pango] Skia answers a place with the side it belongs to, `struct PositionWithAffinity` holding a `position` and an `affinity` of `enum Affinity { kUpstream, kDownstream }`.[^skia] This stage takes Skia's form: one question has one answer, and an editor that draws two carets asks twice.
* **Inside a ligature, a cluster's width is shared out equally.** Pango's `x_to_index`: "Character positions are computed by dividing up each cluster into equal portions."[^pango] HarfBuzz gives the need: "Correctly positioning the cursor within a shaped text run, even when characters have formed ligatures".[^harfbuzz]

## A place in a text

* **An offset** is a byte of the text given, from 0 to its length, as in [stage 9](/design/typography-spans.md#offsets-are-bytes-of-the-text-given). The place it names is before that byte.
* **A caret stop** is an offset a caret may stand at. In a paragraph these are its first byte and every byte the line breaker's caret stops say a caret may stand before; its last stop is the byte after its last. A paragraph with no characters has one stop. No stop is inside a separator.
* **An offset that is not a stop is taken as the stop before it.** An application that edits its text can hold an offset inside a character or between a letter and its accent; Qt does the same, where "the nearest valid cursor position will be used instead".[^qt] An offset below 0 or past the text's length is refused.
* **An affinity** says which neighbor a place belongs to, `Surface\Contracts\Typography\CaretAffinity`:

    | Case | The place belongs to |
    |---|---|
    | `UPSTREAM = 'upstream'` | the character before it |
    | `DOWNSTREAM = 'downstream'` | the character after it |

    It matters in two spots and nowhere else: between two runs that are not side by side in the text's order, and at the end of a line that wrapped.

## Caret stops are a breaker's

Where a caret may stand is found from Unicode's tables by rules of its own, as where a line may end is. The libraries keep the two together: Pango's one pass over a text fills `is_line_break` and `is_cursor_position` in the same record,[^pango] and libunibreak, the library behind the `unibreak` breaker, has `set_graphemebreaks_utf8()` beside `set_linebreaks_utf8()` with the same arguments.[^unibreak] So this is the line breaker's role, and no new manager: the breakers manager gives the one driver that answers both.[^breakers]

A contract of its own in `Surface\Contracts\Typography`, which a line breaker implements as well:

```php
/** Finds where a caret may stand in a text and where its words end, by Unicode's grapheme cluster and word boundaries. */
interface CaretBreaker
{
    /**
     * Writes one byte for each byte of the UTF-8 text into memory the typesetter made, and answers the byte value
     * that says a caret may stand after that byte.
     *
     * @throws TypographyException When the text is not UTF-8, the memory holds fewer bytes than the text, or it lies
     *                             at address 0 for a text of any bytes.
     */
    public function stops(string $text, string $language, BreakMemory $into): int;

    /**
     * Writes one byte for each byte of the UTF-8 text into memory the typesetter made, and answers the byte value
     * that says a word boundary lies after that byte.
     *
     * @throws TypographyException As stops().
     */
    public function words(string $text, string $language, BreakMemory $into): int;
}
```

* **Why not a call added to `LineBreaker`.** A breaker written before carets would stop loading. This is the rule `GlyphReader` follows beside `PictureReader`: a contract of its own, implemented as well. A breaker that is not a `CaretBreaker` breaks lines as before, and the calls of this stage refuse with its class name.
* **The memory is the typesetter's,** from `breakMemory()`, as a paragraph's break points are: the typesetter is what reads it. Its docblock gains "or its caret stops or word boundaries".
* **Made when first asked, once.** Most text is never clicked. A paragraph's stops are made the first time a question of this stage reaches it, and kept with its `ShapedParagraph`, so the same paragraph set again at another width has them. Its word boundaries are a second memory, made the first time a question about a word reaches it and kept the same way. A `ShapedParagraph` holds the language it was shaped in, to hand the breaker, and is no longer a readonly class.
* **The `unibreak` breaker** calls `init_graphemebreak()` when it is made and `set_graphemebreaks_utf8($text, $length, $language, $into->address)` for a paragraph, and answers `GRAPHEMEBREAK_BREAK`. ext-unibreak binds both today. Run on 2026-12-07 with libunibreak 8.0: a letter and its combining accent, a letter, a carriage return, a line feed and a letter give the bytes 1, 2, 0, 0, 1, 0, 0, so the value after a character's last byte is 0 where a caret may stand, 1 inside a cluster, and 2 inside a character; the last byte of a text is 0. libunibreak 5.1 and 8.0 write that last byte for a text of no bytes too, one byte before the memory, so the breaker does not hand it an empty text. It refuses a text that is not UTF-8 itself, in the words the other breakers use.[^unibreak]
* **Topside's `c` and `php` breakers** follow UAX 29's extended grapheme cluster rules, GB1 to GB999 with GB9c, at Unicode 17.0.0, with no tailoring.[^uax29] Their tables are written by the tools that write the others, from `auxiliary/GraphemeBreakProperty.txt`, which each repository adds gzipped, and from two files already kept: `emoji-data.txt` for `Extended_Pictographic` and `DerivedCoreProperties.txt` for `Indic_Conjunct_Break`, which GB9c reads. The `php` breaker uses none of the C: it reads each character's class from a table in FFI memory, one byte for each code point, filled once by a native call for each range, and writes each boundary in place at the memory's address. Nothing is kept in PHP for each character. `ext-letters` gains `LetterLineBreaker::stops(string $text, int $address, int $length): void` and `LETTER_CARET_STOP`.
* **Word boundaries, the `unibreak` breaker:** `init_wordbreak()` when it is made, `set_wordbreaks_utf8($text, $length, $language, $into->address)` for a paragraph, and `WORDBREAK_BREAK` as its answer, all three bound today. Run the same day: `can't stop, 3.5 now` has a 0 after `can't`, after each space, after `stop`, after the comma, after `3.5` and after `now`, and no other; in `a  b` the two spaces are one stretch, with a 0 after `a` and after the second space. An empty text is handed over as it is: run with libunibreak 8.0, the call writes nothing for one.[^unibreak]
* **Word boundaries, topside's `c` and `php` breakers:** UAX 29's word rules, WB1 to WB999, at Unicode 17.0.0, with no tailoring, over `auxiliary/WordBreakProperty.txt`, which each repository adds gzipped, and `Extended_Pictographic`.[^uax29] `ext-letters` gains `LetterLineBreaker::words(string $text, int $address, int $length): void` and `LETTER_WORD_END`.
* **The fake breaker** writes a stop after each character's last byte, and a word boundary after a byte where a space and a character that is not one meet.

## What the typesetter gains

Glyph memory and break memory are read by the typesetter and by nothing else, in the eleven calls it had and stage 9's `cluster()`.[^typesetter] Three more calls, each one native call in the `c` typesetter:

```php
/**
 * How far the caret stop at byte $at lies past byte $from, along the text, in drawing units. A cluster's advance is
 * shared equally among its characters, and a byte inside a character of a cluster is taken as the character's first.
 *
 * @param BreakMemory $stops the paragraph's caret stops
 * @param int $stop the byte value that says a caret may stand after that byte
 *
 * @throws TypographyException When $from and $at are not bytes of the run with $from first, or the memory holds
 *                             fewer bytes than the run's last.
 */
public function reach(ShapedRun $run, int $from, int $at, BreakMemory $stops, int $stop): float;

/**
 * The caret stop nearest a point $distance past byte $from, along the text, within bytes $from up to $to, and
 * whether the point lies in the character after that stop. A character the range cuts answers its own stop, outside
 * the range.
 *
 * @return array{int, bool}
 *
 * @throws TypographyException When the bytes are not a range of the run's, $distance is not a number, or the memory
 *                             holds fewer bytes than the run's last.
 */
public function stop(ShapedRun $run, int $from, int $to, float $distance, BreakMemory $stops, int $stop): array;

/**
 * The caret stop at or before byte $at, the one before that, and the one after $at, each held within 0 and the
 * memory's length; or, handed a paragraph's word boundaries, the boundaries.
 *
 * @return array{int, int, int}
 *
 * @throws TypographyException When $at is not within 0 and the memory's length.
 */
public function around(BreakMemory $stops, int $stop, int $at): array;
```

`$stop` is the value `CaretBreaker::stops()` answered. Every byte is a byte of the paragraph, as in the typesetter's other calls.

**The steps.** A run's clusters are as [stage 9](/design/typography-spans.md#a-cluster-is-never-divided) gives them. A cluster's advance is the sum of its glyphs' x advances.

* **The stops inside a cluster** are the bytes after its first and before the next cluster's first that the memory says a caret may stand before: byte `s` is one when the memory's byte `s - 1` is `$stop`. A cluster with `k` of them is `k + 1` parts, each its advance divided by `k + 1`.
* **A byte's place in the run** is the advances of every cluster that ends at or before it, plus, when it is inside a cluster, that cluster's advance times the number of the cluster's stops at or before it, divided by the cluster's parts. A byte that is not a stop comes out at the stop before it.
* **`reach()`** is the place of `$at` less the place of `$from`, divided by the memory's `unit`. The sums are whole numbers; the division of a cluster's advance is in IEEE double, in the order `ext-letters`' bundle gives.
* **`stop()`.** `$distance` is held within 0 and the reach of `$to`. The caret stops cut the range into characters, each from one stop to the next. The point lies in the character whose first stop's reach is at or before the distance and whose last stop's reach is past it; a point at the range's very end lies in the last character that has any width. A character of no width holds no point. The answer is the nearer of that character's two stops, the first on a tie, and true when it is the first: the point lies in the character after the stop. A range in which no character has any width, and a range of no bytes, answer the stop at or before `$from`, and true.
* **A range cut inside a character.** A shaper that gives an accent a cluster of its own lets a paint, in stage 9, cut between a letter and its accent, so `$from` or `$to` may not be a stop. The character the point lies in then starts before `$from` or ends after `$to`. Its width, for which half the point is in, is the part of it within the range. Its stop outside the range is answered all the same, read from the memory, which holds the whole paragraph: the last stop before `$from`, or the first after `$to`.
* **`around()`** reads the memory alone. Byte 0 is a stop, and so is the memory's length. It is handed a paragraph's caret stops with their value, or its word boundaries with theirs, and reads either the same way.

## What a typeset text answers

Ten calls on `TypesetText`. Every coordinate is in drawing units from the text's top-left, y down, as a glyph's position is. A transform the text is drawn under is the application's to undo first; Skia's call is the same, "with the top left corner as the origin, and +y direction as down".[^skia]

```php
public function position(float $x, float $y): TextPosition;
public function caret(int $offset, CaretAffinity $affinity = CaretAffinity::DOWNSTREAM): Caret;
public function boxes(int $from, int $to): array;      // list<array{float, float, float, float}>
public function stopBefore(int $offset): int;
public function stopAfter(int $offset): int;
public function stopLeft(int $offset, CaretAffinity $affinity = CaretAffinity::DOWNSTREAM): TextPosition;
public function stopRight(int $offset, CaretAffinity $affinity = CaretAffinity::DOWNSTREAM): TextPosition;
public function word(int $offset): array;              // array{int, int}
public function wordBefore(int $offset): int;
public function wordAfter(int $offset): int;
```

| Class | Where | What it holds |
|---|---|---|
| `TextPosition` | `Surface\Typography` | `offset`, a caret stop; `affinity`; `inside`, whether the point was within the text's lines and a line's runs, and true for a place `stopLeft()` or `stopRight()` answers |
| `Caret` | `Surface\Typography` | `x`; `top` and `height`, its line's; `direction`, that of the run it belongs to, or the paragraph's on a line with no characters |

`TypesetText` is given what the calls need when the setter makes it, a `Surface\Typography\TextQueries`: the text's paragraphs, each with its first byte, the number of its first line and its `ShapedParagraph`; its lines, its length in bytes, its height and its paragraphs' direction; the typesetter and the line breaker. The steps are in that class, which `TypesetText` hands each call to; `TypesetText` stays the lines, the width and the height. One made by hand, with lines alone, refuses the ten calls.

The steps count in paragraphs, lines and runs. A line is found among a text's lines, and a paragraph among its paragraphs, by halving; a run is found among its line's runs one by one.

### `position()`: a point to a place

1. **The line.** The line whose box holds `$y`: its top at or above it and its bottom below it. Above the first line it is the first, and below the last the last. Line boxes lie one under the other with nothing between, so every `$y` within the text's height has one.
2. **A line with no characters** answers its first byte, `DOWNSTREAM`, and `inside` false: it has no run for a point to be within.
3. **The run.** A line's runs lie side by side from the first's left to the last's right. `$x` is held within them. The run is the one whose left is at or left of it and whose right is right of it, a run that advances nothing being passed over; at the right end of the line it is the last run that advances.
4. **The stop.** The distance along the text is `$x` less the run's left for a left-to-right run, and the run's right less `$x` for a right-to-left one. `Typesetter::stop()` answers the stop and the side: `DOWNSTREAM` when the point lies in the character after it, else `UPSTREAM`.
5. **A line-ending character.** When the answer is `UPSTREAM` and the character before it is one of [the five line-ending characters](/design/typography-spans.md#offsets-are-bytes-of-the-text-given), the answer is the stop before that character, `DOWNSTREAM`. A caret after such a character is on the next line, so a click past the end of a line lands before it. The character is read from the text, the one to four bytes before the offset; no memory is read for it.
6. **`inside`** is true when `$y` was within the text's height and `$x` within the line's runs.

### `caret()`: a place to where it is drawn

1. **The paragraph** whose bytes hold the offset. An offset inside a separator is taken as its paragraph's last stop.
2. **The stop.** `Typesetter::around()` answers the stop at or before the offset.
3. **The line.** The paragraph's line that holds the stop. A stop that is one line's end and the next one's start is on the first when the affinity is `UPSTREAM`, and on the next when it is `DOWNSTREAM` or when the character before it is a line-ending character.
4. **A line with no characters:** `x` is the line's `left`.
5. **The run.** With `DOWNSTREAM`, the line's run whose bytes hold the stop: its first byte at or before it and its last after it. With `UPSTREAM`, the run whose first byte is before the stop and whose byte after the last is at or after it. Where the line has no such run, at its last stop for the one and its first for the other, it is the other's run.
6. **`x`.** `Typesetter::reach()` from the run's first byte to the stop. For a left-to-right run `x` is the run's left plus the reach; for a right-to-left run, the run's right less the reach.
7. **`top` and `height`** are the line's. Pango's is "a zero-width rectangle with the height of the run extents";[^pango] here every caret and every box of a line has the line's height, so a selection over two fonts on a line is one height.

Within one run both affinities answer the same `x`. They differ where a line wraps and where two runs of different directions meet, which are the two spots Pango draws a strong and a weak caret in.[^pango]

### `boxes()`: a range to boxes

1. **The ends** are each taken as the stop at or before it, as `caret()` does. A range of no bytes answers no boxes.
2. **For each line that holds bytes of the range, each of its runs that holds bytes of it,** in the order they are drawn: the run's part of the range is from the later of the two first bytes to the earlier of the two last. Two `reach()` calls, to the part's first byte and to its last, give its two edges, left plus the reach for a left-to-right run and right less the reach for a right-to-left one.
3. **A box** is its left edge, its line's top, its right edge and its line's bottom. A box of no width is left out. Two boxes of a line that touch, one after the other, are one.
4. **The answer** is line by line, left to right.

A line can have more than one box: a range that covers part of a left-to-right run and part of a right-to-left one beside it is two. DirectWrite sizes its answer by the lines times the depth of the reordering for that reason, and gives the call's purpose: "One of the main usages is to implement highlight selection of the text string."[^dwrite] Boxes of lines one under the other meet, as Skia's line-spacing styles have it: "There should be no gaps in vertical coverage".[^skia]

A box covers glyphs' advances. A line's hanging spaces advance, so they are covered. A separator has no glyph and no box; an editor that marks a selected line end draws that itself, from the line's box.

### `stopBefore()` and `stopAfter()`

The stop before the offset and the stop after it, in the order of the text, from `Typesetter::around()`. From a paragraph's first stop, the one before is the paragraph before's last; from its last, the one after is the next paragraph's first, so a separator is stepped over whole. Before 0 is 0, and after the text's length is the length. Qt has the pair as `previousCursorPosition` and `nextCursorPosition`.[^qt]

The caret one line up or down needs no call of its own: `caret()` answers the place's `x`, and `position()` of that `x` in the line above or below answers the place there.

### `stopLeft()` and `stopRight()`

The place one character to the left or to the right on the screen, whatever the direction of the text there. Qt's default is the order of the text, "Default value is Qt::LogicalMoveStyle", with the screen's order beside it;[^qt] this stage has both pairs, and an editor picks.

The steps for `stopRight()`; `stopLeft()` is the same with left and right changed over.

1. **The line and the run** the place is in, as `caret()` finds them.
2. **Along the run.** In a left-to-right run, right is the order of the text; in a right-to-left run it is against it. `Typesetter::around()` answers the next stop that way. When it is within the run's bytes it is the answer, and it belongs to the character stepped over: `UPSTREAM` when the step was in the order of the text, `DOWNSTREAM` when it was against it.
3. **Off the run's end,** to the run beside it on the right. Two runs side by side share an edge, so a place on that edge in the new run is drawn where the caret already is. The answer is one character in from it: for a left-to-right run, the stop after its first byte, `UPSTREAM`; for a right-to-left run, the stop before the byte after its last, `DOWNSTREAM`. Where that stop is not within the run's bytes, it is the run's far edge. This is Pango's "jumps when the cursor is moved off of the end of a run".[^pango]
4. **Off the line's end,** to another line: the line after in a left-to-right paragraph, and the line before in a right-to-left one, since such a paragraph's lines start at the right. The answer is that line's left end: its first run's first byte, `DOWNSTREAM`, for a left-to-right run, and the byte after its last, `UPSTREAM`, for a right-to-left one. A line with no characters has no run, so a move from it is off its end, and a move to it answers its first byte, `DOWNSTREAM`.
5. **No line that way:** the place is answered as it was given, its offset taken as its stop.
6. **A line-ending character at a line's end** is stepped over with the line. For these two calls the run that holds it ends before it, so the place after it is reached as the next line's start and never as this line's end.

`stopLeft()`'s line end is the right end: the last run's byte after its last, `UPSTREAM`, for a left-to-right run, and its first byte, `DOWNSTREAM`, for a right-to-left one.

At the end of a line that wrapped, one move right answers the same offset with the other affinity, which is the start of the next line. Pango does the same, its answer "distinguishing the position at the beginning of one line from the position at the end of the preceding line."[^pango]

### `word()`, `wordBefore()` and `wordAfter()`

A word boundary is a paragraph's first byte, the byte after its last, and every byte the breaker's word boundaries say one lies before.

* **`word()`** answers the boundary at or before the offset and the boundary after it: the stretch of the text the place is in, which is what a double click selects. At a paragraph's last byte-after, it answers the boundary before and that byte. In a paragraph with no characters both are its first byte.
* **`wordBefore()` and `wordAfter()`** answer the boundary before the offset and the boundary after it, stepping over a separator whole as `stopBefore()` and `stopAfter()` do; before 0 is 0 and after the text's length is the length.
* **All three are one `Typesetter::around()` call** over the paragraph's word boundaries. An offset inside a separator is taken as its paragraph's last byte-after.
* **A run of spaces is a stretch of its own,** with a boundary at each end, as UAX 29 has it and as the run above shows. So `wordAfter()` from the end of a word answers the end of the spaces after it. An editor that moves to the next word's start, as one platform's control-arrow does, or to its end, as another's does, calls again while the bytes it stepped over are white space, which it reads in its own text. Which of the two it does is the editor's.

## Inside a ligature

A cluster's width is shared out equally among its characters, for a point and for a place alike, and a font's own carets are not read.

* **A point and a place have to agree.** `position()` of the `x` that `caret()` answered is the place it was asked for. Pango's two calls do not hold to that: `index_to_x` reads "font metrics for ligatures where available", and `x_to_index` always divides: "Character positions are computed by dividing up each cluster into equal portions."[^pango] One rule both ways is the one that can hold, and equal portions is the one both of Pango's calls have.
* **Where a font keeps its carets.** In its `GDEF` table, one list for a ligature glyph. HarfBuzz reads them with `hb_ot_layout_get_ligature_carets()`, a call that takes a font and one glyph and answers that glyph's carets, which ext-harfbuzz does not bind.[^harfbuzz] No run a shaper answers holds them. This design does not add a call for them to any role.

## What stage 10 refuses

| What | Where | Refusal |
|---|---|---|
| A point that is not two finite numbers | `position()` | says which |
| An offset below 0 or past the text's length; a range whose first byte is past its last | every call that takes an offset or a range | names the offset and the length |
| A line breaker that is not a `CaretBreaker` | all ten | names its class |
| A `TypesetText` that no setter made | all ten | says so |
| Bytes that are not the run's, a distance that is not a number, memory shorter than the run or at address 0, a stop value that is not a byte's | `reach()`, `stop()`, `around()` | names them |
| Text that is not UTF-8, memory shorter than the text or at address 0 | `CaretBreaker::stops()` and `words()` | as `breaks()` refuses them |

All are a `TypographyException`.

## What stage 10 changes

| Where | What changes |
|---|---|
| Topside's contracts | `CaretBreaker` and `CaretAffinity`; `Typesetter::reach()`, `stop()` and `around()`; `breakMemory()`'s docblock |
| Topside's typography component | `TextPosition`, `Caret` and `TextQueries`; the ten calls of `TypesetText`, and what the setter hands it; a `ShapedParagraph`'s stops and its word boundaries, each made once; `stops()` and `words()` in the `c` and `php` breakers; the three calls in both typesetters; the tool's grapheme and word tables |
| `ext-letters` | `LetterLineBreaker::stops()` and `words()`, `LETTER_CARET_STOP` and `LETTER_WORD_END`; `LetterShaped::reach(int $from, int $at, int $stops, int $length, int $stop): float` and `stop(int $from, int $to, float $distance, int $stops, int $length, int $stop): array`; `LetterBreaks::around(int $address, int $length, int $stop, int $at): array`, a static call; the grapheme and word tables from its tool; each one's steps on its bundle page. Also `LetterGlyphs::glyph()`, `x()` and `y()`, one placed glyph's number and origin by its place in the run (`73aa602`): a run's glyphs were answered only as addresses, which PHP cannot read, and topside's tests read memory with no FFI |
| `jovian/venusian-unibreak` | `UnibreakLineBreaker` implements `CaretBreaker`, and calls `init_graphemebreak()` and `init_wordbreak()` when it is made |
| Topside's test fakes | `FakeTypesetter`'s three calls; `SpaceLineBreaker::stops()` and `words()`; `HeldTypesetter`, a typesetter whose break memory the test holds, for the fake breaker to write into |
| Every other package | nothing. No engine package and no other font package changes |

## Stage 10's tests

In `tests/Unit/Typography/PointsTest.php`, `CaretBreakerTest.php` and `TypesetterTest.php`. Each case runs for both typesetters, and each breaker's for the `c`, `php` and `unibreak` breakers in their own suites.

* **Unicode's files.** Topside's `c` and `php` breakers pass every case of `GraphemeBreakTest.txt` for 17.0.0, 766 of them, and of `WordBreakTest.txt`, 1,944; a rule broken once fails them. `ext-letters`' suite runs the same files. `venusian-unibreak` runs the files of its libunibreak's Unicode version, as it does for line breaks.
* **A letter and its accent** are one character: no stop between them, `position()` over either half answers a stop outside them, and an offset between them draws its caret at the stop before.
* **A ligature of two letters,** one cluster with one stop inside: `reach()` to that stop is half the cluster's advance; a point in the first quarter answers the first stop `DOWNSTREAM`, in the second the middle stop `UPSTREAM`, in the third the middle stop `DOWNSTREAM`, in the fourth the last stop `UPSTREAM`.
* **Right to left.** In a right-to-left run a later byte is drawn further left; a point at the run's left edge answers its last byte's stop.
* **Two directions.** At the offset where a left-to-right run ends and a right-to-left one starts, `UPSTREAM` and `DOWNSTREAM` answer two different `x`; a range over both gives two boxes on the line.
* **A wrapped line.** The offset a line wrapped at draws at that line's end with `UPSTREAM` and at the next line's start with `DOWNSTREAM`.
* **A line that must end.** A point past the end of a line that ends in U+2028 answers the stop before it; the offset after it draws at the next line's start with either affinity.
* **Outside.** A point above, below, left and right of the text answers the nearest place with `inside` false; a point on a glyph answers true.
* **A line with no characters** answers its first byte, and its caret is at its `left` for each alignment.
* **Separators.** An offset between a carriage return and its line feed is taken as the paragraph's last stop; `stopAfter()` of that stop is the next paragraph's first byte, and `stopBefore()` of that one is back.
* **Boxes.** A range inside one run is one box of the line's height; a range over three lines gives each line's boxes, meeting top to bottom; a range of no bytes gives none; hanging spaces are covered.
* **A character cut by a paint.** With a shaper that gives an accent its own cluster and a paint that changes between the letter and it, a point over the accent answers a stop outside both.
* **Left and right.** A line of a left-to-right run of two letters, a right-to-left run of two and a left-to-right run of two, from its first place: seven moves right answer, in order, the stop after the first letter, the first run's end, the stop between the right-to-left run's two letters `DOWNSTREAM`, that run's first byte `DOWNSTREAM`, the stop after the last run's first letter, and the line's end, and then the place unchanged; each one's `x` is right of the one before. Seven moves left from the end answer them back.
* **Left and right over lines.** From the end of a line that wrapped, one move right answers the same offset `DOWNSTREAM`; in a right-to-left paragraph a move right from a line's right end answers the line before's left end. From before a line-ending character, one move right answers the next line's start, and one move left from there answers the place before the character.
* **Words.** `word()` of an offset inside `can't` answers its five bytes, and inside a run of two spaces the two; at a paragraph's end it answers the last stretch. `wordAfter()` from a word's end answers the end of the spaces after it, and steps over a separator into the next paragraph.
* **A point and a place agree.** For every stop of a text with a ligature, two directions and two fonts, `position()` of the `x` and line `caret()` answered is that stop with that affinity.
* **Kept.** A paragraph's stops are made once, and its word boundaries once: two texts set from the same paragraph ask the breaker once for each.
* **Refusals,** each of the table's: every one of the ten calls over a text no setter made and over a line breaker that is not a `CaretBreaker`, which still breaks lines.
* **Built beside these:** a run of no width has no point and no box; a move from after a line-ending character that ends the text answers the place before it; `stopBefore()` from inside a paragraph's first character steps out of the paragraph; a long run of marks, letters or joined characters is one cluster and one word in every breaker.

## Stage 10's build order

The order it was built in. Each step ended with its tests passing on NTS and ZTS, with `ext-letters` loaded and without.

1. **Caret stops and word boundaries.** The grapheme and word tables in both tools; `stops()` and `words()` in `ext-letters` with their bundle page and Unicode's two files; `CaretBreaker`; both calls in the `c` and `php` breakers and the fake; then `jovian/venusian-unibreak`.
2. **The typesetter's three calls.** In `ext-letters` with their steps on the setting page and their own cases, then in the contract, both typesetters and the fake.
3. **The values and the stops' keep.** `CaretAffinity`, `TextPosition`, `Caret`; a `ShapedParagraph`'s stops; what the setter hands `TypesetText`.
4. **`caret()`,** then **`boxes()`,** which is `caret()`'s steps over a range.
5. **`position()`.**
6. **`stopBefore()` and `stopAfter()`,** then **`stopLeft()` and `stopRight()`.**
7. **`word()`, `wordBefore()` and `wordAfter()`.**
8. **The first part of this design** takes the new contracts and classes in its tables.

[^typesetter]: `src/Surface/Contracts/Typography/Typesetter.php` at `54c72e9`: `missing()`, `advance()`, `breakMemory()`, `fit()`, `place()`, `lacking()`, `keepOutline()`, `keepMask()`, `outline()`, `mask()`, `ink()`.
[^breakers]: `src/Surface/Contracts/Typography/LineBreaker.php`, `breaks(string $text, string $language, BreakMemory $into): BreakValues`; `jovian/venusian-unibreak/src/UnibreakLineBreaker.php`, which calls `init_linebreak()` when made and `set_linebreaks_utf8($text, $length, $language, $into->address)`.
[^unibreak]: `php-io-extensions/unibreak/stubs/graphemebreak.stub.php`: `init_graphemebreak(): void`, `set_graphemebreaks_utf8(string $s, int $len, ?string $lang, int $brks): void`, `GRAPHEMEBREAK_BREAK`, `GRAPHEMEBREAK_NOBREAK`, `GRAPHEMEBREAK_INSIDEACHAR`. libunibreak 8.0's `graphemebreak.h` gives them 0, 1 and 2, "Between two graphemes", "Inside a grapheme" and "Inside a Unicode character", and says it is "updated according to Revision 47, for Unicode 17.0.0". Run on Homebrew PHP 8.4 with ext-unibreak: the bytes `65 cc 81 61 0d 0a 62` give `1 2 0 0 1 0 0`; a woman, a zero width joiner and a woman, then `x`, give one cluster and a 0 after each; U+0915 U+094D U+0937 gives one cluster. `stubs/wordbreak.stub.php`: `init_wordbreak(): void`, `set_wordbreaks_utf8(string $s, int $len, ?string $lang, int $brks): void`, and `WORDBREAK_BREAK`, `WORDBREAK_NOBREAK` and `WORDBREAK_INSIDEACHAR`, which `wordbreak.h` gives 0, 1 and 2. Run the same way: `can't stop, 3.5 now` gives `1111001110001100110` and `a  b` gives `0100`. Run on 2026-12-07 for a text of no bytes, with a byte of 127 either side of the address: `set_graphemebreaks_utf8()` leaves a 0 in the byte before it, and `set_wordbreaks_utf8()` changes none.
[^pango]: https://docs.gtk.org/Pango/ at 1.59.1: `method.Layout.xy_to_index`, `method.Layout.get_cursor_pos`, which answers "the strong and weak cursors" and describes the strong one as "the location where characters of the directionality equal to the base direction" go, `struct.LogAttr`, `method.GlyphItem.apply_attrs` ("All attributes that start or end inside a cluster are applied to that cluster"), `method.GlyphString.index_to_x` ("Character positions are obtained using font metrics for ligatures where available, and computed by dividing up each cluster into equal portions, otherwise.") `method.GlyphString.x_to_index` and `method.Layout.move_cursor_visually`. `struct.LogAttr`'s `is_word_boundary`: "Is a word boundary, as defined by UAX#29."
[^skia]: `modules/skparagraph/include/Paragraph.h` (`paint(SkCanvas* canvas, SkScalar x, SkScalar y)`, `getRectsForRange`, `getGlyphPositionAtCoordinate`: "Returns the index of the glyph that corresponds to the provided coordinate, with the top left corner as the origin, and +y direction as down"), `DartTypes.h` (`Affinity`, `PositionWithAffinity`, `TextBox`, `RectHeightStyle`) and `ParagraphBuilder.h` (`pushStyle`, `addText`), on Skia's main branch.
[^dwrite]: `IDWriteTextLayout::SetDrawingEffect`, `HitTestPoint` and `HitTestTextRange` under https://learn.microsoft.com/en-us/windows/win32/api/dwrite/. `HitTestTextRange`'s remarks give "maxHitTestMetricsCount = lineCount * maxBidiReorderingDepth".
[^qt]: https://doc.qt.io/qt-6/qtextlayout.html, https://doc.qt.io/qt-6/qtextlayout-formatrange.html and https://doc.qt.io/qt-6/qtextline.html (`cursorToX`: "Converts the cursor position cursorPos to the corresponding x position inside the line, taking account of the edge.").
[^uax29]: https://www.unicode.org/reports/tr29/tr29-47.html, "Reissued for Unicode 17.0.0": its rules GB1, GB2, GB3, GB4, GB5, GB6, GB7, GB8, GB9, GB9a, GB9b, GB9c, GB11, GB12, GB13 and GB999; GB9c, "Do not break within certain combinations with Indic_Conjunct_Break (InCB)=Linker." `https://www.unicode.org/Public/17.0.0/ucd/auxiliary/GraphemeBreakProperty.txt` and `GraphemeBreakTest.txt`, the second with 766 cases. `InCB` is in the `DerivedCoreProperties.txt` both repositories keep, from its line 13073. Its word rules run from WB1 to WB999; `auxiliary/WordBreakProperty.txt` and `WordBreakTest.txt` are beside the grapheme files, the second with 1,944 cases.
[^harfbuzz]: https://harfbuzz.github.io/clusters.html and https://harfbuzz.github.io/working-with-harfbuzz-clusters.html. At its default level a mark takes its base's cluster: "those marks are reassigned to the same initial cluster value as the base character." `/opt/homebrew/include/harfbuzz/hb-ot-layout.h` declares `hb_ot_layout_get_ligature_carets(hb_font_t *font, hb_direction_t direction, hb_codepoint_t glyph, unsigned int start_offset, unsigned int *caret_count, hb_position_t *caret_array)`; no stub of ext-harfbuzz names it.
