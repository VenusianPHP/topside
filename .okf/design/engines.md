---
type: Design
title: Engines
description: The design for the first engines, approved, with revision 2, approved (a frame is drawn as a request through middleware to a driver, by a drawing kernel; Blend2D, PlutoVG and ThorVG as drivers; Vulkan and Mindbrix deferred) - what an engine and its frame are, how an engine says what it cannot draw, the pixel memory form, the shader debt, and the build stages.
tags: [topside, rendering, engines, design]
status: approved
generated: { by: claude-fable/5.2, at: 2026-12-01T20:10:00Z }
sources:
  - id: graphics
    resource: /design/graphics.md
    title: Graphics design, revision 2 (the program an engine reads)
  - id: readers
    resource: src/Surface/Contracts/Graphics/PictureReader.php
    title: PictureReader, SceneReader, DrawList
  - id: survey
    resource: survey of the engine libraries' bound calls, 2026-11-29
    title: What each library's binding has for paths, paints, strokes, clips, groups and frames
  - id: places
    resource: /design/places.md
    title: Places design, the pixel muxing section (FormatSpec, the muxer, the regions a keeping middleware passes on)
  - id: study
    resource: ../../rendering-study/
    title: Rendering pipeline study (how mature systems layer engines, forms and capabilities)
---

# Status: approved

