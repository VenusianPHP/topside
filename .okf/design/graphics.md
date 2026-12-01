---
type: Design
title: Graphics
description: The design for the Graphics component, with revision 3 (a path gives its memory, and the php driver keeps paths in FFI memory) and revision 2 (the author's and reader's calls name contracts, a recorded frame is a program topside defines, a recorder keeps it its own way) - a frame described as a tree of groups and recorded pictures, the Painter an author draws with, the readers an engine implements, a recorder manager with a PHP driver, and the build stages.
tags: [topside, graphics, rendering, design]
status: stable
generated: { by: claude-fable/5.2, at: 2026-12-01T00:31:35Z }
sources:
  - id: path
    resource: src/Surface/NutsAndBolts/Path.php
    title: Path (segments kept as PHP arrays)
  - id: values
    resource: src/Surface/NutsAndBolts/
    title: Affine, Color, Gradient, LinearGradient, RadialGradient, GradientSpread
  - id: package
    resource: src/Surface/Graphics/composer.json
    title: venusian-surface/graphics
  - id: manager
    resource: src/Surface/Toolkits/Managers/ToolkitAdapterManager.php
    title: ToolkitAdapterManager (the manager and driver pattern in use)
  - id: voyager-manager
    resource: ../framework/src/Voyager/NutsAndBolts/Manager.php
    title: Manager
  - id: rejected
    resource: ../../rejected/topside/src/Surface/Rendering/CommandRecorders/CCommandRecorder.php
    title: The rejected recorder, and the calls it made on its native queue
  - id: measured
    resource: measurements run 2026-11-29, PHP 8.4 NTS, no opcache and no JIT
    title: Memory and time of recording in PHP
---

# Status: approved

Angel approved the design in conversation on 2026-11-29 ("yes"). He has not read this text. Nothing is built from it until he approves the text.

