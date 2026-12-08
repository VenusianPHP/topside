---
type: Design
title: The Typography component, fitted glyphs
description: The design for Surface\Typography, a draft, sixth part - stage 12, glyphs fitted to the pixel grid for small upright text. What mature libraries do, the rule that a glyph is fitted across the line and never along it, the contract a face and a run gain, what each face driver fits, what the typesetter gains, when an engine draws a run fitted, what is refused, what each package changes, the tests and the build order.
tags: [topside, rendering, typography, fonts, design]
status: draft
generated: { by: claude-fable/5.2, at: 2026-12-07T23:50:00Z }
sources:
  - id: code
    resource: src/Surface/Contracts/Typography/FontFace.php
    title: FontFace, Rasterizer, Typesetter, GlyphRun, TypesetRun and OutlineMemory at 4b6c46f, and what the four engine packages chose in stage 5; read 2026-12-07
  - id: earlier
    resource: /design/typography-build.md
    title: Drawing and build, "No hinting" under how an engine draws a run, and stage 12's line
  - id: bindings
    resource: ../../php-io-extensions/freetype/stubs
    title: ext-freetype - FT_Set_Char_Size, FT_Load_Glyph, FT_LOAD_TARGET_LIGHT, FT_LOAD_NO_BITMAP and FT_Outline's fields, all bound; read 2026-12-07
  - id: freetype
    resource: https://freetype.org/freetype2/docs/reference/ft2-glyph_retrieval.html
    title: FreeType - FT_LOAD_DEFAULT, FT_LOAD_NO_HINTING and FT_LOAD_TARGET_LIGHT; the driver properties interpreter-version and hinting-engine; "The new v40 TrueType interpreter mode"; read 2026-12-07
  - id: opentype
    resource: https://learn.microsoft.com/en-us/typography/opentype/spec/tt_instructions
    title: OpenType 1.9.1 - the TrueType instruction set, and the gasp table; read 2026-12-07