Angel approved this document on 2026-11-29. He approved [revision 2](#revision-2-the-drawing-kernel) on 2026-11-30; it replaces parts of what is below. After the phase closed he approved two more amendments the same day, with the pixel muxing section of the [places design](/design/places.md): [the format of pixel memory](#the-format-of-pixel-memory) and [the regions of a frame a middleware keeps](#the-regions-of-a-frame-a-middleware-keeps). Neither is built yet.

**How it is used once approved**

* The stages below are built in their order, as written.
* The document does not change during the build. If the build shows that something here is wrong, missing or cannot be done, the work stops and the question goes to Angel.
* The contracts under [What an engine is](#what-an-engine-is) are a draft the build tests. Stage 3 ends by removing from topside whatever fewer than two engines used, and by reporting every change the engines forced.
* Approving this document approves stages 1 to 3.

**How to read it**

* **Agreed:** decided in conversation on 2026-11-29, with what Angel said.
* **Proposed:** a detail the conversation did not settle, with its reason. Each is listed again in [Proposals to approve](#proposals-to-approve).

# Revision 2: the drawing kernel

**Status: approved.** Angel, 2026-11-30, after the design was worked out with him in conversation and shown as a page of the rendering study: "Hand this off to Friday and lets see this team go". The rules of [How it is used once approved](#status-approved) hold for it, and the approval covers its stages 1 to 3 and its proposals. Corrected the same day, before any build: ext-plutovg already has a surface over memory at an address. Revision 1 below was approved on 2026-11-29 and stage 1 was started from it. This revision replaces the parts of it listed under [What this replaces below](#what-this-replaces-below); the rest of revision 1 stands.

**How to read it:** as revision 1. **Agreed** is what Angel decided in conversation on 2026-11-30, with his words. **Proposed** is a detail that conversation did not settle; each is listed again in [Proposals to approve, revision 2](#proposals-to-approve-revision-2). Every class name here is a working name and his to change.

## What went wrong

**Agreed.** Angel: "The point with this was that to make sure that Surface\Engines stays generic, that there was a list of dissimilar graphics engines that would be integrated in parallel, whether that was a sound idea is up for debate but wasn't working the way we planned it."

* The five of revision 1 were not one kind of thing. Blend2D, ThorVG and Mindbrix are libraries that draw: an engine for one maps a draw list onto its calls. Vulkan is the language a program speaks to a graphics card, and it draws nothing: triangles, shaders someone writes, images and buffers. An engine "for Vulkan" is a whole 2D renderer written in shaders. One job was a mapping and the other a renderer, so they could not be built in parallel.
* Shaders are drawing logic, as a library's rasterizer is. Angel: "all those vulkan shaders inside that jovian is opinionated hot garbage, and doesn't go there. If topside is going to have shader opionions it will be in Velvet."
* Engines were built with nothing to take a frame, so tests were the only user. The Blend2D package has 31 tests, 24 of them run once for each recorder. Angel: "that many for the integration does next to nothing seems wrong, and doubly wrong because FFI is forbidden (except via the PHPRecorder in Surface\Graphics, which is meant for dev only and discouraged for any further usage)".
* `Frame::draw(DrawList)` put the draw list in the contract's signature and gave no place for work around the drawing.

## What this phase is now

**Agreed.** Angel: "So that means Vulkan is deferred."

| Drawing driver | How it works | Where its picture is |
|---|---|---|
| Blend2D | draws each instruction as it reads it | pixel memory |
| PlutoVG | draws each instruction as it reads it; has the clip and the dashes Blend2D lacks | pixel memory |
| ThorVG | keeps a scene of its own and updates what changed | pixel memory |

* Mindbrix is deferred from this phase. Angel, 2026-11-30: "I want the TKCanvas, STagedWindows and EmbeddedICPanel to get designed at the same time, or else there might be integrartion issues, so I would defer Mindbrik's Rasterizer from this slice". It draws only into a view it is lent, so it returns when a place that lends a view is built. Nothing in the contracts below is written for memory alone: a form is a class name, and the places frames go prove the forms that are not memory.
* Vulkan is not a drawing driver, on a graphics card or on the software device. It returns as a backend of the GPU hardware layer, which has its own design; the software device is a device that backend can pick. The names `vulkan` and `vulkan-cpu` are not registered in this phase.
* Pixman is not a drawing driver: its extension binds no path, curve or stroke. It converts a finished frame's pixel layout and composites one image over another, so it is [drawing middleware](#drawing-middleware).
* No shader is written in this phase. The shader debt of revision 1 stands as written and is owed to the design of the GPU hardware layer and of the engine that draws through it.
* 3D is not in this phase and is not locked out. Angel: "I don't want 3D to be left behind". No call in the contracts below has a draw list in its signature: a driver is handed a request, and a description of another kind is one more thing a request can carry.

## The drawing kernel

**Agreed.** Angel, of the comparison with an HTTP request: "So that's how Surface\Engines needs to be designed". And: "Surface\Engine's drawing contract must be empty of work by default and the jovians of libraries must hydrate it with work."

| An HTTP request | A frame |
|---|---|
| the request | `FrameRequest`: the draw lists and the frame to draw into |
| middleware | `DrawingMiddleware` |
| the controller's action | the drawing driver's `execute()` |
| the response | `FrameResponse`: the frame, what changed in it, what was left out |
| the kernel and the router | the drawing kernel, and one pipeline for each place frames go |
| a manager's driver | `EngineManager`, `Gfx::engine()` |

One frame:

1. Whoever wants a frame makes a `FrameRequest` and hands it to a pipeline.
2. The request passes through the middleware, outermost first.
3. The drawing driver executes the draw lists with its library and answers with a `FrameResponse`.
4. The response passes back through the same middleware, innermost first.
5. The kernel checks the response and hands it back.

With no middleware a pipeline is one call of `execute()`. The pipeline is the framework's own `Voyager\Pipeline\Pipeline`. Measured under PHP 8.4.27 ZTS with pcov off, 100,000 requests through middleware that only pass on: 0.63 µs with none, 1.94 µs with three, 5.83 µs with twelve.

Topside holds the rules of the pipeline and no drawing work. A package or an application offers a driver or a middleware; code or config says which run.

## The contracts

**Proposed.** Interfaces, enums and exceptions in `Surface\Contracts\Engines`; classes in `Surface\Engines`.

```php
namespace Surface\Contracts\Engines;

interface Engine
{
    public function supports(Capability $capability): bool;

    /** @return list<class-string> The forms a frame of this engine can be given in, most wanted first. */
    public function gives(): array;

    /** @return list<class-string> The forms of a place this engine can draw onto; empty when it draws only into its own. */
    public function takes(): array;

    /**
     * A frame on $surface. The engine draws straight into the first thing the surface lends that it takes; on a
     * surface that lends nothing, into a place of its own at the surface's size. The engine keeps the frame.
     *
     * @throws EngineException When the surface lends something and none of it is in a form this engine takes.
     */
    public function frame(DrawingSurface $surface): Frame;

    /** Draws the request's lists into its frame, in their order. */
    public function execute(FrameRequest $request): FrameResponse;
}

/** What is drawn on: a case that holds the place, in each form its owner can hand over. */
interface DrawingSurface
{
    /** @return array{int, int} In pixels. */
    public function size(): array;

    /** How many pixels one drawing unit covers. */
    public function scale(): float;

    /** @return list<class-string> The forms the place is lent in, most wanted first; empty when the engine is to draw into a place of its own. */
    public function lends(): array;

    /** @throws EngineException When the place is not lent in that form. */
    public function lend(string $form): object;
}

/** One engine's hold on a surface: what it draws into. It draws nothing itself. */
interface Frame
{
    /** @return array{int, int} */
    public function size(): array;

    public function scale(): float;

    /** @return list<class-string> */
    public function gives(): array;

    /** @throws EngineException When the frame cannot be given in that form. */
    public function give(string $form): object;

    public function release(): void;
}
```

```php
namespace Surface\Engines;

readonly class FrameRequest
{
    /**
     * @param list<DrawList> $lists Drawn in order, the first under the rest.
     * @param list<class-string> $accepts The forms the frame is wanted in, most wanted first; empty when any will do.
     * @param bool $clear False when the frame already holds what the lists are drawn over.
     */
    public function __construct(
        public Frame $frame,
        public array $lists,
        public array $accepts = [],
        public bool $clear = true,
    ) {}
}

readonly class FrameResponse
{
    /**
     * @param list<array{int, int, int, int}> $changed x, y, width, height in pixels; the whole frame on a first draw.
     * @param list<Capability> $missed What the lists used and the driver lacks.
     */
    public function __construct(
        public Frame $frame,
        public FrameOutcome $outcome,
        public array $changed,
        public array $missed,
    ) {}
}
```

* Both are readonly. A middleware that changes one passes on a copy; each has `with…()` methods for that: a list under the rest, a list over the rest, no clear, another frame, more changed rects.
* `FrameOutcome` is `DRAWN` or `DROPPED`. A dropped frame is not shown: whoever asked keeps what it was showing.
* `Frame::draw()` of revision 1 is gone. `draw()`'s list of missed capabilities is `FrameResponse::$missed`.
* **Agreed**, 2026-11-30. Angel: "you shouldn't hand anyone PixelMemory, you need to hand everyone a wrapper where the PixelMemory or the TKCanvas can live as arguments so instead of passing memory, you're passing a case containing the thing you're drawing on". `DrawingSurface` is that case. No driver is handed memory, a view or any other bare thing: it is handed the surface and asks it. A surface can lend its place in more than one form, and the driver takes the first it can.
* `frame(DrawingSurface)` replaces revision 1's `frame($width, $height, $scale)` and is the half revision 1 left to the targets. All three libraries draw into memory they are lent, so all three test it.
* Whoever owns a place implements `DrawingSurface`: each of the places frames go, in their own design. Topside has one class of its own in this phase, a surface of a size and scale that lends nothing, for a frame that is drawn and read with no place to show it.

**Proposed.** `RenderingEngineAdapter`, the abstract class in `Surface\Engines` that Angel made, is what a package's driver extends. It holds what every driver would repeat: `validateInstallation()`, abstract, called when the driver is made; and sending `CapabilityMissing` once for each capability. A driver writes `execute()`, its frames and `supports()`. `Gfx`, the class Angel made, reaches the manager and the kernel: `Gfx::engine()` and `Gfx::pipeline()`.

## Drawing middleware

**Agreed.** Angel: "the middleware design can be how you/its needs to be, it doesn't have to be PLAIN middleware, if you can make enforceable rules that need to apply to everything, can you make it be so in your design?"

**Proposed:**

```php
namespace Surface\Contracts\Engines;

interface DrawingMiddleware
{
    public function stage(): MiddlewareStage;

    /** @return list<class-string> The forms of a frame it can work on. */
    public function takes(): array;

    /** @return list<class-string> The forms it may hand back; empty when it never replaces the frame. */
    public function gives(): array;

    /** @param Closure(FrameRequest): FrameResponse $next */
    public function handle(FrameRequest $request, Closure $next): FrameResponse;
}
```

What a middleware does before it calls `$next` happens before the drawing; what it does after happens after. There are two kinds:

| Kind | What it does | Who writes one |
|---|---|---|
| it adds to the description | passes on a request with one more draw list, under or over the rest; the driver draws it | anyone, in PHP |
| it works on the frame | asks the frame for a form it takes and has its own library change it, or answers with another frame | a package with an extension |

No pixel is a PHP value in either: a request and a response hold objects that carry an address or a handle.

### Order

**Proposed.** A middleware names its stage, and the stages nest in this order, outermost first:

| Stage | For | Its work after the drawing runs |
|---|---|---|
| `CONVERSION` | giving the frame in the form that was asked for | last |
| `EFFECT` | changing the whole frame | third |
| `OVERLAY` | what goes over the drawing | second |
| `BACKGROUND` | what goes under the drawing | first |

* Before the drawing the order is the reverse, as with any middleware: the outermost goes first.
* Inside one stage, outermost first: what packages added to every pipeline, in the order they were added; then `config('engines.middleware')`; then the list the pipeline was made with; then what was added while the application runs.
* No middleware takes a priority number.

### Where a middleware is registered

**Agreed.** Angel, of Pixman's: "that would be middleware that config in pixman's jovian can enable and read in the its service provider to register its middleware with the Engine component's drawing 'kernel'".

**Proposed.** The kernel is `Surface\Engines\DrawingKernel`, registered as `engines.kernel`.

```php
$kernel->alias('convert', LayoutConverter::class);   // a package: the name exists, nothing runs
$kernel->push('convert');                              // a package, when its own config says so: in every pipeline

$pipeline = Gfx::pipeline('blend2d', ['watermark']);   // one pipeline: the engine, and the middleware it adds
$response = $pipeline->draw($request);
$pipeline->add('grain');                               // while the application runs
$pipeline->remove('grain');
```

* `config('engines.middleware')` is the application's own list for every pipeline.
* A provider registers and builds nothing, as a toolkit's does. Installing a package changes no frame; its config does.
* Whoever holds a place frames go to holds its pipeline. Targets are not in this design; until one exists, the application holds the pipeline.

### The rules the kernel enforces

**Proposed.**

| Rule | How it is enforced |
|---|---|
| Only a `DrawingMiddleware` runs | `alias()`, `push()` and `add()` refuse any other class with an `EngineException` |
| A middleware that can never work is refused | when a pipeline is made, added to or removed from, the kernel follows the forms from the driver's `gives()` through each middleware's `gives()`; the forms that can reach a middleware are those that reached the one inside it and that one's `gives()` together; one that takes none of them is refused, naming both sides |
| The lists are drawn once | the `$next` a middleware is handed refuses a second call |
| A request and a response do not change under their holder | both are readonly |
| A frame that was replaced is wholly changed | the kernel compares the frame it sent in with the one that came back, and sets `$changed` itself |
| A failing middleware crashes nothing and shows nothing false | see below |
| The frame handed back is one that was asked for | with `$accepts` not empty and the frame in none of those forms, the outcome is `DROPPED` and the kernel reports what the frame gives and what was accepted |

**A middleware that throws.** The frame is dropped: it may be half changed, and a false picture is worse than an old one. That middleware is switched off in that pipeline, so the next frame is drawn without it. One `DrawingMiddlewareFailed` mail goes out, naming the middleware as it was added, and the exception goes to the exception handler. This is the ruling Angel gave for menus: what is good stays, and the application keeps running.

* The kernel records the throw where it happened. The work the middleware outside it would do after the drawing does not run.
* Once a throw is recorded for a frame, the outcome is `DROPPED` whatever a middleware outside answers.
* The response is the request's frame as it was handed in, with nothing changed and nothing missed.

**A driver that throws.** The frame is dropped the same way and the exception goes to the exception handler. The driver is not switched off: there is no other to draw with.

**A frame in a form that was not asked for.** Nothing failed, so nothing in the response is false: it keeps the frame that came back, what changed and what was missed, and only its outcome is `DROPPED`.

**A middleware that meets a frame it cannot work on.** No rule of the kernel's own is needed. A frame refuses to be given in a form it lacks, so the middleware cannot touch it. A middleware that asks without looking first, and does not handle the refusal, is a middleware that throws.

**Amended 2026-11-30, during stage 1.** The table had a rule that the kernel skips a middleware when the request's frame is in no form it takes. It is withdrawn: it looked at the frame before the drawing, so it would skip a middleware that works after it on a frame something inside had replaced, which the rule above it accepts. Angel left the answer to what the conversation had settled: every rule is enforced by code, and a failing part crashes nothing and shows nothing false. The frame's own refusal and the rule for a middleware that throws already do both. Added the same day, where the text was silent: how forms are followed, what follows a throw, and what a dropped frame carries in each case. Added at the review of stage 1's kernel: removing a middleware is held to the same rule as adding one, so a pipeline cannot be left holding a middleware that can never work; a removal that would leave one is refused and the pipeline stays as it was. Corrected the same day, before it was relied on: an addition or a removal is judged by what it changes. It is refused when the middleware being added could never work, or when a middleware that could work before the change could not after it. A middleware that a switch-off already left unable to work blocks no later change, so a pipeline can always be put right.

**What PHP cannot enforce.** A middleware whose library writes outside the rects it answers with. Those rects are the only part of its change that whoever shows the frame is told of.

## The layout of pixel memory

**Amended 2026-11-30, during stage 1. Approved by Angel on 2026-11-30: "yes approved, hand it to Friday".**

**Amended again the same day:** `PixelLayout` gives way to a `FormatSpec`, under [The format of pixel memory](#the-format-of-pixel-memory). What is below is the phase as built.

**What is missing.** Angel and the reviewer agreed on 2026-11-30 that what a place wants travels in the request, so a converter never knows which place it serves. The contracts above do not carry it: `$accepts` holds forms by class, and a layout is a pair of fields inside `PixelMemory`. Nothing can ask for another layout, so a converter has nothing to read, and stage 1's converter cannot be built. The fault is in the contract text, not in the stage.

**A layout is one word, owned by topside.**

```php
namespace Surface\Contracts\Engines;

/** How one pixel of memory is laid out: its bytes in the order they are in memory, and what its color holds of its alpha. */
enum PixelLayout: string
{
    case BGRA_PREMULTIPLIED = 'bgra-premultiplied';
    case RGBA_PREMULTIPLIED = 'rgba-premultiplied';
    case BGRA_STRAIGHT = 'bgra-straight';
    case RGBA_STRAIGHT = 'rgba-straight';
}
```

* The four cases are what `PixelMemory` can already state with `$order` and `$premultiplied`; no layout is added by this amendment. `PixelLayout` takes the place of both fields, and `ChannelOrder` is removed.
* One word, not two fields, because a layout is not always four bytes with an alpha: a 16-bit color or a 1-bit pixel has no "premultiplied" to answer. The mature libraries name a layout the same way, with one closed set of whole formats that the library owns.
* The set is closed and topside's, as `Capability` is. A case is added by the design that has something making or taking it. The layouts a panel takes are added by the design for the places a frame goes; they are not guessed here.

```php
readonly class PixelMemory
{
    public function __construct(
        public int $address,
        public int $width,
        public int $height,
        public int $stride,
        public PixelLayout $layout,
        public object $owner,
    ) {}
}

readonly class FrameRequest
{
    /**
     * @param list<PixelLayout> $layouts The layouts pixel memory is wanted in, most wanted first; empty when any will do.
     */
    public function __construct(
        public Frame $frame,
        public array $lists,
        public array $accepts = [],
        public array $layouts = [],
        public bool $clear = true,
    ) {}
}
```

* `$accepts` says which form; `$layouts` says how the memory is laid out when the form the request is answered in is `PixelMemory`.
* A request is answered in the first form of `$accepts` that the frame gives. `$layouts` is read only when that form is `PixelMemory`. A frame that gives a form listed before it is taken in that form, whatever its memory's layout.
* `$layouts` with no `PixelMemory` in `$accepts` asks for nothing that can be judged, so the constructor refuses it with an `EngineException`. With `$accepts` empty a frame is still asked nothing.
* `FrameRequest` gains no `with…()` method for it. What is wanted is said by whoever makes the request, and no middleware changes it.

**The kernel's rule, an eighth.**

| Rule | How it is enforced |
|---|---|
| Pixel memory handed back is laid out as it was asked for | with `$layouts` not empty and the request answered in `PixelMemory`, memory in none of those layouts makes the outcome `DROPPED`, and the kernel reports the layout the memory has and the layouts asked for |

* It is checked where the forms are checked, after the last middleware, and nowhere else. The kernel asks the frame for its memory only then and only for this, when the memory is what whoever asked is about to take; a frame answers with the same memory each time it is asked. The response keeps the frame, what changed and what was missed, as a frame in the wrong form does: nothing in it is false.
* A frame that throws when asked for its memory there is a frame that threw in the kernel's own check: dropped, reported as the kernel's, nothing switched off.
* The rule that follows forms through a pipeline does not change. A layout is not a form, and no pipeline is refused for one.

**A driver.** A driver states the layout of the memory it gives, and refuses lent memory in a layout its library cannot draw into, naming both. Blend2D and PlutoVG draw `BGRA_PREMULTIPLIED` and nothing else. A driver never reads `$layouts`: it draws as its library draws, and what is wanted is the converter's to answer.

**The converter, stage 1's first middleware.** `jovian/venusian-pixman` holds one `DrawingMiddleware`, stage `CONVERSION`, that takes `PixelMemory` and gives `PixelMemory`.

* On the way out it passes the response on untouched when `$layouts` is empty, when the request is answered in a form listed before `PixelMemory`, or when the frame's memory is already in a wanted layout.
* Otherwise it takes the first wanted layout Pixman has a format for, with a format for the memory's own layout too, and converts the whole frame in one Pixman call into an image Pixman allocates. It answers with a frame of its own that gives that memory.
* With no such pair it passes the response on untouched. The same when Pixman cannot read the memory as it is: a stride that is not a positive multiple of four is refused by Pixman, so the converter checks it first and passes on. It never throws for what it lacks; the kernel's rule answers for a frame nobody converted.
* It keeps one image for a source frame and a wanted layout, for as long as the source frame lives, and answers with the same frame of its own each time. The address a place was given does not move from one draw to the next, and nothing is allocated for a redraw.
* `release()` on the converter's frame frees the converter's image and nothing else. The source frame belongs to whoever made it; when it is gone, the converter's image for it is let go.
* Pixman's formats are premultiplied. It has both byte orders of that, and neither straight layout: the package says which, with the library's format names as evidence, and the two it lacks are what its tests pass on.
* Its provider registers the middleware under an alias. The package's config says whether it joins every pipeline, and the provider acts on that alone.
* A frame the converter answers with is another frame, so the kernel marks it wholly changed. The two drivers of this stage report the whole frame changed as well, so nothing finer is lost in this phase. Sending a place only what changed is settled in the design for the places, with the place that needs it.

**What it changes in what is built.** `PixelMemory` and `FrameRequest` in topside, the kernel's check and its tests; the one place each in `venusian-blend2d` and `venusian-pluto` where memory is made and where lent memory is judged. No signature of `Engine`, `Frame`, `DrawingSurface` or `DrawingMiddleware` changes. `jovian/venusian-vulkan` names `ChannelOrder` and is not touched: it was written for `Engine` and `Frame` as they were before this revision and does not load against them now, and it stays as it is until the GPU hardware layer's design says what each part becomes.

**Proposals to approve, this amendment**

1. `PixelLayout`, closed and topside's, with the four cases; `ChannelOrder` removed.
2. `PixelMemory::$layout` in place of `$order` and `$premultiplied`.
3. `FrameRequest::$layouts`, and the eighth rule.
4. The converter as written: passes on what it has nothing for, converts into memory Pixman allocates, never throws for a lack.

## What a frame holds when it is drawn

**Amended 2026-11-30, during stage 2. Approved by Angel on 2026-11-30, on the reviewer's recommendation to say yes: "sounds like you solved the problem for me".**

**What is missing.** A request says one thing about the frame it is drawn into: `$clear`, true or false. A driver that keeps a scene and draws only what changed needs a third thing said: that the frame still holds what was last drawn into it. Nothing can say it, so such a driver fills every pixel of every frame, and the only way left to it is to give `$clear` a second meaning, which stage 2's plan tried and which erases what the request did not draw. ThorVG is in this phase to find a gap of this kind.

**How the libraries do it.** Whoever owns the buffer tells the renderer what it holds, and the renderer answers with what it changed. Slint's software renderer is told for each frame that the buffer is new, the same one, or one of two swapped ones, and returns the region it painted. ThorVG has the two ways of drawing in itself, found in stage 2 by probe: a canvas made with no options draws every paint over what the memory holds and clears nothing; a canvas made with its default option draws only the regions that changed, clears them first, and reports them.

**One word in place of `$clear`.**

```php
namespace Surface\Contracts\Engines;

/** What a frame holds when a request is drawn into it. */
enum FrameHolds: string
{
    /** Nothing to keep. The frame is cleared and the lists are drawn. */
    case NOTHING = 'nothing';

    /** Something the lists are drawn over. Nothing is cleared, and every list is drawn. */
    case BACKDROP = 'backdrop';

    /** What the last request drawn into this frame drew, and nothing else since. */
    case LAST_DRAW = 'last-draw';
}
```

```php
readonly class FrameRequest
{
    public function __construct(
        public Frame $frame,
        public array $lists,
        public array $accepts = [],
        public array $layouts = [],
        public FrameHolds $holds = FrameHolds::NOTHING,
    ) {}
}
```

* `NOTHING` is `$clear` true, and `BACKDROP` is `$clear` false, each with the meaning it has today. `withoutClear()` becomes `withBackdrop()`.
* `LAST_DRAW` is a statement by whoever asks for the frame, who alone knows that nothing else wrote into it. It asks for the same picture `NOTHING` would give for these lists. It does not ask for less: the lists may differ from the last request's in any way.
* **"The same picture", ruled 2026-11-30.** It is the picture the driver's library draws for those lists. It is not byte equality with that library's own full draw. Angel: "wasn't there a mandate not to make comparisons between libraries? Isn't that by design that thor would be a little different?" A library that rounds a pixel on the border of a redrawn region one level otherwise than it does inside a full draw gives its own answer, and that is not a false picture. A shape left clipped that a full draw shows unclipped is a false picture.
* Stage 2 found both in ThorVG 1.1.3, by comparing a partial draw with a new full draw of the same lists: border pixels of a redrawn region differ by one level for each translucent layer on its 64-bit ARM path, which upstream knows and declined to change (thorvg/thorvg#4830); and a clip added, changed or removed on a kept node is not always redrawn. A driver whose library does not redraw for a kind of change draws full for that kind of change, by a rule it can state. Upstream's open thorvg/thorvg#4751 was reproduced and is the library's straight-alpha layouts, which the driver refuses.
* A driver may reach that picture by changing only what differs, and then `FrameResponse::$changed` holds the regions it changed. Every pixel that differs from before lies in one of them; a region may be larger than what differs.
* A driver that keeps nothing between requests draws `LAST_DRAW` as it draws `NOTHING`, and answers the whole frame changed. That is always right, so no driver has to do more, and no capability is asked.

**A middleware says whether it writes into a frame.** One more method on the contract, since nothing else can tell the kernel:

```php
interface DrawingMiddleware
{
    /** Whether it writes into a frame it is handed. False for one that only reads it, adds lists, or answers with a frame of its own. */
    public function writes(): bool;
}
```

* Changed regions cannot carry it. An effect over the whole frame, after a driver that answered the whole frame changed, has no region to add, and its second pass would fall twice on pixels the driver did not draw again.
* A middleware that draws under the lists and hands the request on with `withBackdrop()` writes into the frame, and says so.

**The kernel's rule, a ninth.** A driver that is told `LAST_DRAW` when it is not true draws a false picture, so the word reaches a driver only when the kernel can stand behind it. The kernel does not list the ways a frame can stop holding its last draw. It keeps one mark, takes it off whenever anything could have written, and puts it on at one moment only.

| Rule | How it is enforced |
|---|---|
| A driver is told a frame holds its last draw only when the kernel can vouch for it | the kernel keeps one mark for a frame, "holds its last draw", shared by every pipeline. At the driver, and nowhere before it, `LAST_DRAW` is made `NOTHING` unless every condition below holds |

**What a draw is judged on** is the middleware the pipeline held, switched on, when the draw began. One removed, added or switched off during the draw changes nothing for that draw. Below, "a writer" is one of those that says it writes.

**The frames a draw touches** are the frame the pipeline is asked to draw, the frame its driver is handed, and, in a draw with a writer, every frame that crosses a middleware: each one passed to `$next` and each one handed back.

**Touching a frame takes its mark off and stamps it.** The stamp says which draw touched the frame last. One draw can run inside another on the same frame, from a listener of a mail the driver sends or from a middleware's own work, and the stamp is how each of them knows.

**When a draw ends, every frame it touched is left without the mark**, with two exceptions, and both need the frame to still carry that draw's own stamp:

* **The mark goes on** the frame the driver was handed when it is the frame the pipeline was asked to draw, the request reached the driver as `NOTHING` or `LAST_DRAW`, the outcome as the pipeline answered it is `DRAWN`, and the draw had no writer. After `BACKDROP` the frame holds more than the lists drew. A dropped frame is not shown, so the regions it changed never reached whoever asked, and nothing is built on it.
* **The mark is put back** on the frame the pipeline was asked to draw when it had the mark as the draw began, no driver was reached because a middleware answered without calling `$next`, the draw had no writer, and no throw was recorded in it. The frame still holds what it held.

A frame that carries another draw's stamp when this one ends is left without the mark, whatever that other draw put there. That can cost one full draw and can never show a false picture.

**The driver is told `LAST_DRAW`** when all of these are true:

* the request the pipeline was asked to draw said it, and the request that reaches the driver still says it. A middleware can take the word away, and cannot put it there;
* the frame the driver is handed is the frame the pipeline was asked to draw. The asker's statement is about its own frame;
* that frame had the mark when the draw began, and still carries this draw's stamp when the driver is reached. This is checked before the frame is handed to the driver, since handing it over touches it;
* the draw has no writer.

* The mark is kept by the frame object, weakly, so it is gone with the frame. Two frames drawn in turn each have their own.
* `writes()` is read once, when a middleware joins a pipeline, with its stage and its forms. During a draw the kernel calls nothing of a middleware but `handle()`, as now, and a throw from `writes()` reaches whoever built the pipeline.
* The middleware see the word as the asker said it. Only the driver's copy is changed.
* What the kernel cannot see, it does not claim: memory written by its owner while lent, a frame drawn by calling an engine's `execute()` around the kernel, a middleware that keeps a frame and writes into it outside a draw in which it was handed it, and a middleware that, inside one `handle()`, writes into a frame and then asks for a draw of it with `LAST_DRAW`: it is the asker of that draw. The statement is the asker's, as it is in the libraries above, and a frame drawn around the kernel is the asker's to answer for.
* `FrameResponse::$missed` under `LAST_DRAW` holds everything the lists use that the driver lacks, drawn again or not, as it does under `NOTHING`.
* The rule that a frame which came back in place of another is wholly changed stands, but for a middleware that keeps its frame, under [The regions of a frame a middleware keeps](#the-regions-of-a-frame-a-middleware-keeps). So does what the layout amendment says of a converted frame. The regions of a `LAST_DRAW` response are against what that frame held; what a place with more than one frame has on screen is the places design's to settle.

**What it lets a driver do, and does not prescribe.** How a driver keeps what it keeps is its own. For ThorVG, stage 2 found that the way of drawing is fixed when a canvas is made, so drawing over a backdrop and drawing what changed are two canvases on one frame's memory; that belongs to the driver's plan, with its evidence.

**What it changes in what is built.**

* Topside: `FrameRequest`, `DrawingMiddleware`, `DrawingKernel` and `FramePipeline`, their fakes and tests.
* `venusian-blend2d` and `venusian-pluto`: the one line each that reads `$request->clear`, the tests that set it, and where the README or `.okf` names it.
* `venusian-pixman`: `writes()` on the converter, false; its suite's own engine reads `$request->clear`.
* In this revision above: `withoutClear()` in the list of copies, and `$clear` in `FrameRequest`.
* No signature of `Engine`, `Frame` or `DrawingSurface` changes.

**Proposals to approve, this amendment**

1. `FrameHolds` with its three cases, in place of `FrameRequest::$clear`; `withBackdrop()` in place of `withoutClear()`.
2. `LAST_DRAW` as written: the asker's statement, the same picture as `NOTHING`, changed regions answered, and a driver free to draw it as `NOTHING`.
3. `DrawingMiddleware::writes()`.
4. The ninth rule: the one mark for a frame, the frames a draw touches, the two cases in which a draw leaves the mark, and when a driver is told `LAST_DRAW`.

## The format of pixel memory

**Amended 2026-11-30, after the phase closed. Approved by Angel on 2026-11-30 with the pixel muxing section of the [places design](/design/places.md): "I approve your end and Viz's end, but Viz's team can't start yet". Nothing is built from it until Angel says so.**

It replaces part of [The layout of pixel memory](#the-layout-of-pixel-memory). That amendment left the layouts a panel takes to the design for the places a frame goes, and that design states a format with a `FormatSpec`: a panel's memory is several separate facts, an ink panel's palette among them, and a closed list of whole formats cannot carry them. The wording approved is in the places design, under "Where the format words live" and "One vocabulary for the engines too". What it changes here:

**A format is a `FormatSpec`, in place of `PixelLayout`.** `FormatSpec` lives in `Surface\NutsAndBolts` and belongs to no component. `PixelLayout` is removed. Its four words become four named formats, and a driver names the same ones it names today:

```php
FormatSpec::bgra8Premultiplied();   // PixelLayout::BGRA_PREMULTIPLIED
FormatSpec::rgba8Premultiplied();   // PixelLayout::RGBA_PREMULTIPLIED
FormatSpec::bgra8Straight();        // PixelLayout::BGRA_STRAIGHT
FormatSpec::rgba8Straight();        // PixelLayout::RGBA_STRAIGHT
```

```php
readonly class PixelMemory
{
    public function __construct(
        public int $address,
        public int $width,
        public int $height,
        public int $stride,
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

* A `FormatSpec` is a value, not a case of an enum: two made alike are two objects. Nothing in the kernel, a driver or a middleware compares formats with `===` or a strict `in_array()`. Each compares with `equals()`, keys an array with `key()`, and names a format in a message with `describe()`.
* Everything the layout amendment says of `$layouts` holds for `$formats`: it is read only when the request is answered in `PixelMemory`, the constructor refuses it without `PixelMemory` in `$accepts`, and no `with…()` method changes it.
* **The eighth rule** reads as before, with `equals()` in place of enum identity: memory in none of the formats asked for makes the outcome `DROPPED`, and the kernel reports the format the memory has and the formats asked for, each with `describe()`.
* A driver's own checks stay its own. A stride or an alignment its library cannot draw into is a fact of the library, not of a format, and `Engine::frame()` refuses it as today.

**An engine says which formats it draws, in two statements.**

```php
interface Engine
{
    /** @return list<FormatSpec> The formats of lent pixel memory this engine draws into, most wanted first; empty when it draws into none. */
    public function draws(): array;

    /** @return list<FormatSpec> The formats a frame of its own comes in, on a surface that lends nothing, most wanted first; empty when it gives no pixel memory. */
    public function makes(): array;
}
```

* They are the statements `gives()` and `takes()` make for forms, one level down. Whoever joins a place to its drawer reads them before any frame; how it decides is the places design's.
* They are two because they differ in what is built: ThorVG draws into lent memory in either premultiplied order, and a frame of its own is always BGRA. Blend2D and PlutoVG answer BGRA premultiplied to both.
* A shared format does not promise that a driver takes lent memory.

**A surface says which formats a frame of the engine's own is wanted in. Added 2026-12-01, with stage 1 of the LVGL driver.** `makes()` answers a list, and `Engine::frame()` had no way to be told which of them is wanted, so a driver that makes more than one format could only give its first: LVGL makes six, and its 1-bit frames could not be reached through the contract. What a place wants is the place's to say, and the surface is the case the place hands over:

```php
interface DrawingSurface
{
    /** @return list<FormatSpec> The formats a frame of the engine's own is wanted in, most wanted first; empty when any will do. Read only when the surface lends nothing. */
    public function formats(): array;
}
```

* On a surface that lends nothing, the engine makes its frame in the first of `formats()` that its `makes()` names. When `formats()` is empty or names none of them, it makes the first format of `makes()`.
* It never refuses a surface for a format. What the frame then holds is judged where it always is: by whoever joins the place, by a converter, and by the eighth rule.
* On a surface that lends memory, the format is the memory's own and `formats()` is not read.
* `OffscreenSurface` takes the formats as its fourth argument, empty by default.
* Decided by the reviewer: it is the statement `lends()` makes for forms, one level down, as `draws()` and `makes()` are for an engine.
* Built 2026-12-01. ThorVG's `makes()` then answers both premultiplied orders: its library allocates a frame of its own in either (`tvg_swcanvas_alloc_target` takes the colorspace), which nothing could ask for before. The sentence above that says a ThorVG frame of its own is always BGRA is what was built on 2026-11-30. Blend2D and PlutoVG make one format in their libraries. LVGL makes six.

**What it changes in what is built.** `PixelMemory`, `FrameRequest` with its constructor's check, `EngineException`'s messages, the eighth rule's check in `FramePipeline`, `Engine` and `RenderingEngineAdapter` in topside, with their fakes and suites. In `venusian-blend2d`, `venusian-pluto` and `venusian-thor`: the engine and frame class of each, where a layout is compared or printed, `draws()` and `makes()`, and each suite's `FrameTest` and scene. In `venusian-pixman`: the converter and its frame, its frames kept by `key()`, and its suite's support files. Each of the four requires `venusian/topside` whole, so only the version changes.

## The regions of a frame a middleware keeps

**Amended 2026-11-30, after the phase closed. Approved by Angel on 2026-11-30 with the same section of the [places design](/design/places.md). Nothing is built from it until Angel says so.**

**What is missing.** A frame that comes back in place of the one sent in is marked wholly changed. A converter answers with a frame of its own, so behind one, a place is handed the whole frame for every draw, whatever the driver changed. The layout amendment left this to the places design, "with the place that needs it". The place is a panel on a slow wire: measured on 2026-11-30, a whole 320 by 480 frame at 16 bits took 172.3 ms to send.

**A middleware says whether it keeps what it answers with.** One more method on the contract:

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

* It is read once, when a middleware joins a pipeline, with its stage, its forms and `writes()`: five things, and during a draw the kernel still calls nothing of a middleware but `handle()`. A throw from `keeps()` reaches whoever built the pipeline.
* Every `DrawingMiddleware` gains the method, and answers false unless it keeps.

**The record.** For each pipeline, for each middleware that says it keeps, and for each request frame, weakly: the stamp of the last draw that middleware ran in, and the frame it answered with, weakly. It is written on every draw the middleware runs in, with no frame when it answered with the frame it was handed. The record holds for a draw only when its stamp is the stamp the request frame carries as that draw begins, read where the mark is read, before the draw's own touch.

**The rule, added to the ninth.** For a middleware that keeps, it takes the place of "a frame that came back in place of another is wholly changed":

| When | What the kernel does |
|---|---|
| On the way out, before the middleware's work | the response it is handed carries `changed` as the whole frame, unless the driver was told `LAST_DRAW` in this draw and the record holds |
| After the middleware answers with a frame other than the one it was handed | its `changed` stands only when that held and the frame it answered with is the frame in the record. Otherwise the whole frame, as before |

* The kernel judges before the middleware works, because only the kernel knows what the middleware cannot see: another pipeline that drew the same frame in between, a draw made while the middleware was out of the pipeline, and a draw it passed through. The one comparison of stamps covers all three.
* One case the kernel cannot see, and the middleware can: requests that want format X, then Y, then X. At the third the record holds and the middleware is handed small rects, and its image for X missed the second draw. Before the middleware works, the kernel cannot know which of its frames it will answer with. The duty in the `keeps()` docblock closes it: the image for X is not the frame it answered with last, so it is brought up to date whole, and the second row answers the whole frame for it.
* The two rows and the duty together leave no case where a kept frame is behind its source.
* A middleware that does not keep, and a driver, are judged as before.
* **Made plain 2026-12-01, at the build, where the second row could be read two ways.** A keeping middleware that answers with the frame it was handed has put no frame in place of another, so the second row does not judge it: its `changed` stands as it answered, as for any middleware. Otherwise a converter that joins every pipeline and has nothing to convert would turn every driver's regions into whole frames. The record is still written for that draw, with no frame.
* What the kernel asks of a frame to make `changed` the whole frame is the kernel's own call. A frame that throws there is dropped and reported as the kernel's, and no middleware is switched off for it.
* **What PHP cannot enforce.** The duty. A middleware that answers true and writes handed rects into a frame it did not answer with last shows pixels that are behind, and the kernel cannot see it. Topside's own keeping middleware is tested for it, and the docblock is what binds another.

**Two consequences, as the rules are approved.**

* A pipeline with a middleware that `writes()` never tells its driver `LAST_DRAW`, so a place behind a writing effect is always handed the whole frame.
* Of the three drivers built, only ThorVG answers regions. Blend2D and PlutoVG answer the whole frame for every draw, so their places are handed whole frames with or without a keeping middleware.

**The Pixman converter** answers `keeps()` true. Its conversion does not change: it converts the whole frame on every draw, so its image is always current. Its response then carries the driver's regions to the place, and its own work for a draw is the same as before.

**What it changes in what is built.** `DrawingMiddleware`, the record and the two rows in `FramePipeline`, `FakeMiddleware` and the kernel's suites in topside; `keeps()` on the Pixman converter, the one middleware a jovian holds.

**Proposals approved, these two amendments**

1. `PixelMemory::$format` and `FrameRequest::$formats` as `FormatSpec`, in place of `PixelLayout`, whose four words become four named formats; the eighth rule with `equals()` and `describe()`.
2. `Engine::draws()` and `Engine::makes()`.
3. `DrawingMiddleware::keeps()` with its duty, the record, and the two rows that let a keeping middleware's regions stand.

## What a driver cannot draw

Revision 1's three cases, what is left out, and `CapabilityMissing` stand. The table for this phase, from the extensions' stubs and from stage 1:

| Capability | Blend2D | PlutoVG | ThorVG |
|---|---|---|---|
| `QUADRATIC_SEGMENTS` | call | call | none |
| `CLIP_TO_PATH` | none | call | call |
| `GROUP_OPACITY` | none | none: its opacity is applied to each draw | call |
| `GRADIENT_SPREAD` | call | call | call |
| `STROKE_DASHES` | none: found in stage 1, its stroker reads no dashes | call | call |
| `STROKE_MITER_LIMIT` | call | call | call |
| `GRADIENT_HARD_STOPS` | confirmed in stage 1 | none: found in stage 1 | confirmed in stage 2 |

Each cell is confirmed against the library's documentation in the stage that builds the driver.

**`GRADIENT_HARD_STOPS`, added 2026-11-30 during stage 1.** Two stops of a gradient at one offset are a hard edge between their colors, as in SVG. PlutoVG 1.3.3 draws a ramp there: its loop passes over the pair without taking the later color (`plutovg-blend.c`). That is a false picture, and its documentation gives no other way, so it is case 3: the fill or stroke painted with such a gradient is left out and reported. Nothing in PHP moves a stop to imitate the edge. Angel, asked whether to add a capability the engine answers no to: "okay".

**`GRADIENT_UNLIMITED_STOPS`, added 2026-12-01 with the LVGL driver's plan.** A gradient holds any number of stops. Blend2D, PlutoVG and ThorVG take any number: each allocates by the count it is given. LVGL holds a fixed number, set when its extension is built (`LV_GRADIENT_MAX_STOPS`), in an array inside every path's fill and stroke, and it has no call that takes more. Baking the gradient in PHP would be an imitation, and drawing the first stops as if they were all is a false picture, so it is case 3, as hard stops are for PlutoVG: a driver whose library holds a fixed number answers no, draws a gradient within that number, leaves out the fill or stroke painted with one beyond it, and reports it. Its README states the number. No mature library shows an application a limit here: Skia bakes a gradient of many stops into a texture and ThorVG into a table of 1024 colors. LVGL's own calls give no such way. Decided by the reviewer on the ruling Angel gave for `GRADIENT_HARD_STOPS`, after Angel: "YOU KNOW WHAT THE ANSWER SHOULD BE".

## A path reaches a library in one call

**Proposed.** Revision 1 allowed one PHP call for a segment where a library has no call that takes many. Stage 1 measured that against a helper in the extension that reads the path's memory: for a path of 5,000 cubic segments from the `c` recorder, 747 µs by calls and 30 µs by the helper. So:

* Each driver hands a path over in one call, from `Outline::memory()`.
* Where the library's own call takes segments in another layout, the conversion is in its extension. Where the library has no such call, its extension has a helper that appends the segments, as ext-blend2d has. The helper reads segment letters and 64-bit numbers at two addresses and names no package.
* Each helper is named in the report of the stage that adds it.

## How it is checked

**Proposed.**

* A driver's suite names no recorder. It takes the recorder topside's manager gives by default and draws what that recorder made. Angel, 2026-11-30: "blend2d shouldn't need ext-drawlist, it shoudn't even know that a drawlist is a c or php drawlist". Topside's own Graphics suite holds both recorders to the same program for the same calls, so a driver that reads one reads the other. Amended that day: the first text had each suite run on the `c` recorder alone, which made a driver's tests name a recorder and need its extension.
* A driver's suite holds what the driver wrote: each value it maps onto the library's, each capability both ways, a frame's life, a frame on a surface that lends its place, and that an unchanged picture is not built again. It does not hold the library to its own documentation; that is the extension's suite.
* A test of a recorded path's memory belongs to the extension that reads it and to topside. The Blend2D package's `PathMemoryTest.php` goes.
* Topside's suite holds the kernel: each rule in the table above, with a driver and middleware that are fakes and draw nothing.
* Pixels are read as revision 1 says. No driver's output is the expected value of another.
* One timing for each driver, as revision 1 says, and one of a pipeline with and without its middleware.

## Stages

**Proposed.** Each stage ends with a report to Angel: what was built, the test lines, the timing, any binding added. Approving this revision approves stages 1 to 3.

### 1. The kernel, Blend2D and PlutoVG, and the first middleware

* Topside: the contracts above, `FrameRequest`, `FrameResponse`, `DrawingKernel`, the pipeline, `RenderingEngineAdapter`, `Gfx`; `Frame::draw()` removed.
* Blend2D moves to `execute()` and `frame(DrawingSurface)`, and its suite to the rule above.
* PlutoVG is the second driver, so the contract is not proven by one. Its extension has a surface over memory at an address (`plutovg_surface_create_for_address`). It is owed the path helper.
* Two middleware, unlike: Pixman's layout converter, which works on the frame and answers with another, and one that adds a draw list, in the application that shows the stage.
* The stage is shown in a real application, which needs a place a frame goes. The three kinds of place, a toolkit canvas, a staged window and an embedded panel, are designed together in one design of their own, drafted when this revision is approved, so that none is shaped by another. Stage 1 is not reported as done before a frame is on screen through one of them.

### 2. ThorVG

The one that keeps a scene of its own and updates what changed. Binding it is owed: its path call from memory at addresses (`tvg_shape_append_path` takes PHP arrays today).

### 3. The contract settled

Whatever in topside fewer than two drivers or two middleware used is removed, and every change the three forced on this draft is reported.

**Closed 2026-11-30.** The report was made from the three drivers and the converter.

* Everything a driver implements or reads is used by all three drivers. Nothing of it is removed.
* One middleware was built, Pixman's layout converter. Nothing of the middleware contract is removed: the reviewer set the removal rule aside for it, since the rule was the reviewer's own and would have taken out what is built, tested and passed. Three of the four stages, the copies that add a list, `add()`, `remove()`, `engines.middleware` and a middleware that writes have no user outside topside's own suite yet.
* The second middleware of stage 1, one that adds a draw list, is built with the application that shows the stage. Angel, on building another now: "If it's not already built then I don't want it right now."
* What the drivers forced: the pixel layout word, what a frame holds, `GRADIENT_HARD_STOPS`, and the space of a group's clip, each amended above or in the [Graphics design](/design/graphics.md). Where the drivers differ in wording, in the order of their checks and in their stride rules, each says its own library's answer, and nothing makes them match.

## What happens to what exists

**Proposed.**

| What | Becomes |
|---|---|
| `Surface\Contracts\Engines`, `EngineManager`, `PixelMemory`, `config/engines.php` | kept; `Engine` and `Frame` change as above |
| `Gfx.php`, `RenderingEngineAdapter.php`, not yet committed | kept, as above |
| `jovian/venusian-blend2d`, the engine | kept; `Blend2DFrame::draw()` becomes `Blend2DEngine::execute()` |
| `jovian/venusian-vulkan` | out of this phase. Nothing in it is changed, committed or registered until the GPU hardware layer's design says what each part becomes |
| `jovian/venusian-pluto`, `-thor`, `-pixman`, as they are | written for contracts that are gone; rewritten in their stages |

## What this replaces below

* [What this phase is](#what-this-phase-is): the table of five, and the three bullets on Vulkan.
* [What an engine is](#what-an-engine-is): `Engine` and `Frame`.
* [The forms a frame is given in](#the-forms-a-frame-is-given-in): the Vulkan and Mindbrix rows; "what a frame takes arrives with the targets".
* [What an engine cannot draw](#what-an-engine-cannot-draw): the table of capabilities by engine. The three cases, what is left out and the mail stand.
* [Geometry reaches a library through its own calls](#geometry-reaches-a-library-through-its-own-calls): one call for a segment.
* [Vulkan](#vulkan): not in this phase. "A call the engine needs that the extension does not bind is bound" stands for every driver.
* [Shaders are a debt](#shaders-are-a-debt): "In this phase" no longer applies. The debt stands.
* [Packages](#packages), [How it is checked](#how-it-is-checked), [Stages](#stages), [Proposals to approve](#proposals-to-approve).

## Proposals to approve, revision 2

1. `Engine` with `gives()`, `takes()`, `frame(DrawingSurface)` and `execute()`; `DrawingSurface` with `size()`, `scale()`, `lends()` and `lend()`, and topside's one surface that lends nothing; `Frame` with no `draw()`.
2. `FrameRequest` and `FrameResponse` as written, readonly, with `FrameOutcome` (`DRAWN`, `DROPPED`).
3. `RenderingEngineAdapter` as what a driver extends, holding `validateInstallation()` and the once-only mail; `Gfx::engine()` and `Gfx::pipeline()`.
4. `DrawingMiddleware` with `stage()`, `takes()`, `gives()` and `handle()`.
5. The four stages `CONVERSION`, `EFFECT`, `OVERLAY`, `BACKGROUND`, the order inside one, and no priority numbers.
6. `DrawingKernel` as `engines.kernel`: `alias()`, `push()`, `pipeline()`; a pipeline's `draw()`, `add()` and `remove()`; `config('engines.middleware')`.
7. The seven rules the kernel enforces.
8. A middleware that throws: the frame dropped, the middleware switched off in that pipeline, one `DrawingMiddlewareFailed` mail. A driver that throws: the frame dropped.
9. The capability table for the three drivers.
10. A path in one call from its memory, with a helper in each extension that needs one.
11. Suites that name no recorder, holding what the driver wrote.
12. The three stages; PlutoVG as stage 1's second driver; Pixman's converter and a list-adding middleware as stage 1's two.
13. The places a frame goes, a toolkit canvas, a staged window and an embedded panel, designed together in a design of their own; Mindbrix deferred until one of them lends a view.
14. `jovian/venusian-vulkan` untouched until the GPU hardware layer is designed.

# What this phase is

**Agreed.** Graphics produces a program and hands it over as a `DrawList`.[^graphics] No real library has read one yet: the readers are tested with fakes. This phase builds the first engines, before any target.

Five engines, built so that no one kind shapes the contract. Angel set the spread:

| Engine | Processor | How it works | Where its picture is |
|---|---|---|---|
| Blend2D | CPU | draws each instruction as it reads it | pixel memory |
| ThorVG | CPU | keeps a scene of its own and updates what changed | pixel memory |
| Vulkan | CPU | its own shaders, run by the software device | an image of that device |
| Vulkan | GPU | the same shaders, run by the graphics card | an image on the graphics card |
| Mindbrix | GPU | keeps a list of scenes that its own view draws | its own view |

* "You need a real engine in there too, so either Vulkan or Metal." Vulkan: it runs on all three machines, and it draws with no window.
* Vulkan CPU and Vulkan GPU are one engine registered twice. One registration picks a graphics card, the other the software device.
* ThorVG on the GPU is not in this phase. Its GL engine is handed an OpenGL context and makes none, so it needs another package to exist first. Angel: "that changes its ability to be in this sample", and: "Replace ThorVG GPU with mindbrik's rasterizer in its place." It returns when something gives a context, with the optional `--enable-thorvg-gl` build and its OpenGL version check.
* What is in the engine packages today may be deleted, repurposed or rewritten. Angel: "Whatsever's in the jovians for these engines are subject to be deleted, repurposed or rewritten if they don't fit the shape."

Not in this phase: targets, images, text, a second GPU API, the engine topside ships.

# What an engine is

**Proposed.** An engine reads a `DrawList` and draws it into a frame. The contract never says what a frame is made of.

```php
namespace Surface\Contracts\Engines;

interface Engine
{
    public function supports(Capability $capability): bool;

    /** A place of this size the engine draws into. The engine keeps it. */
    public function frame(int $width, int $height, float $scale = 1.0): Frame;
}

interface Frame
{
    /** @return array{int, int} */
    public function size(): array;

    public function scale(): float;

    /**
     * Draws the list as it is now. What needs a capability this engine lacks is left out,
     * with all that is inside it, and reported; the rest is drawn.
     *
     * @return list<Capability> The capabilities the list used and this engine lacks; empty when all of it was drawn.
     */
    public function draw(DrawList $list): array;

    /** @return list<class-string> The forms this frame can be given in, most wanted first. */
    public function gives(): array;

    /**
     * The frame in $form.
     *
     * @throws EngineException When the frame cannot be given in that form.
     */
    public function give(string $form): object;

    public function release(): void;
}
```

* An engine implements `SceneReader` and `PictureReader` with its own library's calls.[^readers] Topside translates nothing for it.
* An engine that draws at once walks the whole list on each `draw()`. An engine that keeps a scene keeps one object of its own for each node, and uses `revision()` to leave an unchanged node alone.
* A package registers once for each role it fills. `EngineManager` is registered as `engines`; `config('engines.default')` names the default, as `toolkits.default` does. Topside ships no engine in this phase, so with none named the manager refuses and lists the engines that are registered.

## The forms a frame is given in

**Proposed.** A form is a named way a frame exists. Topside describes one form itself; a package that has another names it and says what it hands over.

```php
namespace Surface\Engines;

/** Pixels in memory: the one form topside describes. */
final readonly class PixelMemory
{
    public function __construct(
        public int $address,
        public int $width,
        public int $height,
        public int $stride,
        public ChannelOrder $order,       // RGBA or BGRA, as bytes in memory
        public bool $premultiplied,
        public object $owner,            // kept so the memory outlives its reader
    ) {}
}
```

| Engine | Gives |
|---|---|
| Blend2D, ThorVG | `PixelMemory`: the memory they draw into |
| Vulkan, either registration | `PixelMemory`, by copying its image to host memory when asked, and not before |
| Mindbrix | its view, in a form its own package names. Not `PixelMemory`: the library has no call that hands a picture back |

A frame that is asked for a form it lacks refuses. That is the "no route" answer in its first use.

What a frame *takes*, a target's memory, context or layer to draw straight into, arrives with the targets. `give()` is the half this phase can build and test.

# What an engine cannot draw

**Agreed.** Angel: "if the library has workarounds those are legal, if you are creating your own logic workarounds to fill in an supported method, then that's wrong. You should already know how to handle when a lib has neither a method or a supported strategy."

For each thing a program can hold, an engine is in one of three cases:

1. Its library has the call. The engine uses it.
2. Its library has no call and its own documentation gives a way. The engine uses that way.
3. Neither. The engine answers no to that capability. Nothing draws in its place and nothing in PHP imitates it.

**A missing capability never stops a frame.** Agreed, on the ruling Angel gave for menus ("So you think throwing and crashing the application is the right thing to do?"): what is good stays, and the application keeps running.

* The engine draws all it can.
* The smallest part that depends on the missing capability is left out, with all that is inside it:

| The list uses | An engine without it leaves out |
|---|---|
| a quadratic segment | the fill, stroke or clip whose path holds it |
| a clip to a path | everything drawn under that clip, until its restore, or the group with that clip |
| a group opacity below 1 | that group |
| a repeat or reflect spread | the fill or stroke painted with that gradient |
| dashes, or a miter limit the library cannot set | that stroke |

* It is left out and not drawn plainer. A shape without its clip, or a see-through group drawn solid, is a wrong picture, and it can cover a right one. Leaving out shows less and never something false.
* `draw()` returns the capabilities that were missed, and one `CapabilityMissing` mail goes out for each engine and capability, the first time it is missed. It names the engine and the capability.
* `supports()` lets an author ask first.

**Proposed:**

```php
namespace Surface\Contracts\Engines\Mail;

readonly class CapabilityMissing implements NamedSignal
{
    public function __construct(
        public string $engine,
        public Capability $capability,
    ) {}

    public function name(): string
    {
        return "engine.capability.missing.{$this->engine}";
    }
}
```

`Capability` is a closed enum that topside owns. An author can ask before drawing.

**Proposed:** the first set, one case for each thing the survey found some engine to lack.[^survey]

| Capability | Blend2D | ThorVG | Mindbrix | Vulkan |
|---|---|---|---|---|
| `QUADRATIC_SEGMENTS` | call | none: its paths are move, line, cubic, close | call | shaders |
| `CLIP_TO_PATH` | none: rect clips only | call | call | shaders |
| `GROUP_OPACITY` | none: no layers | call | none | shaders |
| `GRADIENT_SPREAD` (repeat, reflect) | call | call | none: a gradient has no spread | shaders |
| `STROKE_DASHES` | call | call | the library's own way: a dashed copy of the path | shaders |
| `STROKE_MITER_LIMIT` | call | call | none | shaders |

Each "none" is confirmed against the library's documentation in the stage that builds the engine, and a documented way moves it to case 2. Fills, strokes, both fill rules, caps, joins, linear and radial gradients, save, restore and transforms are carried out by all five and are not capabilities.

Vulkan has no library that draws paths: its engine is its own shaders, so it carries out everything, and each row is work in this phase.

# Geometry reaches a library through its own calls

**Proposed.** An engine hands a path to its library with the library's path calls, in PHP, one call for a segment where the library has no call that takes many. That is carrying an instruction out, and it is the engine's own cost. It is measured in each stage and reported.

No engine packs, converts or reshapes path numbers in PHP for its library. Where a library wants what the program does not hold, that is case 3 above.

# Vulkan

**Agreed.** Angel: "if you need more bindings you need to say so. bitching that methods are bound is low-effort and has one solution, fucking adding the bindings."

* A call the engine needs that the extension does not bind is bound, and named in the stage's report. It is never a reason to leave something out.
* The path segments go to the device as numbers and the shaders do the work: cut curves, fill through the stencil, cover, stroke with caps, joins, miter limit and dashes, clip, blend a group at its opacity, paint gradients with their spreads.
* The GPU registration refuses the software device and the CPU registration refuses a graphics card, each by name.

# Shaders are a debt

**Agreed.** Angel: "I get you probably need shaders defined for Vulkan and that's fine as long as you understand that shaders needs to be serviced and cross-compiled, with support for shit already custom made like the shader you'll probably write for vulkan to work in this slice. So that needs to be logged away conspicuopusly."

**The debt.** Every shader this phase writes is in one GPU API's language, compiled by hand, and belongs to one package. Until there is a shader service, each is a fork that cannot move to another GPU API.

**What exists today.** The Vulkan package holds about fifty GLSL files, each compiled with `glslangValidator -V` by hand and committed beside its `.spv`. No script, no build step, no cross-compiler: no extension binds one.

**What the service owes.** One place shaders are kept, compiled and cross-compiled for each GPU API, that takes in the shaders that already exist, hand-written ones included.

**In this phase.**

* The Vulkan engine's shaders are written in GLSL and compiled as the package compiles them now.
* Every shader file the phase adds, changes or keeps is listed in a table in the package's knowledge bundle, and repeated in each stage's report.
* The shader service has its own design. It is owed before a second GPU API gets an engine, and this document does not approve building that engine.

# Packages

**Proposed.** Each requires its own extension and topside, and nothing else.

| Package | Extension | Registers |
|---|---|---|
| `jovian/venusian-blend2d` | ext-blend2d | `blend2d` |
| `jovian/venusian-thor` | ext-thorvg | `thorvg` |
| `jovian/venusian-vulkan` | ext-vulkan | `vulkan`, `vulkan-cpu` |
| `jovian/venusian-mindbrix` (new) | ext-mindbrix | `mindbrix`, on macOS only |

Topside gains the `Surface\Engines` component, `venusian-surface/engines`, with the manager, `PixelMemory` and `ChannelOrder`. Its contracts are in `Surface\Contracts\Engines`, the folder Angel made, and so are `Capability`, the mail and `EngineException`: interfaces, enums and exceptions live under `Surface\Contracts`.

# How it is checked

**Proposed.** Tests and timing run under the ZTS binary. Each package tests only itself.

* **Pixels by the engine's own rule.** An engine draws a few small lists into a frame, and the test reads pixels at points chosen well inside and well outside each shape, where every correct engine gives the paint or the background. No engine's output is the expected value of another.
* **Mindbrix has no pixels to read.** Its tests check the scene it builds, through the getters its draws have, and that its view asks for the list. Its test opens one window on the Mac for a moment, since the view draws only inside a window; Angel is told before that test is run.
* **Each capability, both ways.** With an engine that has it, the list draws. With one that lacks it, the part is left out, the rest is drawn, `draw()` names the capability, and one mail goes out.
* **Both recorders.** Each engine reads lists from the `php` and the `c` recorder.
* **One timing for each engine:** a list of 500 and of 10,000 fills, first draw and a redraw with one picture changed. Reported; no bar.
* **Machines:** the Mac and the Pi. Mindbrix on the Mac only.

# Stages

**Proposed.** Each stage ends with a report to Angel: what was built, the test lines, the timing, the shader table, any binding added.

## 1. Blend2D and Vulkan GPU

The two most unlike, together: a CPU library that draws into memory, and shaders that draw into an image on the graphics card. With them, the draft contracts, the manager, `Capability` and `PixelMemory` in topside.

## 2. ThorVG and Mindbrix

The two that keep a scene. One gives memory; the other gives a view and no memory.

## 3. Vulkan CPU, and the contract settled

The second registration of the Vulkan engine. Then whatever in topside fewer than two engines used is removed, and every change the five forced on the draft is reported.

# Proposals to approve

1. `Engine` and `Frame` as written, in `Surface\Contracts\Engines`.
2. `PixelMemory` with `ChannelOrder` (`RGBA`, `BGRA`) and a premultiplied flag, in `Surface\Engines`.
3. A frame gives forms in this phase and takes none; taking arrives with the targets.
4. The six capabilities in the table, and the three cases that decide each cell.
5. One PHP call for a path segment where a library has no call that takes many, measured and reported.
6. `EngineManager` as `engines`, `config('engines.default')`, and no default engine in topside in this phase.
7. Driver names `blend2d`, `thorvg`, `vulkan`, `vulkan-cpu`, `mindbrix`.
8. Pixel checks at points well inside and well outside a shape, by each engine's own rule.
9. The three stages and their pairings.
10. What is left out for each missing capability, the `CapabilityMissing` mail, sent once for each engine and capability, and `draw()` returning what was missed.

[^graphics]: `Recorder::list()` gives a `DrawList` with `read()`, `changed()` and `revision()`.
[^readers]: `SceneReader`: `enter()`, `leave()`, `picture()`. `PictureReader`: `fill()`, `stroke()`, `save()`, `restore()`, `transform()`, `clip()`.
[^survey]: From the stubs of ext-blend2d, ext-thorvg, ext-mindbrix and ext-vulkan, read 2026-11-29. Blend2D: `bl_context_clip_to_rect_d` only, no layer call. ThorVG: `tvg_shape_move_to`, `_line_to`, `_cubic_to`, `_close`. Mindbrix: `RAPaint::initLinearLocationsStartEnd` and `initRadialLocationsCenterRadius` take no spread, `RADraw` has no opacity and no miter limit, `RAPath::dashedCopyWithPhaseLengths`.
