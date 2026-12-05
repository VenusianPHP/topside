---
type: Module
title: Graphics
description: What exists of the Graphics component - the contracts and operand contracts, DrawList, the recorder manager with its php and c drivers, the rules every driver shares, what a driver supplies, and what both drivers measured.
resource: src/Surface/Graphics/
tags: [topside, graphics, recorders]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-04T19:53:53Z }
sources:
  - id: design
    resource: .okf/design/graphics.md
    title: Graphics design
  - id: contracts
    resource: src/Surface/Contracts/Graphics/
    title: Node, Group, Picture, Painter, PictureReader, SceneReader, Recorder
  - id: operands
    resource: src/Surface/Contracts/NutsAndBolts/
    title: Outline, PathBuilder, Matrix, StrokeStyle, Paint, SolidPaint, GradientPaint and the enums FillRule, GradientSpread, StrokeCap, StrokeJoin
  - id: list
    resource: src/Surface/Graphics/DrawList.php
    title: DrawList
  - id: painter
    resource: src/Surface/Graphics/Drivers/PHP/PHPPainter.php
    title: PHPPainter and PHPOperands
  - id: memory
    resource: src/Surface/Graphics/Drivers/PHP/PHPPath.php
    title: PHPPath, PHPBlocks, PHPBlock and PHPBlockOwner
  - id: c
    resource: src/Surface/Graphics/Recorders/CDrawListRecorder.php
    title: CDrawListRecorder and the C* classes in Surface\Graphics\Drivers\C
  - id: manager
    resource: src/Surface/Graphics/RecorderManager.php
    title: RecorderManager
  - id: base
    resource: src/Surface/Graphics/Recorders/DrawListRecorder.php
    title: DrawListRecorder
  - id: php
    resource: src/Surface/Graphics/Recorders/PHPDrawListRecorder.php
    title: PHPDrawListRecorder
---

# The pieces

Stages 1 to 4 of the [design](/design/graphics.md): contracts, operand contracts, the manager, `DrawList` and its two drivers. No engine, no target, no window.