He read it that day, scaffolded the contracts, the recorders and the config from it, and had stages 1 and 2 built. Amended once, the same day: the measurement table under [Recorders](#recorders-a-manager-and-drivers) was replaced by what stage 1 measured, after he said of the first table that it was a metric the build could not meet because the expectation was false. Amended a second time that day: `Group` gained `transform()`, `clip()` and `opacity()`. As first written, a reader was handed a group in `SceneReader::enter()` and had no way to read what the group sets. Amended a third time that day: the packed numbers are 64-bit floats. As first written they were 32-bit, which made a store that keeps packed bytes round numbers and refuse large ones that `Path` holds, so two recorders answered differently for one drawing. Amended a fourth time that day: proposal 3 is withdrawn and `Outline` has no `packed()`. Packing a path's numbers in PHP to hand them to native code is geometry work done in PHP, which the project's rules forbid; it made the native recorder slower than the PHP one. A native store takes the segments as they are and packs them itself.

**How it is used once approved**

* The stages below are built in their order, as written.
* The document does not change during the build. If the build shows that something here is wrong, missing or cannot be done, the work stops and the question goes to Angel. The document changes only with his answer.
* A fact that still needs measuring is measured in the stage that names it. If the measurement disagrees with this document, that is a stop too.
* Approving this document approves stages 1 and 2. Every later stage has its own design, written and approved before it starts.

**How to read it**

Every section is marked one of two ways:

* **Agreed:** decided in conversation on 2026-11-29. What Angel said is quoted or summarized.
* **Proposed:** a detail the conversation did not settle, with a recommendation and its reason. Each is listed again in [Proposals to approve](#proposals-to-approve).

**Code that already exists**

None. `src/Surface/Graphics` holds the package files only.[^package]

# Amended 2026-11-30: a group's clip lies under the group's transform

**Decided by the reviewer on Angel's standing word for clips that day, "you decide based on how a mature library or best practices would dictate".** Nothing here said in which space a group's clip lies. The draw-list store already says it of its own group, "drawn under the group's matrix and those above it", and both engines that clip cut it there. SVG does the same: a clip path is in the user space of the element it clips.

* A group's clip is in the group's own space: the group's transform, and those of the groups above it, apply to the clip as they do to what the group holds.
* `Group::setClip()` and `clip()` say so in their docblocks. No signature changes.
* An engine that clips has a test of a group with a transform and a clip.

# Amended 2026-11-30: a clip is cut by the non-zero rule

**Agreed.** `fill()` takes a fill rule; `clip()` on the painter and the reader, and a group's clip, take a path alone, and nothing here said which rule cuts it. The first engine that clips met the question: its library clips by whatever rule its canvas last had, so one clip would cut differently by what was drawn before it. Angel left the answer to what mature libraries do: "you decide based on how a mature library or best practices would dictate".

* A clip is the inside of its path by the non-zero rule. That is the default of `fill()` here, of a clip in SVG (`clip-rule`) and of `clip()` on an HTML canvas.
* Every engine that clips sets that rule itself before it clips, whatever its library's state.
* It is stated in the docblocks of the three calls. No signature changes.

Those same libraries let an author give a clip its rule (`clip-rule`, the canvas's `clip(path, rule)`, a path's own fill type in Skia and Qt). A rule on `clip()`, with non-zero its default, would change the painter, the reader, the group, both recorders and the native store. It is not in this amendment and it does not conflict with it; it needs a revision of its own.

# Revision 3: a path's memory is handed over

**Status: approved.** Angel, 2026-11-30, after the three points of the `php` driver were explained to him: "i guessso. make sure 57 gets it too". The rules of [How it is used once approved](#status-approved) hold for it. Revision 2 stands; this adds to it and changes how the `php` driver keeps a path. Amended once, before any build: `Path` no longer implements `PathBuilder`, as written under [What a reader is handed](#what-a-reader-is-handed).

## What it is for

**Agreed**, 2026-11-30. Angel:

* "I plan to ship topside with php-side drivers on the hot path like the PHpRecorder with the intention that its for confirming your work and having something to use, but that its slower nature make it not ideal for deployment to production."
* "where it fits make the PHPRecorder use FFI, so when it comes time for my other agents to feed the DrawList to an engine's jovian the jovian has access to the memory of the path instruction."
* "performance is unimportant as long as its not slower. The point is FFI sucks, good for dev not for production. But also make the PHP Recorder able to play with freinds too".

So:

* A reader can ask a path for its memory, and gets the same answer in the same layout from either recorder.
* The `php` driver keeps its paths in memory it allocates through FFI. It is the driver for development; the `c` driver is the one for production.
* The `php` driver needs the FFI extension. Angel wrote that into `RecorderManager`: the `php` driver refuses without it, and `auto` refuses when neither extension is loaded.
* The bar for the `php` driver is "not slower than it is now". No other speed is asked of it.

## The php driver trusts its caller

**Agreed**, 2026-11-30, amending this revision after stage 5 was built and measured slower. Angel:

* "reading and conversion cost compute you can't spare when it comes to rendering pipelines, your code need to to trust the logic. THe read and conversion commands are not for production. They are for debugging only. Workflows caan't afford to validate their work thats why the logic just has to be right."
* Of moving the checks into assertions: "Idek what/why you're asserting anything in workflow code."

So, in the `php` driver:

* A call that builds a path or records an instruction checks nothing about what it is given. Not that a number is finite, not that a path has its `moveTo()`, not that a path is already recorded, not that a path came from this recorder, not that the painter's picture is already made. No refusal and no assertion stands in those calls.
* What stays in them is what the memory needs to be right, which is not validation: whether the block has room, whether this path is still at the block's end, and a segment after `close()` starting its new subpath.
* `ops()` and `bounds()` on a path are for debugging and tests. An engine package reads `memory()`.
* Where "the same rules, refusals and messages" is written of the `php` driver's paths and painter in this document, this replaces it. The native store checks what it is handed in its own code, as it does now; for a wrong call the two drivers no longer answer alike, and the shared tests of those refusals run for `c` only.
* The checks made when a tree is put together (a node of another recorder, a node added under itself, an opacity outside 0 to 1) are not in a call made for each instruction, and are not changed here.

The bar of stage 5, not slower, is withdrawn for building and recording. As built, with no checks, 10,000 paths built and filled took 15.6 ms against 14.2 ms for the driver on PHP arrays (M L L L), and 14.0 ms against 11.7 ms (M L L Z): 10 to 20% slower. Replay is not slower, and a recorded call keeps about a third of the memory. Angel, 2026-11-30, with those numbers: "keep ffi, it's the dev driver". The 14.3 ms first written here came from a copy with a fault in it and is not the driver's.

## What was measured

Under the ZTS binary, opcache off, 10,000 paths of five segments, best of 7, 2026-11-30.

| Reading 10,000 paths out of a recorder | Time |
|---|---|
| `ops()` from the `php` recorder, looped in PHP | 2.2 ms |
| `ops()` from the `c` recorder, looped in PHP | 4.2 ms |

Neither recorder can give an address today. `ops()` makes a PHP list for each segment before an engine has made one library call.

| Building 10,000 paths, the same checks as `Path` | Time | Kept for a path |
|---|---|---|
| PHP arrays, as the `php` driver is now | 13.1 ms | 1,450 bytes |
| FFI memory, two buffers of its own for each path | 16.8 ms | 746 bytes |
| FFI memory, every path writing into one block | 11.7 ms | about 275 bytes |
| The native store, for scale | 2.5 ms | 410 bytes |

A buffer for each path is slower than what exists, so it is out. One block that paths share is not slower, and keeps a fifth of the memory. The time that is left is the PHP method call for each segment, which FFI does not remove.

## The layout

**Proposed.** Topside defines it, as it defines the program. A path's memory is two blocks:

| Block | Holds |
|---|---|
| Kinds | One byte for each segment, in order: the letter `ops()` gives it. `M` 77, `L` 76, `Q` 81, `C` 67, `Z` 90. |
| Numbers | The segments' numbers in the same order, each a 64-bit float in the machine's byte order. Two for `M` and `L`, four for `Q`, six for `C`, none for `Z`. |

Two blocks, not one with kinds and numbers mixed: every number is then aligned, and a block of kinds beside a block of numbers is the form the path calls of the libraries surveyed take.

## What a reader is handed

**Proposed.** `Outline` gains one method:

```php
namespace Surface\Contracts\NutsAndBolts;

interface Outline
{
    public function ops(): array;

    public function bounds(): ?array;

    /** Where the path's segments are, laid out as the design says. */
    public function memory(): PathMemory;
}
```

```php
namespace Surface\NutsAndBolts;

/** A path's segments in memory: the kinds, then the numbers. */
final readonly class PathMemory
{
    public function __construct(
        public int $kinds,      // address of the kinds; 0 for a path with no segment
        public int $segments,   // how many kinds
        public int $numbers,    // address of the numbers; 0 when there are none
        public int $count,      // how many numbers
        public object $owner,   // kept so the memory outlives its reader
    ) {}
}
```

* Addresses are plain integers. Every extension call that takes memory takes an integer, so a package hands one on with no FFI of its own. No FFI object leaves the `php` driver.
* A path a reader is handed is a kept one. Its memory does not change and does not move while `owner` is held.
* A path that is still being built answers too. Its answer holds until the next segment is added to it.
* `ops()` stays, for a package whose library has no call that takes memory.
* `Path` in `Surface\NutsAndBolts` no longer implements `PathBuilder`, and so is no `Outline`. It keeps its segments as PHP arrays, so it could answer `memory()` only by packing them in PHP, which the rules forbid. No recorder takes one, and with `PHPPath` no longer built on it, nothing needs it to be an `Outline`. Its methods do not change.

## The php driver

**Proposed.**

* The recorder owns blocks of memory, allocated through FFI. A path of the recorder's writes each segment into the current block as the author's call is made. No path has buffers of its own.
* Nothing is packed later. No PHP code walks a path's segments to put them into memory.
* **A path is a range of a block.** Keeping a path for a recorded call costs no copy: memory already written is never written again, so the kept path is that range and the author's path goes on after it.
* **Two paths built by turns.** A path that is added to after another path has written into the block has its segments moved to the block's end first, by one native copy (`FFI::memcpy`), and goes on from there. A path built from start to end with no other between, the usual case, is never copied.
* **A full block.** The recorder takes a new one, and a path in the middle of being built moves to it the same way. The size of a block is a parameter of the recorder with a default; stage 5 measures two sizes and the default is the better.
* **Freeing.** A path and a picture hold the blocks their paths are in. A block is freed when nothing holds it.
* `PHPPath` implements `PathBuilder` over that memory and no longer extends `Path`. Its rules, refusals and messages are the ones it has now. `ops()` and `bounds()` are worked out from the memory when asked.
* FFI is used inside `Surface\Graphics\Drivers\PHP` and nowhere else in topside.

## The c driver

**Proposed.** The native store keeps a path as the two blocks, and its path gains the two addresses and the two counts. `CPath::memory()` gives them. The store's `packed()`, one string with kinds and numbers mixed, goes: nothing in topside or in a package calls it.

## The same program as one block

Revision 2 says the PHP recorder cannot build a block without walking paths in PHP. For paths that no longer holds: both recorders hold them as memory. The whole program as one block is still a later design.

## Stages

**Proposed.** Tests and one measurement under the ZTS binary.

### 5. The layout, `memory()` and the php driver

`PathMemory`, `Outline::memory()`, and the `php` driver on blocks. A shared test builds paths, reads the bytes at the addresses and compares them with bytes written by hand. Measured once, against the driver as it is now, 500 and 10,000 calls: build and record, and replay, are not slower.

### 6. The native store

The store's two blocks and addresses, `CPath::memory()`, and the shared test of stage 5 passing for `c` with the same expected bytes.

## Proposals to approve

1. The layout: a block of kinds and a block of numbers, as the table says.
2. `Outline::memory()` and `PathMemory`, with addresses as integers.
3. The `php` driver's paths in blocks the recorder owns, a path as a range, and the move by one native copy when paths are built by turns or a block is full.
4. `PHPPath` no longer extends `Path`.
5. The native store keeps two blocks and loses `packed()`.
6. Stages 5 and 6.

# Revision 2: the faces name contracts

**Status: approved.** Angel, 2026-11-29: "approved, tell 57 to start stage 3". The rules of [How it is used once approved](#status-approved) hold for it: it does not change during the build, and a measurement that disagrees with it is a stop. Amended twice, that day; the second is marked where it is, under [The two faces](#the-two-faces). The first: `SolidPaint`'s method is `components()`. It was written as `rgba()`, which `Color` already has as a static constructor, so the class could not have implemented it. Stages 1 and 2 were built from the sections below it; this section says what in them was wrong and what replaces it.

## What went wrong

**Agreed**, 2026-11-29. Stage 2 measured the native recorder slower than the PHP one. Angel: "If C land is slower than PHP land you did something 100% wrong."

It was the design, in three places:

* The author's and the reader's calls name concrete classes: `Path`, `Affine`, `Stroke`, `Color|Gradient`. Each stores its data in PHP. A recorder that keeps its data elsewhere is forced to accept and give back those PHP objects, so everything is made in PHP first and carried over afterward. Of 19.2 ms to record 10,000 fills, the native store took 0.9; building the `Path` objects took 9.0.
* Proposal 3 had a path's numbers packed in PHP for the store. That is geometry work in PHP, which the project forbids. Angel: "You let 57 violate one of your own rules and you accepted it." It is withdrawn.
* A wrapper painter sat between the author and every driver, and the native driver's objects passed each call through the recorder. Each was a PHP call per operation that did no work.

Angel named the fault: "there's a scoping issue. You're struggling to have C do the work because of abstract objects defined in topside while making drawlist agnostic and unaware of its involvement in topside."

## A recorded frame is a program

**Agreed.** Angel: "the output from c or php is just some kind of pseudo code."

* The **instructions** are fill, stroke, save, restore, transform and clip, in a tree of groups that sets the order and the transform, clip and opacity they run under.
* The **operands** are what an instruction carries: an outline, a paint, a stroke style, a matrix, a fill rule.

It says what to draw and nothing of how. An engine is the interpreter: it carries out each instruction with its own library.

## Topside owns the definition of the program

**Agreed.** Angel: "the output from both PHP and C recorders need to be some generic format ... something that can be interpreted by every jovian against their parent extension", "because the PHP driver is coupled to topside but the drawlist extension is not", "except via its topside driver."

* The definition has two parts, both in topside: the instruction set (the readers) and the operand contracts (below).
* An engine package reads only those. It never learns which recorder made a program.
* **The same author calls give the same program from every recorder:** the same instructions in the same order, with operands that answer every question of their contract with the same values.
* A recorder keeps the program however it likes. Angel: "drawlist can have c versions of whatever it needs to have the same output the PHP driver would hand off."
* A native store defines its own types in ordinary 2D shapes and knows nothing of topside. The driver in topside is the one place that says one of those types counts as an operand here. Angel: "As long as ext-drawlist has no idea its plugged into topside and topside only calls it from the CDrawListRecord and nowhere else, im good."

## The operand contracts

**Proposed.** Each is the list of what an engine may ask. None says how the answer is stored.

```php
namespace Surface\NutsAndBolts;

/** A path as it is read. (Exists; `packed()` is removed.) */
interface Outline
{
    /** @return list<array> ['M', x, y], ['L', x, y], ['Q', cx, cy, x, y], ['C', c1x, c1y, c2x, c2y, x, y], ['Z'] */
    public function ops(): array;

    /** @return array{float, float, float, float}|null min x, min y, max x, max y of every point and control point */
    public function bounds(): ?array;
}

/** A path as it is built. */
interface PathBuilder extends Outline
{
    public function moveTo(float $x, float $y): static;

    public function lineTo(float $x, float $y): static;

    public function quadTo(float $cx, float $cy, float $x, float $y): static;

    public function cubicTo(float $c1x, float $c1y, float $c2x, float $c2y, float $x, float $y): static;

    public function close(): static;
}

interface Matrix
{
    /** @return array{float, float, float, float, float, float} a, b, c, d, e, f */
    public function toArray(): array;
}

interface StrokeStyle
{
    public function width(): float;

    public function cap(): StrokeCap;

    public function join(): StrokeJoin;

    public function miterLimit(): float;

    /** @return list<float> */
    public function dashes(): array;

    public function dashOffset(): float;

    /** How far past an outline's box the stroke may draw. */
    public function reach(): float;
}

/** What fills or strokes: one of the two below. */
interface Paint {}

interface SolidPaint extends Paint
{
    /** @return array{float, float, float, float} red, green, blue, alpha, each 0 to 1 */
    public function components(): array;
}

interface GradientPaint extends Paint
{
    /** 'linear' or 'radial'. */
    public function kind(): string;

    /** @return list<float> linear: x0, y0, x1, y1; radial: cx, cy, radius */
    public function geometry(): array;

    /** @return list<array{float, float, float, float, float}> offset, red, green, blue, alpha */
    public function stops(): array;

    public function spread(): GradientSpread;
}
```

The classes topside has become the PHP versions of these, and are still made with `new` wherever they are made today:

| Class | Implements | Gains |
|---|---|---|
| `Path` | `PathBuilder` | nothing |
| `Affine` | `Matrix` | nothing; `toArray()` exists |
| `Stroke` | `StrokeStyle` | a method for each of its properties |
| `Color` | `SolidPaint` | `components()` |
| `LinearGradient`, `RadialGradient` | `GradientPaint` | `geometry()`, `stops()`, `spread()` |

`Color` stays a plain value for the toolkit adapters, which use it in sixteen files and are not changed.

## The two faces

**Proposed.** The same calls as before, with contracts where the classes were.

```php
interface Painter
{
    public function fill(Outline $path, Paint $paint, FillRule $rule = FillRule::NON_ZERO): static;

    public function stroke(Outline $path, Paint $paint, StrokeStyle $stroke): static;

    public function save(): static;

    public function restore(): static;

    public function transform(Matrix $matrix): static;

    public function clip(Outline $path): static;
}

interface PictureReader
{
    public function fill(Outline $outline, Paint $paint, FillRule $rule): void;

    public function stroke(Outline $outline, Paint $paint, StrokeStyle $stroke): void;

    public function save(): void;

    public function restore(): void;

    public function transform(Matrix $matrix): void;

    public function clip(Outline $outline): void;
}
```

`Group::setTransform()` and `transform()` take and give a `?Matrix`; `setClip()` and `clip()` a `?Outline`.

`Recorder` gains one call:

```php
/** An empty path kept the way this recorder keeps paths. */
public function path(): PathBuilder;
```

* A path from `path()` is the recorder's own. With a native recorder each `moveTo()` writes into the store as it is called: the path is never held in PHP and is never converted.
* A recorded call keeps the path as it was when recorded. A segment added afterward does not reach the picture.
* **A path comes from the recorder, and no other is taken.** Amended 2026-11-29, after stage 4 measured the native recorder slower than the PHP one for paths made with `new Path()` (17.1 ms against 15.0 for 10,000). Angel: "why are you allowing the author to conjure a path instead of providing them with the generic method that give the correct object to the correct driver?" The painter and a group's clip refuse an outline this recorder did not make, with every recorder, in the same words, as a group refuses a node another recorder made. The author's way to a path is `path()`, on the recorder and on the painter:

```php
interface Painter
{
    /** An empty path kept the way the recorder of this picture keeps paths. */
    public function path(): PathBuilder;
}
```

* A matrix, a stroke style and a paint the recorder did not make are still taken: an `Affine`, a `Stroke`, a `Color`, a gradient. Each is a handful of numbers; the recorder asks it its contract's questions once and keeps one operand of its own for it.
* What a reader is handed are the recorder's own operands. A native recorder holds no PHP object in a program.

## The handoff is one object

**Agreed.** Angel: "I don't see the method in either recorder ... I thought whatever method hands off the node-shaped draw list to the engine it would be in a standard object", and: "you hand the jovian the DrawList object ... you still call the generic (but not abstract) DrawList's methods and it calls the api of the embedded DrawList."

He is right that the method is missing. As built, an engine is handed nothing: it would have to be given the author's root group and call `read()` on it, and ask the recorder for `changed()`.

* `Surface\Graphics\DrawList` is a concrete class. It holds the active recorder's own list for one tree: PHP nodes from the `php` recorder, the store's nodes from a native one.
* A native list implements no topside contract and does not need to. Both lists answer the same calls, and `DrawList` is the typed thing an engine holds.
* An engine calls `DrawList`; `DrawList` calls the list inside it. That is one PHP call for a frame, not one for an instruction.

**Proposed:**

```php
namespace Surface\Graphics;

final class DrawList
{
    /** Walks the tree in paint order, calling $reader for each group and picture. */
    public function read(SceneReader $reader): void;

    /** @return list<array{float, float, float, float}> The rects, x, y, width, height, where the tree differs from the last time this was asked. */
    public function changed(): array;

    /** Changes whenever anything in the tree changes. */
    public function revision(): int;
}
```

Angel's names for the parts, 2026-11-29: the `php` recorder returns a `PHPFrameManifest`; the `c` recorder, "the proxy for ext-drawlist", returns a `CFrameManifest` that "doesn't extend or implement any Surface\\Contracts interface"; `DrawList` accepts either as its `$manifest`, and `$draw_list->changed()` calls `$this->manifest->changed()`.

What comes back through `DrawList` is one of three kinds:

| What comes back | Example | Wrapped? |
|---|---|---|
| Plain values | the rects of `changed()`, `revision()` | No. They are lists of numbers and an int. |
| A node handed to a reader | the group in `SceneReader::enter()`, the picture in `picture()` | The topside object the author already holds for that node, made once when the node was made. None is made during a walk. |
| An operand inside an instruction | the outline, paint, stroke style and matrix | No. The recorder's own object, as below. |

`DrawList` takes `PHPFrameManifest|CFrameManifest`. Both are classes of this component; `CFrameManifest` is the `c` recorder's proxy for the store's list.

`Recorder::list(Group $root): DrawList` makes it. `Recorder::changed()` is removed: it is asked of the `DrawList`.

The same holds for what an author is handed. A picture, a group and a painter are topside classes that hold the recorder's own object and call it. Each is called once for a picture or a tree, or is the one call under rule 2.

It does not hold for an operand inside an instruction. Stage 2 measured it: a native replay of 10,000 instructions took 0.45 ms with nothing in between and 1.7 ms through one forwarding object for each, behind the `php` recorder's 1.0 ms. So a reader is handed the recorder's own operand, and for a native recorder this component declares, for each of the store's operand types, an empty class that extends it and names the contract. No method of it runs in PHP.

Whether a path being built is the store's own object or a topside class in front of it is measured in stage 4, and the faster is kept.

## Rules for every driver

**Proposed.**

1. No PHP code packs, converts or walks the points of a path for a store.
2. One PHP call lies between the author's call on the painter and the recorder's store. No wrapper object stands in front of a driver's painter. The pairing of `save()` and `restore()` and the refusal of a painter after its picture is recorded keep their messages, checked without one.
3. Nothing stands between a native store's replay and the reader: the store calls the reader with the operands themselves.
4. The native store is first class to this component. Angel, 2026-11-29: "ext-drawlist, while implemented to be generic and reusable outside of topside, to topside it's a first class citizen. Graphic's isn't modular", as a filesystem component expects its S3 driver to be one known integration. So the Graphics component names the store and its classes wherever it needs to. Nothing in topside outside the Graphics component names it, no engine package ever sees it, and the store names nothing of topside. A test holds the first of those. `RecorderManager::extend()` still takes a recorder of someone's own; that is not the same scope as integrating a graphics library.
5. A shared test records the same calls with every driver, reads the programs with one logging reader, and compares each log with one expected log written by hand. No driver's output is the expected value of another.

## The same program as one block

**Proposed, for a later design.** Angel: "wouldn't handoff be even faster if the draw list was standardized structured content?"

A native recorder already holds a program as flat memory. With a written, versioned layout it can be given whole, by address, to a reader that is native code or that uploads to a GPU; nothing is parsed. Text forms such as JSON are slower than what exists, since every number is printed and parsed. A reader that drives its library from PHP gains nothing from the block and keeps the reader calls.

The block is an extra a recorder may offer, never what an engine depends on: the PHP recorder cannot build it without breaking rule 1. Its layout gets its own design when the first native reader exists, and is measured then.

## What this replaces below

* [What the author draws with](#what-the-author-draws-with) and [How an engine reads a frame](#how-an-engine-reads-a-frame): the signatures above.
* [Readers take an Outline, not a Path](#readers-take-an-outline-not-a-path): `Outline` stays; the painter takes it too.
* [Recorders](#recorders-a-manager-and-drivers): the measured table stands as the record of stage 1. Its conclusion that no recorder removes the cost of building paths is withdrawn: `path()` removes it.
* Proposal 3: withdrawn.

## Stages

**Proposed.** Tests and measurements run under the ZTS binary; the NTS binary must pass too.

### 3. The contracts and the php driver

The operand contracts, the classes that implement them, the two faces, `Recorder::path()`, and rules 1, 2 and 5 for the `php` driver. Measured: record and replay, 500 and 10,000 calls, against stage 1's numbers; neither may be slower.

### 4. The native recorder

The store gains its own path, matrix, stroke style and paints, and holds no value of its caller. The `c` driver is rebuilt on rules 1 to 5. It is done when, side by side with the `php` driver in one process, with paths from `path()`:

| Measured, 500 and 10,000 calls | Bar |
|---|---|
| Build the paths and record | `c` faster |
| Replay, first and later | `c` faster |
| Kept per call | `c` smaller |

A line that is missed is not reported as done: the step that holds the time is found and fixed.

# What the component is

**Agreed.** Graphics is what an author writes to. It produces a description of a frame and never draws. It builds on the value types topside has: `Path`, `Color`, `Affine` and the gradients.[^values]

It is built first, before any engine or target, on Angel's word: "Since you said this was a topside only component I want to build it out first."

# A frame is a tree

**Agreed.** Asked "so which methodology are we using?", the answer given and approved was the tree.

* A **group** is a branch. It holds child nodes, and a transform, a clip and an opacity that apply to everything under it.
* A **picture** is a leaf. It holds recorded drawing calls and never changes once recorded.

An author who draws once has a tree with one picture. An author with a scene that lasts keeps the tree and changes its nodes. A node that did not change is not recorded again.

```php
namespace Surface\Contracts\Graphics;

/** Anything in a frame's tree. */
interface Node
{
    /** Changes whenever this node, or anything under it, changes. */
    public function revision(): int;

    public function read(SceneReader $reader): void;
}

/** A branch: what it sets applies to everything under it. */
interface Group extends Node
{
    public function add(Node $node): static;

    public function remove(Node $node): static;

    /** @return list<Node> */
    public function children(): array;

    public function setTransform(?Affine $transform): static;

    public function setClip(?Outline $clip): static;

    public function setOpacity(float $opacity): static;

    public function transform(): ?Affine;

    public function clip(): ?Outline;

    public function opacity(): float;
}

/** A leaf: recorded drawing calls. It never changes once recorded. */
interface Picture extends Node
{
    public function replay(PictureReader $reader): void;

    /** @return array{float, float, float, float}|null x, y, width, height; null when it draws nothing */
    public function bounds(): ?array;
}
```

# What the author draws with

**Agreed.** Each call is recorded in order. Nothing is drawn, flattened or put through a transform when it is recorded.

```php
interface Painter
{
    public function fill(Path $path, Color|Gradient $paint, FillRule $rule = FillRule::NON_ZERO): static;

    public function stroke(Path $path, Color|Gradient $paint, Stroke $stroke): static;

    public function save(): static;

    public function restore(): static;

    public function transform(Affine $matrix): static;

    public function clip(Path $path): static;
}
```

Two more calls were agreed, `image()` and `glyphs()`. Each takes a type that has no design yet. They are added by the stages that design those types; see [Stages](#stages).

# How an engine reads a frame

**Agreed.** Angel on the rule that topside never translates a frame for an engine: "i thought that was always the goal."

An engine implements two readers with its own library's calls. Topside calls them in order and hands over curves and transforms as they were recorded.

```php
interface PictureReader
{
    public function fill(Outline $outline, Color|Gradient $paint, FillRule $rule): void;

    public function stroke(Outline $outline, Color|Gradient $paint, Stroke $stroke): void;

    public function save(): void;

    public function restore(): void;

    public function transform(Affine $matrix): void;

    public function clip(Outline $outline): void;
}

interface SceneReader
{
    public function enter(Group $group): void;

    public function leave(Group $group): void;

    public function picture(Picture $picture): void;
}
```

An engine that draws at once does so in each method. An engine that keeps its own scene keeps one object per node and uses `revision()` to skip a node that did not change.

The rejected recorder shows what this replaces. Topside called its native queue's `append()` 21 times to push commands the queue's fixed shapes lacked, read `matrix()` back 20 times to bake the transform into commands itself, and called `lower()` to turn shapes into one library's struct layout.[^rejected] None of the three exists here.

# Readers take an Outline, not a Path

**Agreed**, as one of the two changes approved with the driver pattern.

`Path` is a final class that keeps its segments in PHP arrays.[^path] A store that keeps geometry packed would have to build a `Path` for every fill on replay. So a reader receives a read-only view. `Path` implements it; a store may hand out its own.

```php
interface Outline
{
    /** @return list<array> ['M', x, y], ['L', x, y], ['Q', cx, cy, x, y], ['C', c1x, c1y, c2x, c2y, x, y], ['Z'] */
    public function ops(): array;

    /** @return array{float, float, float, float}|null */
    public function bounds(): ?array;
}
```

A third method that gave the segments as one packed string was proposed and built, then withdrawn; see the status section.

# Recorders: a manager and drivers

**Agreed.** Angel: "it sounds like a no brainer to write that extension, and make it optional via the manager driver pattern, so there's a php recorder and a c recorder for topside."

* Topside holds the manager and the `php` driver. The `php` driver always works and needs no extension.
* A second driver, backed by a native store, lives in a package of its own and registers itself with the manager. Topside does not name it.
* Pictures and groups come from the driver. A node belongs to the store that made it.

The `php` driver as built in stage 1, measured:[^measured]

| Measured, each fill with a new four-segment path | 500 calls | 10,000 calls |
|---|---|---|
| Build the `Path` objects, before any recorder sees them | 0.58 ms | 11.8 ms, 1,264 bytes each |
| Record | 0.09 ms | 2.0 ms |
| Kept per recorded call | 402 bytes | 402 bytes |
| Replay to a reader | 0.05 ms | 1.4 ms |

Of the 402 bytes, about 170 are the copy of the path the recorder keeps, so that a segment added to the author's path later cannot change a recorded picture.

Recording is cheap in PHP. Building `Path` objects costs about six times as much, and that cost is in the author's code: no recorder removes it. Geometry is also where memory goes: a 200-point contour is 50 KB as lists of `[x, y]` and about 7 KB packed as 64-bit floats.

**Proposed:** the driver contract, and the names around it.

```php
interface Recorder
{
    /** Record what $draw paints into a picture. @param Closure(Painter): void $draw */
    public function record(Closure $draw): Picture;

    public function group(): Group;
}
```

# Operations beyond these

**Agreed**, with Angel's warning: "it reads correct, but sounds like a slippery slope if not done right." Three rules hold it:

* An operation enters the vocabulary only when at least two unlike libraries have it as their own call.
* The set of capabilities is closed and topside owns it. A package cannot add one.
* An operation is defined by its meaning here, never by how one library behaves.

An engine states as data which capabilities it has. An author can ask before using one. An engine that meets an operation it lacks refuses it by name; nothing draws in its place.

No operation beyond fill, stroke and the state calls is in this document. The first set comes from a survey of the engines, in its own design.

# Proposals to approve

1. **Names.** Contracts in `Surface\Contracts\Graphics`: `Node`, `Group`, `Picture`, `Painter`, `PictureReader`, `SceneReader`, `Outline`, `Recorder`. Classes in `Surface\Graphics`. The manager is `RecorderManager`, registered as `graphics.recorders`; its default driver is read from `config('graphics.recorder', 'php')`. Reason: the form `ToolkitAdapterManager` and `toolkits.default` have.[^manager]
2. **`Recorder`** as written above: `record(Closure): Picture` and `group(): Group`.
3. **Withdrawn.** `Outline::packed()`: see the status section.
4. **`FillRule`**, an enum with `NON_ZERO` and `EVEN_ODD`.
5. **`Stroke`**, a value with a width, a cap (`BUTT`, `ROUND`, `SQUARE`), a join (`MITER`, `ROUND`, `BEVEL`), a miter limit, and a dash list with its offset.
6. **`save()` and `restore()` must pair inside one picture.** A picture recorded with more of one than the other is refused when recording ends. Reason: a picture is replayed whole, and a reader must not be left with state from it.
7. **Opacity outside 0 to 1, a transform or a number that is not finite:** refused when it is set, with the value named.
8. **A node has one parent.** Adding a node that already has a parent is refused. Reason: `revision()` rises through one chain.
9. **Changed regions.** `Recorder::changed(Group $root): list<array{float, float, float, float}>` gives the rects where the tree differs from the last time it was asked, from each changed node's bounds through the transforms above it. Reason: the rejected recorder's `changed()` and `drawn()` were called 9 times, so a target needs this; and a native store can do the comparison itself.

# Stages

**Proposed.** Each stage ends with a report to Angel of what was built and what its checks showed.

## 1. Contracts, the manager and the php driver

Everything in this document. Tests only: no engine, no target, no window. The tests are written against the contracts and take the driver as a parameter, so a second driver runs the same tests unchanged.

Measured in this stage: memory and time of the `php` driver for 500 and 10,000 recorded calls, against the table above.

## 2. The second driver

The native store, in its own extension, and the package that registers it as a driver. It keeps the tree and packed outlines and compares frames. It does not flatten, apply a transform or translate a shape for an engine. The stage 1 tests run against it.

## Later, each with its own design

* Images: an `Image` type and `Painter::image()`.
* Text: `Painter::glyphs()`, with the glyph run the typography design defines.
* The first capability set, from a survey of the engines.
* The 3D face.

[^path]: `Path` keeps `$ops` as a PHP array and has `ops()`, `bounds()`, `transformed()` and `flatten()`.
[^values]: `src/Surface/NutsAndBolts/`: `Affine`, `Color`, `Gradient`, `GradientSpread`, `LinearGradient`, `Path`, `RadialGradient`.
[^package]: `venusian-surface/graphics`, autoload `Surface\Graphics\`.
[^manager]: `ToolkitAdapterManager extends Manager`, with `getDefaultDriver()` reading `config('toolkits.default', 'null')`.
[^rejected]: Counted in `rejected/topside/src`: `append(` 21, `matrix(` 20, `changed(` 5, `drawn(` 4, `lower(` 3.
[^measured]: Run 2026-11-29 on PHP 8.4 NTS with opcache and JIT off, against the stage 1 code; best of seven runs for each time. The table first written here was measured on a sketch with no real `Path` and no kept copy, and gave 150 bytes a call and 1.4 ms to record 10,000 calls; stage 1 showed it wrong.
