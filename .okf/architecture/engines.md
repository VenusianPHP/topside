---
type: Module
title: Engines
description: What exists of the Engines component - the contracts, the request and the response, the drawing kernel and its pipelines, the rules a pipeline enforces, what a driver extends, the offscreen surface, and the config.
resource: src/Surface/Engines/
tags: [topside, rendering, engines]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-04T19:53:53Z }
sources:
  - id: design
    resource: .okf/design/engines.md
    title: Engines design, revision 2 (the drawing kernel)
  - id: contracts
    resource: src/Surface/Contracts/Engines/
    title: Engine, Frame, DrawingSurface, DrawingMiddleware, MiddlewareStage, FrameOutcome, FrameHolds, Capability, EngineException and the mail
  - id: kernel
    resource: src/Surface/Engines/DrawingKernel.php
    title: DrawingKernel
  - id: pipeline
    resource: src/Surface/Engines/FramePipeline.php
    title: FramePipeline
  - id: adapter
    resource: src/Surface/Engines/RenderingEngineAdapter.php
    title: RenderingEngineAdapter
  - id: tests
    resource: tests/Unit/Engines/
    title: The kernel's suite, with the fakes in tests/Fakes/Engines
---

# The pieces

Stage 1 of [revision 2 of the design](/design/engines.md#revision-2-the-drawing-kernel), topside's part: the contracts, the kernel and its pipelines. Topside registers no driver and no middleware.

| Piece | Where | What it is |
|---|---|---|
| Contracts | `Surface\Contracts\Engines` | `Engine`, `Frame`, `DrawingSurface`, `DrawingMiddleware`; the enums `MiddlewareStage`, `FrameOutcome`, `FrameHolds` (`NOTHING`, `BACKDROP`, `LAST_DRAW`), `Capability` (eight cases, `GRADIENT_UNLIMITED_STOPS` the latest) and `GlyphCapability` (`RUNS`, `MASKS`), both implementing the interface `EngineCapability`, which extends `BackedEnum`; `GlyphEngine`; `EngineException`. A format is a `FormatSpec` of [Pixel formats](/architecture/formats.md) |
| Mail | `Surface\Contracts\Engines\Mail` | `CapabilityMissing`, `engine.capability.missing.{engine}`, carrying an `EngineCapability`; `DrawingMiddlewareFailed`, `engine.middleware.failed.{middleware}` |
| Request and response | `Surface\Engines\FrameRequest`, `FrameResponse` | readonly; see [A frame](#a-frame) |
| Manager | `Surface\Engines\EngineManager` | registered as `engines`; `getDefaultDriver()` reads `engines.default` and with none refuses, listing the registered drivers |
| Kernel | `Surface\Engines\DrawingKernel` | registered as `engines.kernel`; `alias()`, `push()`, `pipeline()`; keeps each frame's mark, weakly, for every pipeline, and which engines have had mail for a run left out |
| Pipeline | `Surface\Engines\FramePipeline` | one place frames go: `draw()`, `add()`, `remove()` |
| Driver base | `Surface\Engines\RenderingEngineAdapter` | abstract; what a package's driver extends |
| Surface | `Surface\Engines\OffscreenSurface` | a width, a height, a scale and the formats a frame of the engine's own is wanted in (empty by default); lends nothing |
| Form | `Surface\Engines\PixelMemory` | pixels in memory: address, width, height, stride, `FormatSpec` format, owner |
| Facade | `Surface\Engines\Gfx` | `engine(?string $name)`, `pipeline(?string $engine, array $middleware)` |

`DrawingEnginesServiceProvider` registers the manager and the kernel and builds nothing.

# The contracts

`Engine`: `supports(Capability)`, `gives()` (the forms its frames are given in), `takes()` (the forms of a place it draws onto), `draws()` (the formats of lent pixel memory it draws into), `makes()` (the formats a frame of its own comes in), `frame(DrawingSurface)`, `execute(FrameRequest): FrameResponse`.

`Frame`: `size()`, `scale()`, `gives()`, `give($form)`, which refuses a form it lacks with `EngineException`, and `release()`. A frame draws nothing.

`DrawingSurface`: `size()`, `scale()`, `lends()`, `lend($form)`, `formats()` (the formats a frame of the engine's own is wanted in, most wanted first, empty when any will do; read when the engine takes none of the forms the surface lends). Whoever owns a place implements it; `OffscreenSurface` is topside's one, and its `lend()` refuses every form.

`GlyphEngine`: `supportsGlyphs(GlyphCapability)`, what an engine that draws glyph runs implements beside `Engine`. It answers yes to `RUNS`; `MASKS` says whether it draws a run from its mask. An engine that is not one is never asked about a glyph.

`DrawingMiddleware`: `stage()`, `takes()`, `gives()`, `writes()` (whether it writes into a frame it is handed), `keeps()` (whether it answers with a frame of its own that it keeps from one draw to the next and brings up to date), `handle(FrameRequest, Closure $next): FrameResponse`.

# A frame

`FrameRequest`: `frame`, `lists` (a `list<DrawList>`, the first under the rest), `accepts` (forms, empty when any will do), `formats` (the `FormatSpec`s pixel memory is wanted in, empty when any will do), `holds` (a `FrameHolds`, `NOTHING` by default: what the frame holds when the lists are drawn into it). The constructor refuses `formats` when `accepts` holds no `PixelMemory`, with an `EngineException`. `withListUnder()`, `withListOver()`, `withNothing()` and `withBackdrop()` give copies that keep every field but the one they change; none sets `LAST_DRAW`.

`FrameResponse`: `frame`, `outcome` (`DRAWN` or `DROPPED`), `changed` (`x, y, width, height` rects), `missed` (a list of `EngineCapability`). `withFrame()` gives a copy with another frame; `withChanged()` a copy with more rects.

A pipeline hands the request to its middleware outermost first, then to the driver's `execute()`, and the response back innermost first, on the framework's `Voyager\Pipeline\Pipeline`. With no middleware that is one call of `execute()`.

# Order

Outermost first by stage: `CONVERSION`, `EFFECT`, `OVERLAY`, `BACKGROUND`. Inside one stage: what was `push()`ed, in push order; then `config('engines.middleware')`; then the list given to `pipeline()`; then what was `add()`ed, in call order. The pipeline is made with the first three; no priority numbers.

A middleware's `stage()`, `takes()`, `gives()`, `writes()` and `keeps()` are read once, when it joins the pipeline, and kept with it; the order is worked out when the pipeline's middleware changes. A throw from any of the five reaches the author as it was thrown, and `add()` leaves the pipeline as it was. While a frame is drawn, nothing of a middleware is called but `handle()`.

# Names

`push()`, `add()`, `remove()` and `pipeline()`'s list take an alias or a class name. A middleware is made through the container when it joins a pipeline. `alias()` refuses a class that does not implement `DrawingMiddleware`; a name that is neither a known alias nor such a class is refused everywhere with an `EngineException`. `remove()` takes out every middleware whose class is exactly the one the name stands for, whatever name it was added under; a subclass stays. A removal that would leave a middleware unable to work that could work before is refused with the same `EngineException` as an addition, and the pipeline stays as it was.

# The rules a pipeline enforces

| Rule | Where |
|---|---|
| Only a `DrawingMiddleware` runs | `alias()`, `push()`, `pipeline()`, `add()`, `remove()` |
| A middleware that can never work is refused | the forms are followed from the driver's `gives()` outward, the forms that reach a middleware being those that reached the one inside and that one's `gives()`. A pipeline is made whole or refused. `add()` and `remove()` are judged by what they change, one walk before and one after, compared by the middleware: refused when one that could work before could not after, the one added included, naming it with its forms and those that reach it. One already unable to work, as a switch-off can leave one, blocks nothing. A refused `add()` or `remove()` leaves the pipeline as it was, order included |
| The lists are drawn once | the `$next` a middleware is handed throws on a second call, inside that middleware |
| A request and a response do not change under their holder | both readonly |
| A replaced frame is wholly changed | after each middleware and the driver: a frame other than the one sent in comes back with `changed` set to the whole of it. A middleware that keeps is judged by [its record](#the-record-of-a-middleware-that-keeps) instead |
| A failing middleware or driver crashes nothing and shows nothing false | see below |
| The frame handed back was asked for | the request is answered in the first form of `accepts` the frame gives; with `accepts` not empty and the frame's `gives()` in none of it, the outcome is `DROPPED` and the report names both lists; with `accepts` empty the frame is asked nothing |
| A driver is told a frame holds its last draw only when the kernel can vouch for it | see [The mark](#the-mark) |
| Pixel memory handed back is in a format that was asked for | only when the form answered in is `PixelMemory` and `formats` is not empty, the frame is asked for its memory; an answer that is not a `PixelMemory` is a throw in the kernel's own check, named by its class; memory in none of those formats, compared with `equals()`, makes the outcome `DROPPED`, and the report names the format it has and those asked for, each with `describe()`. A form listed before `PixelMemory` is taken whatever the memory's format |

**A throw.** Nothing leaves `draw()` but a `FrameResponse`. A throw is recorded where it happened and goes on outward, so the work after the drawing of the middleware outside it does not run. A response's frame is asked its `size()` inside the boundary that answered it, so a frame that throws there is that middleware's or the driver's throw. Once a throw is recorded, `draw()` answers `DROPPED` with the request's frame, nothing changed and nothing missed, whatever a middleware outside answered.

* Only the first throw of a frame counts. Another that crosses a boundary further out, a wrapper of the first included, switches nothing off, sends no mail and is not reported.
* A middleware that threw first is switched off in that pipeline alone, its exception goes to the exception handler, and then one `DrawingMiddlewareFailed` goes out, carrying the name it was added under, as given. A listener that throws is reported on its own and goes no further.
* A driver that threw is reported and not switched off.
* A throw outside every boundary, as from the frame's `gives()` in the check of what was accepted, is recorded and reported as the kernel's own, and the frame is dropped the same way.

**A run left out.** After the driver's `execute()` answers, when the engine is not a `GlyphEngine` and a list of the request it was handed holds a run (`DrawList::runs()`), `GlyphCapability::RUNS` is added after what the driver missed, unless it is there already. A list a middleware added counts. The first time for an engine's name, one `CapabilityMissing` goes out with `RUNS`; the kernel keeps which, so two pipelines to one engine send it once. A listener that throws is reported and the frame goes on. Such an engine's reader is never handed the run: see [Graphics](/architecture/graphics.md#faces). A `GlyphEngine` is asked nothing here.

**A frame not asked for.** Nothing failed: the response keeps the frame that came back, its `changed` and `missed`, and only the outcome is `DROPPED`. The same for pixel memory in a format not asked for. A frame that throws as its forms or its memory are asked there is a throw outside every boundary: the kernel's own.

# The mark

The kernel keeps one mark for a frame, "holds its last draw", with a stamp naming the draw that touched it last, in a `WeakMap` shared by every pipeline. A draw is judged on the middleware switched on as it began; a writer is one whose `writes()` said true.

* The frames a draw touches: the frame asked for, the frame the driver is handed and, in a draw with a writer, each frame passed to a middleware's `$next` and each handed back. Touching one takes its mark off and stamps it with this draw.
* The driver is told `LAST_DRAW` only when the asker said it and the request reaching the driver still says it, the driver is handed the frame asked for, that frame had the mark as the draw began and still carries this draw's stamp, checked before the handover touches it, and the draw has no writer. Otherwise `LAST_DRAW` reaches the driver as `NOTHING`. Only the driver's copy changes: the middleware see the asker's word.
* When a draw ends, every frame it touched is left without the mark, but for a frame that still carries this draw's stamp and either takes the mark (the driver was handed the frame asked for, as `NOTHING` or `LAST_DRAW`, the answer is `DRAWN`, and the draw had no writer) or has it put back (it had the mark, no driver was reached, the draw had no writer and nothing threw). A frame another draw touched since, a draw nested in a listener included, is left without the mark.

# The record of a middleware that keeps

For each pipeline, each middleware whose `keeps()` said true and each request frame, weakly, the pipeline keeps a record: the stamp of the last draw that middleware ran in, and the frame it answered with, weakly, or none when it answered with the frame it was handed. It is written on every draw the middleware runs in. It holds for a draw only when its stamp is the stamp the request frame carried as that draw began, read where the mark is read, before the draw's own touch.

* Before the middleware's work, the response its `$next` hands back carries `changed` as the whole frame, unless the driver was told `LAST_DRAW` in this draw and the record holds.
* After it answers with a frame other than the one it was handed, its `changed` stands only when that held and the frame it answered with is the frame in the record. Otherwise the whole frame. An answer with the frame it was handed keeps its `changed`, as any middleware's does, and its record is written with no frame.
* What the kernel asks of a frame to make `changed` the whole frame under these two rows is the kernel's own call. A frame that throws there is dropped and reported as the kernel's, and no middleware is switched off for it.
* Another pipeline drawing the same frame, a draw made while the middleware was out of the pipeline, and a draw it did not run in each leave the frame with another stamp, so the record does not hold.
* A middleware that does not keep, and the driver, are judged by the rule of a replaced frame.

Reports go to the bound `ExceptionHandler` as an `EngineException` holding the throw, else to `error_log()`.

# What a driver supplies

```php
abstract public function name(): string;                  // the name it is registered under
abstract protected function validateInstallation(): void; // throws when what it needs is missing; called from its own constructor
protected function missed(EngineCapability $capability): void;  // given: one CapabilityMissing for each capability, named with name()
protected function report(string $message, ?Throwable $failure = null): void; // given: to the exception handler, through app()
```

and the `Engine` methods: `supports()`, `gives()`, `takes()`, `draws()`, `makes()`, `frame()`, `execute()`; it gives no default for `draws()` or `makes()`. A `CapabilityMissing` listener that throws is reported, and `execute()` goes on.

# Config

`config/engines.php`: `default` (`ENGINE_DRIVER`, none by default) and `middleware`, the application's list for every pipeline, empty.

# Tests

`tests/Unit/Engines` with a driver, frame and middleware from `tests/Fakes/Engines` that draw nothing: a test for each rule above, the mark's in `FrameHoldsMarkTest.php` with the shared helpers in `Support/engines.php`, both throws and what follows them, stage order in and out, order by source, the frame not asked for, the copies, the surface and the driver base.