| Piece | Where | What it is |
|---|---|---|
| Contracts | `Surface\Contracts\Graphics` | `Node`, `Group`, `Picture`, `Painter`, `PictureReader`, `GlyphReader`, `SceneReader`, `Recorder` |
| Operand contracts | `Surface\Contracts\NutsAndBolts` | what an engine may ask of what an instruction carries, and the enums `FillRule`, `GradientSpread`, `StrokeCap`, `StrokeJoin`; the classes that implement them are in `Surface\NutsAndBolts`; see [Operands](#operands) |
| Draw list | `Surface\Graphics\DrawList` | final; what an engine is handed for one tree |
| Manager | `Surface\Graphics\RecorderManager` | drivers `php`, `c` and `auto`; registered as `graphics.recorders` by `GraphicsServiceProvider` |
| Base recorder | `Surface\Graphics\Recorders\DrawListRecorder` | every rule that is topside's own, so every driver refuses alike |
| `php` driver | `PHPDrawListRecorder`, with `PHPGroup`, `PHPPicture`, `PHPPainter`, `PHPNode`, `PHPFrameManifest`, `PHPPath`, `PHPBlocks`, `PHPBlock`, `PHPBlockOwner` and `PHPOperands` in `Surface\Graphics\Drivers\PHP`; `Boxes` in `Surface\Graphics` | nodes, calls and operands in PHP objects, paths in memory allocated through FFI; needs the FFI extension; the driver for development |
| `c` driver | `CDrawListRecorder`, with `CGroup`, `CPicture`, `CPainter`, `CNode`, `CFrameManifest`, `COperands` and the operand classes `CPath`, `CMatrix`, `CStrokeStyle`, `CSolidPaint`, `CGradientPaint` in `Surface\Graphics\Drivers\C` | storage in the `drawlist` extension's native store |

# Operands

| Contract | Questions | Topside's class |
|---|---|---|
| `Outline` | `ops()`, `bounds()`, `rect()` (min x, min y, max x, max y when the path is one closed axis-aligned rectangle: `M`, three or four `L`, an optional `Z`, either winding, a fourth `L` returning to the start, every edge with a length; else null), `memory()` | `PHPPath`, `CPath` |
| `PathBuilder` extends `Outline` | `moveTo()`, `lineTo()`, `quadTo()`, `cubicTo()`, `close()` | `PHPPath`, `CPath` |
| `Matrix` | `toArray()` | `Affine`; `CMatrix` |
| `StrokeStyle` | `width()`, `cap()`, `join()`, `miterLimit()`, `dashes()`, `dashOffset()`, `reach()` | `Stroke`; `CStrokeStyle` |
| `SolidPaint` extends `Paint` | `components()` | `Color`; `CSolidPaint` |
| `GradientPaint` extends `Paint` | `kind()`, `geometry()`, `stops()`, `spread()` | `LinearGradient`, `RadialGradient` (through `Gradient`); `CGradientPaint` |

The classes are made with `new` as before and keep their properties; `Color::rgba()` is still the static constructor.[^operands]

# Faces

`Painter` and `PictureReader` take `Outline`, `Paint`, `StrokeStyle` and `Matrix`. `Group::setTransform()` and `transform()` take and give a `?Matrix`, `setClip()` and `clip()` a `?Outline`; an engine reads them in `SceneReader::enter()`, with `opacity()`. `Recorder` has `record()`, `group()`, `path()` (an empty path kept the recorder's way) and `list($root)`; `Painter` has `path()` too, so an author drawing needs nothing but the painter.

The clip of `Painter::clip()`, `PictureReader::clip()` and `Group::setClip()` is the inside of the path by the non-zero rule. A group's clip lies under the group's transform.

`Painter::glyphs()` records a `GlyphRun` with a paint. `PictureReader` has the six calls `fill()`, `stroke()`, `save()`, `restore()`, `transform()` and `clip()`; a reader that draws runs implements `GlyphReader`, whose one call is `glyphs()`, beside it. `Picture::replay()` makes every other call in order and passes a run over for a reader that is not a `GlyphReader`, throwing nothing; the `c` recorder tells the store so with `replay()`'s fourth argument. `Picture::holdsGlyphs()` says whether a run was recorded, from the painter, whatever its ink.

# DrawList

`read(SceneReader)`, `changed()` and `revision()` (the root's), each one call on the recorder's own list; `runs()`, whether a picture in the tree recorded a run, worked out once for each revision and kept: the `php` list asks its pictures over the tree, the `c` list asks the store's root group in one call; the constructor takes `PHPFrameManifest|CFrameManifest`. `list()` refuses a root another recorder made, and makes a new draw list each time. The memory `changed()` compares against is the draw list's: two draw lists of one tree answer apart, and an engine keeps the one it was handed.[^list]

# Manager

`RecorderManager extends Manager`; `getDefaultDriver()` reads `graphics.recorder` (default `auto`). `auto` makes the `c` driver when `extension_loaded('drawlist')`, else the `php` one. `c` throws `RuntimeException` ("Missing drawlist extension. Install with pie install php-io-extensions/drawlist") when the extension is absent. A package adds a driver with `extend()`.[^manager]

# Rules the base recorder holds

| Rule | Where it is checked | Refusal |
|---|---|---|
| `save()` and `restore()` pair inside one picture (`c` driver) | when recording ends | with both counts; a `restore()` with no `save()` before it is refused too, though the counts match |
| A painter takes no calls once its picture is recorded (`c` driver) | the call | refused |
| Opacity is finite and from 0 to 1 | `setOpacity()` | names the value |
| A transform has finite components | `setTransform()` | names the value |
| A node comes from this recorder, is not the group or above it, and has no parent; `list()` takes a root of this recorder's too | `add()`, `list()` | refused |
| An outline comes from this recorder's `path()`, or from the `path()` of one of its painters | the `c` painter's `fill()`, `stroke()`, `clip()`; `Group::setClip()` in both drivers | "An outline belongs to the recorder that made it; this one did not come from this recorder. Take one from path()." A refused call records nothing and changes nothing |

A picture's own transforms, or the groups' above it, that multiply past a finite number are refused when the product is worked out: by `bounds()` and by `DrawList::changed()`, which keeps what it saw last. Replay is not affected.

These refusals are a `Surface\Contracts\Graphics\GraphicsException`, a `RuntimeException`. The value classes in `Surface\NutsAndBolts` refuse with `InvalidArgumentException`; a `Stroke` also refuses a width and a miter limit whose `reach()` is not finite.

One call lies between the author's call on the painter and the store: each driver's painter implements `Painter` and no object stands in front of it. `record()` runs the drawing and has the driver make the picture; nothing else. `CDrawListRecorder` asks `CPainter::finish()` for the pairing (two messages, the counts) in `seal()`, and closes its painters after `record()` whether the drawing returned or threw, so a closed painter refuses. **The `php` driver trusts its caller** ([design](/design/graphics.md#the-php-driver-trusts-its-caller)): its painter and its paths check nothing they are given. The shared tests of those refusals run for `c` alone (the `native recorder` dataset).[^base]

# A path's owner

A recorder has a `serial`, a number no other recorder in the process is ever given, and the paths it makes carry it in a public `maker` (`PHPPath`, `CPath`). The check is an `instanceof` and an integer compare, with no call and no look at the path's numbers. A matrix, a stroke style or a paint the recorder did not make is still taken. A kept path has its `maker`, so an outline handed to a reader and a clip a group gives are taken back by the same recorder.

`Path` in `Surface\NutsAndBolts` is no `PathBuilder` and no `Outline`: its segments are PHP arrays, so it has no memory to give, and no recorder takes it. Its methods are as they were, the kept bit and `refuseChange()` among them, which no class in topside uses.

# A path's memory

`Outline::memory()` gives a `PathMemory` (`Surface\NutsAndBolts`): the address and count of the kinds, the address and count of the numbers, and an `owner`. The kinds are one byte for each segment, the letter `ops()` gives it (`M` 77, `L` 76, `Q` 81, `C` 67, `Z` 90); the numbers are the segments' numbers in the same order, 64-bit floats in the machine's byte order. Addresses are plain integers, 0 for a path with no segment. The memory does not change or move while `owner` is held; a path still being built answers for what it has until a segment is added. `ops()` stays.[^memory]

Both drivers answer. `CPath::memory()` is the store's two blocks (`kindsAddress()`, `kindCount()`, `numbersAddress()`, `numberCount()`) with the path as owner; a recorded copy, which `recorded()` names, makes its `PathMemory` once. `PathMemoryTest.php` runs for both with the same expected counts and segments, apart from its full-block case, which is the `php` driver's; it reads no memory. The bytes at the two addresses are checked where native code reads them, in an engine's tests with the engine's library.

# A kept path

A path a recorder keeps, in a recorded call or as a group's clip, is what a reader and `Group::clip()` are handed. The `c` driver refuses `moveTo()`, `lineTo()`, `quadTo()`, `cubicTo()` and `close()` on it with a `GraphicsException`, "A recorded path does not change."; the `php` driver trusts its caller not to add to it. The author's own path goes on, and nothing recorded follows it. A kept path given back to its recorder is kept as the same object.

In the `php` driver, `PHPPath::kept()` is a clone over the same range of memory with its end set and no copy of the memory, and a kept path makes its `PathMemory` once. In the `c` driver the store's copy refuses by calling its `refuseChange()`, which `CPath` overrides; no segment call goes through PHP.

# What a driver supplies

```php
abstract protected function painter(): Painter;                     // the painter the author draws with
abstract protected function seal(Painter $painter): Picture; // the picture made of what it was given
abstract protected function made(Node $node): bool;                   // whether this recorder made $node
abstract protected function parent(Node $node): ?Group;              // the group holding $node, or null

public function group(): Group;
public function path(): PathBuilder;                                 // and the same from its painter
public function list(Group $root): DrawList;
```

A driver gives each path it makes its `serial`, and its painter and groups refuse any other outline with `GraphicsException::foreignOutline()`. Its groups call `checkOpacity()`, `checkTransform()` and `checkAdd()` on their recorder, and raise `revision()` through the parent chain when they change: a setter given what the group already has (an opacity by value, a transform by its components, a clip by its segments, none for none) changes nothing.

Every recorder gives the same program for the same author calls: `SameProgramTest` records one list of calls with the driver under test, reads it with a logging reader that writes down only what each operand answers, and compares it with a log written by hand.

# The php driver

* A recorded call is a list: its kind and its operands. A path is the recorder's own `PHPPath`, kept. A matrix, stroke style or paint of the driver's own (`Affine`, `Stroke`, `Color`, a `Gradient`) is kept as it is. Nothing is flattened, transformed or drawn. `replay()` calls the reader in recorded order with those objects.[^painter]
* Any other matrix, stroke style or paint is asked each question of its contract once, when the call is recorded or the group is set, and the answers are kept in the driver's own class: `Affine`, `Stroke`, `Color` or a gradient. A stroke's reach is not asked: `Stroke` works it out from the other answers by the rule the contract states. A value class refuses an answer it cannot hold with `InvalidArgumentException`; a paint that is neither solid nor a gradient, or a gradient of another kind than `linear` and `radial`, is a `GraphicsException`. A group asks a `Matrix` once: `checkTransform()` gives back the components it checked, and the driver keeps those.
* A recorder owns blocks of memory (`PHPBlocks`, one `FFI` instance; `PHPBlock`, an array of kinds and an array of numbers). The constructor's `$blockSize`, 4,096 by default, is how many kinds a block takes and how many numbers; room is asked of the numbers alone, since a path never has more kinds than numbers. A `PHPPath` is a range of one block, and writes each segment into it as the call is made; memory already written is never written again.
* A block has one **writer** at most, the path whose range ends where the block's written memory ends. The writer keeps no end of its own: a segment moves the block's end alone. A path added to when it is not the writer, or when the block is full, takes the end of a block with room, moving what it has there with one `FFI::memcpy` for the kinds and one for the numbers; the writer it takes the end from is given its end then, once. A path longer than a block gets a block with twice the room it needs.
* The state of a path is one number with a bit each for a closed subpath, a kept path and no segment yet. A segment call makes one test of it, and a segment after a close then starts at the closed subpath's start; nothing else is checked. A path with no segment takes the current block's end without asking `PHPBlocks` for room when that block has it.
* A `PHPPath` cannot be cloned, as the store's path cannot: a copy made from outside would not know where a writer ends.
* A path, and a `PathMemory` through `PHPBlockOwner`, hold their block; a picture holds its paths. A block that is left behind has no writer, so it and its paths do not keep each other alive, and it is freed when nothing holds it. The current block, its writer and `PHPBlocks` do refer to each other: after a recorder is gone, PHP's cycle collector frees that one block.
* `ops()` and `bounds()` are worked out from the memory each time they are asked for, and are for debugging and tests; nothing in the driver asks `ops()`. `rect()` is read from the memory too, at most six kinds and ten numbers whatever the path's length; a `CPath` answers it from the store's `rect()`. A picture works out its box once, with `bounds()` of its paths. `setClip()` compares a clip with the one held by identity, then by one `FFI::memcmp` of the kinds and one of the numbers: the same bytes keep the held path and change nothing, so `-0.0` for `0.0` is a change, as it is in the store. `changed()` keys each clip by that held path.
* `path()` is a new `PHPPath` with the current block and the recorder's number.
* `Group::setClip()` keeps the kept path.
* `revision()` of a group starts at 1 and rises by one for each change of it or anything under it (`add()`, `remove()`, and `setTransform()`, `setClip()` or `setOpacity()` with a new value), through the parent chain. A picture's is 1 for good. A node holds its parent weakly, so a group and its children do not keep each other alive.
* `Picture::bounds()` is `[x, y, width, height]` in the picture's own space: each outline's box through the transforms recorded before it (`save()` and `restore()` kept), a stroke's box grown by its `reach()` (`width / 2 × max(1, the miter limit when the join is MITER, √2 when the cap is SQUARE)`), clips ignored; null when nothing is drawn.
* `PHPFrameManifest` holds the root and, for `changed()`, each picture in paint order as it was last seen, with the effective transform (the root's own included), opacity and clips above it and its box in the root's space. `changed()` returns the old and new box of every picture whose entry differs, that was added or removed, or that left its place in the paint order (a picture outside a longest run that kept its order); everything on the first call; `[]` when nothing differs.[^php]

# The c driver

The store keeps paths, paints, stroke styles, matrices, pictures, the tree and what a comparison last saw. A program holds nothing of PHP's but the store's own objects.[^c]

* `CPath`, `CMatrix`, `CSolidPaint`, `CStrokeStyle` and `CGradientPaint` extend the store's classes and name the contracts; the store makes, keeps and hands to a reader these very objects. They have no method, except where a contract's signature cannot be the store's: `CStrokeStyle::cap()` and `join()` and `CGradientPaint::spread()` answer topside's enums from the store's constants.
* `path()` is a `CPath` with the recorder's number, which the store's copy of it has too: each segment is written into the store as it is called. It follows `Path`'s rules and refuses in `Path`'s words (the store's refusal is an `InvalidArgumentException`). A recorded call keeps the store's copy of the path as it was then, which does not change.
* `CGroup`, `CPicture` and `CPainter` are topside classes that hold the store's object and call it: one PHP call for the author's. A group also holds its nodes in paint order beside the store's, so a walk hands a reader the nodes the author holds. A node holds its parent weakly.
* A replay is the store's: it calls the reader with the operands it keeps, with nothing between. It records a fill rule as its own constant; `CPicture::replay()` gives it `FillRule::NON_ZERO` and `FillRule::EVEN_ODD` to hand on, once for a picture.
* A matrix, a stroke style or a paint the recorder did not make is converted in one native call. `COperands` makes one operand for each `Color`, gradient, `Stroke` or `Affine` and remembers it in a `WeakMap` for as long as the value lives, so one value is one operand in every call. Any other paint, stroke style or matrix is asked its questions each time it is recorded, through the same conversion the `php` driver uses.
* `CFrameManifest` holds the root `CGroup` and a comparison of the store's, one for each draw list.
* The store's refusals of a transform product, from `bounds()` and `changed()`, are `GraphicsException` in the `php` driver's words.

The shared tests in `tests/Unit/Graphics/` run for both drivers; `recorder()` skips the `c` runs where the extension is not loaded. To run them against a scratch build: `php -d extension=<scratch>/modules/drawlist.so vendor/bin/pest tests/Unit/Graphics`.

# The native store

Nothing in `src/` outside `src/Surface/Graphics` names the store, its classes or its constants; `tests/Unit/Graphics/NativeNamesTest.php` fails when something does.

# Config

`graphics.recorder`: see [Config](/api/config.md).

# Measured

PHP 8.4.27 ZTS, opcache off, macOS arm64, both drivers in one process, a new four-segment path for each fill, replay to a reader that counts, best of seven runs. The time to record includes building the paths. Memory is `memory_get_usage()`, which counts the extension's allocations; a replay adds none.

Paths from the recorder's `path()`:

| Calls | Driver | Record | First replay | Later replay | Kept per call |
|---|---|---|---|---|---|
| 500 | `php` | 0.671 ms | 0.066 ms | 0.064 ms | 1,449 B |
| 500 | `c` | 0.280 ms | 0.026 ms | 0.026 ms | 257 B |
| 10,000 | `php` | 13.66 ms | 1.49 ms | 1.32 ms | 1,450 B |
| 10,000 | `c` | 5.66 ms | 0.52 ms | 0.51 ms | 256 B |

Paths from the painter's `path()` measure about the same. With the kept test added beside the `php` path's number check, which was a method call for every segment, recording was 5.5% to 7% slower than at stage 3; with both in one `if` it is about 11% faster than stage 3 (13.42 ms against 15.17 for 10,000 calls, each in its own process in turn).

## The php driver on blocks (stage 5)

PHP 8.4.27 ZTS, opcache off, pcov off, macOS arm64, a new four-segment path from `path()` for each fill, best of seven, the driver of the commit before stage 5 and the driver on blocks with no checks in its calls, each in its own process, one run, blocks of 4,096.

| Calls | Driver | Record | First replay | Later replay | Replay reading `ops()` | Kept per call |
|---|---|---|---|---|---|---|
| 500 | before | 0.583 ms | 0.056 ms | 0.053 ms | 0.071 ms | 1,449 B |
| 500 | blocks | 0.688 ms | 0.056 ms | 0.054 ms | 0.395 ms | 433 B |
| 10,000 | before | 11.71 ms | 1.31 ms | 1.15 ms | 1.47 ms | 1,450 B |
| 10,000 | blocks | 14.04 ms | 1.13 ms | 1.08 ms | 8.07 ms | 487 B |

**Building and recording is still slower than before stage 5** (20% at 10,000 calls); with the checks in the calls it was 17.47 ms. Plain replay is not slower. A reader that asks for `ops()` has the lists built from memory. The default block size, 4,096, was chosen with the first build: it and 65,536 recorded and replayed alike, and a path that is held keeps its whole block, 36 KB against 576 KB.

## About the timings above stage 5

The ZTS binary loads pcov, which takes `src/` of the folder PHP runs in as the folder to cover. Every timing above was run from topside's folder with pcov on, so topside's `src/` was slower than a copy of it elsewhere. Where code in `src/` was compared with a copy of older code (stage 3, and the copies with a part removed), the newer side carried that cost: a slowdown read that way is overstated, a speed-up understated, and the causes drawn from those copies are not established by them. Tables that compare both drivers in one process had it on both. Memory figures are not affected. Time with `-d pcov.enabled=0`.

[^operands]: Surface\Contracts\NutsAndBolts
[^list]: DrawList
[^manager]: RecorderManager
[^base]: DrawListRecorder
[^painter]: PHPPainter and PHPOperands
[^memory]: PHPPath, PHPBlocks, PHPBlock and PHPBlockOwner
[^php]: PHPDrawListRecorder
[^c]: CDrawListRecorder