---
This is the sixth part of [the Typography design](/design/typography.md): the detail of stage 12 of [its stages](/design/typography-build.md#stages).

# Status: draft

Written for Angel to read on 2026-12-07, with the parts for stages [11](/design/typography-color.md) and [13](/design/typography-lines.md). Nothing on this page is built. Its proposals are 54 to 58 of [Proposals to approve](/design/typography-build.md#proposals-to-approve). It is held to [the rules every part is held to](/design/typography-color.md#the-rules-every-part-is-held-to), and says where each bears.

# What it is

A glyph's outline moved onto the pixel grid before it is covered, so the flat tops and bottoms of small letters fall on whole rows of pixels and do not smear over two. Today no glyph is fitted: every driver loads an outline as the font file has it, so that an outline, a mask and a library's own drawing have one shape.[^earlier]

# What mature libraries do

* **Fitting is the default, and its lack shows.** FreeType: "By default, hinting is enabled and the font's native hinter (...) is preferred over the auto-hinter." Without it: "This generally generates 'blurrier' bitmap glyphs when the glyphs are rendered in any of the anti-aliased modes."[^freetype]
* **A font carries its own fitting, as a program.** For a TrueType font it is the instruction set OpenType specifies: "TrueType provides instructions for each of the following tasks and a set of general-purpose instructions."[^opentype]
* **Modern fitting moves a glyph up and down and never sideways.** FreeType's light target: "This is achieved by snapping glyphs to the pixel grid only vertically (Y-axis)", and: "This preserves inter-glyph spacing in horizontal text." Its TrueType interpreter since 2.7: "The code simply ignores all horizontal hinting instructions", and it "additionally prevents changes to the advance width of glyphs."[^freetype]
* **A library that fits has engines of its own beside the font's program.** FreeType has "the hinting engine contributed by Adobe" for CFF outlines, and an auto-hinter for a font with no program.[^freetype] Neither is a standard: each is that library's own code.

# The rule: across the line, never along it

**Proposed.** A fitted glyph's points move across the line and not along it, and its advance does not change.

* **Nothing of a text's layout changes.** A shaper's advances, a line's width, where it breaks, its box and its carets are the same fitted or not. Fitting is decided for a run when it is drawn, at a frame's scale, and a text is not set again for it.
* **A fitted glyph is an outline.** A face answers the glyph's points as they lie after fitting, and the rasterizer covers them as it covers any outline, at the quarter of a device pixel the glyph lies on along the line. So there is one rasterizer, one arithmetic and one keep of coverage, and a fitted glyph is placed as finely as an unfitted one.
* **This replaces a line of the second part,** which had stage 12 ask `FontFace::mask()` of a face with outlines.[^earlier] A mask from a face lies on a whole pixel both ways, which would move glyphs along the line by up to half a pixel against the shaper's advances. `FontFace::mask()` stays what it is: a face's own pixels, for a face with no outlines.

# What a face gains

**Proposed.** `Surface\Contracts\Typography\FittedFace`, which a face implements as well (a call added to `FontFace` would stop every package's own face loading):

```php
/** A face that fits its glyphs to the pixel grid, beside FontFace. */
interface FittedFace
{
    /** Whether the face fits its glyphs at a size: what its font asks for there. */
    public function fits(float $pixelsPerEm): bool;

    /**
     * The glyph's outline fitted for a size, in sixty-fourths of a pixel, y up: its unit is the size times 64. Null
     * for a glyph this face does not fit, which is covered from its outline. It is lent: it holds until this face is
     * next asked for a glyph.
     *
     * @param float $pixelsPerEm a whole number of sixty-fourths of a pixel, above 0
     */
    public function fitted(int $glyph, float $pixelsPerEm): ?OutlineMemory;
}
```

* **The answer is an `OutlineMemory`,** the layout a face already hands over, so nothing new crosses a contract and the rasterizer's `cover()` takes it as it is: with a unit of the size times 64, a coordinate is a sixty-fourth of a pixel.
* **A size is a whole number of sixty-fourths of a pixel,** which is how FreeType takes one. The caller rounds `size * scale` to it.
* **Null is an answer, not a fault.** A glyph the face does not fit is drawn as it is today.

# What each face fits

| Driver | Fits | How |
|---|---|---|
| `freetype` | what FreeType fits under its light target | `FT_Set_Char_Size()` at the size, `FT_Load_Glyph()` with `FT_LOAD_TARGET_LIGHT` and `FT_LOAD_NO_BITMAP`, and the slot's outline where FreeType keeps it, by address, as its unfitted outline is read today. Every call is bound[^bindings] |
| `c` | a `glyf` glyph that has a program, in a face that has `fpgm` or `prep` | the font's own program, run in `ext-letters` |
| `php` | the same | the same steps in PHP |

**What topside's own faces run.** The TrueType instruction set as OpenType 1.9.1 gives it:[^opentype] the font program `fpgm` once for a face; the control value program `prep` and the control values of `cvt `, with `cvar`'s changes at the source's coordinates, once for a size; and a glyph's own program over its scaled points, with its phantom points, and a composite's over its placed components.

* **No instruction moves a point along the line.** Where an instruction would move a point by a distance, the part of it along x is dropped, which is the interpreter rule quoted above. A glyph's advance is its unfitted one.
* **The arithmetic is the specification's:** 26.6 coordinates, 2.14 unit vectors, in integers, in the order `ext-letters`' bundle writes down, so the `c` and `php` faces answer the same points bit for bit. Where the specification leaves a step open, FreeType 2.13.2's is taken and listed in the bundle with its line, as the extension already does where a file breaks its format.
* **A program cannot hold a face without end.** Every stack, storage and function index is checked before it is used, and a glyph whose programs run more than 1,000,000 instructions is stopped.
* **A program that breaks its own rules leaves its glyph unfitted.** `fitted()` answers null for that glyph, and for every glyph of a size whose `prep` breaks them. Text is still drawn.

**What they do not fit, and why.** A `CFF` or `CFF2` glyph, and a `glyf` glyph of a font with no program, answer null. FreeType fits those with Adobe's engine and with its auto-hinter, which are that library's own heuristics with no specification to build from; code that copied them would be an imitation of one library and not a reading of a font. So on such a font the `freetype` face fits and topside's own do not. The answers still agree on every glyph's place and advance, since no driver moves a glyph along the line.

**Which sizes are fitted is the font's to say,** in its `gasp` table: a size is fitted when the range it falls in has `GASP_GRIDFIT`, "Use gridfitting", or `GASP_SYMMETRIC_GRIDFIT`. The ranges are in pixels per em, each up to its `rangeMaxPPEM`, the last one reaching every size above; at a variable font's coordinates `MVAR`'s `gsp0` to `gsp9` move them. "If the 'gasp' table is not present in a typeface, the rasterizer may apply default rules": with none, every size is fitted, as FreeType fits whenever it is asked.[^opentype] `FittedFace::fits()` answers it. The `freetype` face asks `FT_Get_Gasp()`, which its extension gains; topside's faces read the table.

# What the typesetter gains

**Proposed.** Three calls, as it gained its others:

| Call | What it does |
|---|---|
| `unfitted(GlyphRun $run, float $pixelsPerEm): array` | the glyph numbers of the run it keeps no fitted outline for at that size, and has not been told have none; none for a face that is not a `FittedFace`, and none for a face it reads natively |
| `keepFitted(FontFace $face, int $glyph, float $pixelsPerEm, ?OutlineMemory $outline): void` | keeps one fitted outline, copied into its own memory; null says the glyph is not fitted at that size |
| `fittedMask(GlyphRun $run, float $scale, MaskDepth $depth): GlyphMask` | as `mask()`, each glyph covered from its fitted outline where one is kept and from its outline where none is |

* **A fitted outline is asked when a run is first drawn fitted at a scale,** by `TypesetRun`: it asks `unfitted()` at `size * scale`, the face's `fitted()` for each glyph, and hands each answer to `keepFitted()`. That is a PHP call for a glyph seen for the first time at a size, and none in a frame after.
* **The `c` typesetter fits a `c` face's glyph natively,** as it reads its outline natively, so with the default drivers no PHP is called for a glyph.
* **What is kept.** A fitted outline is kept by face, glyph and size, and its coverage by those and the quarter of a pixel, both under `masks`, the least recently used out first. Either can be made again: a run holds its face. The second part's line that "no frame asks a face for anything" holds for a run drawn unfitted, and for a fitted one after its first frame at a scale.

# When a run is drawn fitted

**Proposed.** `Surface\Contracts\NutsAndBolts\FittedRun`, which `TypesetRun` and the `c` recorder's `CGlyphRun` implement as well:

```php
interface FittedRun
{
    /** Whether the run is drawn from its mask at this pixel scale, its glyphs fitted. */
    public function fits(float $scale): bool;
}
```

`fits()` is true when all of these hold:

1. the run's face is a `FittedFace`;
2. the face has outlines;
3. the face's `fits()` is true at `size * scale` pixels per em;
4. `typography.fitted` is true, which it is unless an application turns fitting off.

For such a run at such a scale, `GlyphRun::mask()` answers the fitted mask. Its `outline()` is unchanged.

* **An engine asks `fits()` where it chooses a form.** Today each of the four draws a face with outlines from its outline, always.[^code] From this stage: for a `FittedRun` under a transform that is a translation, when `fits()` at the frame's scale and the engine has `GlyphCapability::MASKS`, it draws the mask, at its translation rounded to a whole device pixel. In every other case it draws as today. A turned or scaled run is never fitted: a grid-fitted shape is right for one grid.
* **No size is this design's.** A font says where it is fitted, and `typography.fitted` is a switch, on by default as fitting is in FreeType. A mask of large text is kept under `masks` as any mask is, the least recently used out first.
* **No capability is added.** An engine written to stage 5 never asks `fits()` and draws the outline, which is right, only unfitted.

# What the `php` drivers do

* **The `php` face runs the programs in PHP** and uses nothing of `ext-letters` (rule 2).
* **Its work lies in FFI memory** (rules 1 and 5): the stack, the storage area, the control values, the function table and the two zones of points are memory from `PHPMemory`, read and written in place through typed pointers. PHP holds the instruction pointer, the graphics state and other scalars. The fitted points are answered at the address they were worked at.
* **The `php` typesetter** keeps a fitted outline with one native copy, as it keeps any outline, and asks the rasterizer for its coverage.

# What is refused

| What | Where | Refusal |
|---|---|---|
| A size that is not a whole number of sixty-fourths of a pixel above 0 | `FittedFace::fitted()` | names it |
| A glyph number the face lacks | the same | as `outline()` refuses it |
| A scale that is not a finite number above 0 | `FittedRun::fits()` | names it |

All are a `TypographyException`. A font's own program that fails is not a refusal: its glyph is drawn unfitted.

# What each package changes

| Package | What changes |
|---|---|
| `venusian/topside` | `FittedFace` and `FittedRun`; the typesetter's three calls in both drivers; the `c` and `php` faces as `FittedFace`s; `TypesetRun` and `CGlyphRun` as `FittedRun`s; `typography.fitted` in the config; the second part's "No hinting" lines |
| `ext-letters` | the instruction set, `cvt `, `cvar` and `gasp`; `LetterFace`'s fitted outline; the keep's fitted outlines and the fitted mask; the steps in its bundle |
| `jovian/venusian-freetype` | its face a `FittedFace` |
| `jovian/venusian-blend2d`, `-pluto`, `-thor`, `-lvgl` | each reader asks `fits()` and draws the mask for a run that does |
| `ext-freetype` | `FT_Get_Gasp`, with its `FT_GASP_*` constants |
| every other | nothing |

# Tests

Each case runs for the `c` and `php` drivers of its role. Memory is read with ext-posi, and no test uses FFI (rule 1).

* **Fixtures** are fonts the suite writes: one whose `prep` and glyph program round a stem's top to the grid, one whose program moves a point along both axes, one with a composite, one with a function and a loop, one whose program underflows its stack, one that never ends, and a variable one with `cvar`.
* **The points.** Each fixture's fitted points at two sizes, worked by hand from its bytes: the stem's top on a whole pixel; the move along x dropped and the one along y kept; the advance unchanged.
* **A broken program** answers null and its run is drawn; an endless one is stopped.
* **A glyph with no program,** and a `CFF` glyph, answer null.
* **The typesetter.** A fitted mask's rows differ from the unfitted mask's where the fixture says, and its columns do not; a glyph is asked of its face once for a size; fitted outlines go out under `masks` and are asked again.
* **`fits()`** in a `gasp` range that asks for fitting and in one that does not, at a range's last size and the one after, for a font with no `gasp`, with `typography.fitted` off, for a face that is not a `FittedFace` and for a face with no outlines.
* **A text's layout is the same** with `typography.fitted` off and on: every line, run, position and caret.
* **`jovian/venusian-freetype`'s suite** has the points FreeType answers for the first fixture, and each engine package's a fitted run upright, drawn from its mask, and the same run turned, drawn from its outline.
* **The `c` and `php` faces answer the same points** for every fixture and for every glyph of the fonts the suite ships.

# Build order

1. **The instruction set in `ext-letters`,** with its steps in the bundle and its own cases, then `LetterFace`'s fitted outline.
2. **`FittedFace`,** the `c` face over it and the `php` face in PHP.
3. **The typesetter's three calls** in `ext-letters` and both drivers.
4. **`FittedRun`,** `typography.fitted`, and `TypesetRun`'s asking.
5. **`FT_Get_Gasp` in `ext-freetype`,** then `jovian/venusian-freetype`.
6. **The four engine packages.**
7. **The second part** takes the changed lines.

[^code]: [What the code holds today](/design/typography-build.md#what-the-code-holds-today): each engine's `glyphs()` draws "a face with outlines from its outline, filled once for each rule `outline()` answers, and a face with none from its mask". `src/Surface/Contracts/NutsAndBolts/GlyphRun.php`, `mask(float $scale, MaskDepth $depth): ?GlyphMask`; `src/Surface/NutsAndBolts/OutlineMemory.php`, whose `unit` is "how many of the integers make one em".
[^earlier]: [Drawing and build](/design/typography-build.md#how-an-engine-draws-a-run): "No hinting. The `freetype` driver loads glyphs with `FT_LOAD_NO_HINTING`", and "`FontFace::mask()` is asked in this phase only of a face with no outlines; stage 12 asks it of a face with outlines, for a mask the face's own hinter fitted."
[^bindings]: `php-io-extensions/freetype/stubs`: `FT_Set_Char_Size`, `FT_Load_Glyph`, `FT_LOAD_TARGET_LIGHT`, `FT_LOAD_NO_BITMAP`; `FT_Outline`'s `n_contours`, `n_points`, `points`, `tags`, `contours` and `flags` since stage 4.
[^freetype]: https://freetype.org/freetype2/docs/reference/ft2-glyph_retrieval.html (`FT_LOAD_DEFAULT`'s note, `FT_LOAD_NO_HINTING`, `FT_LOAD_TARGET_LIGHT`); https://freetype.org/freetype2/docs/hinting/subpixel-hinting.html ("FreeType 2.7 ships the new v40 TrueType instructions interpreter version enabled by default."); https://freetype.org/freetype2/docs/reference/ft2-properties.html (`hinting-engine`: "Use the hinting engine contributed by Adobe.", "For the 'cff' module, the default engine is 'adobe'.").
[^opentype]: https://learn.microsoft.com/en-us/typography/opentype/spec/tt_instructions, "TrueType Instruction Set (OpenType 1.9.1)"; https://learn.microsoft.com/en-us/typography/opentype/spec/gasp, `GASP_GRIDFIT` (0x0001): "Use gridfitting"; `GASP_SYMMETRIC_GRIDFIT` (0x0004): "Use gridfitting with ClearType symmetric smoothing"; "The last GaspRange record in a 'gasp' table is assumed to have a rangeMaxPPEM value of 0xFFFF".
