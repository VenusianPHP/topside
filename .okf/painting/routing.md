---
type: Module
title: Painting routing
description: Running any painter off the caller's loop — the thread, process and inline routes, how one is chosen, worker pools, one frame in flight, failures answered as frames, and measured hand-over times.
resource: src/Surface/Painting/Routing/
tags: [painting, routing, threads, processes, shared-memory]
status: draft
generated: { by: claude-fable/5.2, at: 2026-12-17T17:30:00Z }
sources:
  - id: design
    resource: designs/painting-routing.md
    title: Painting routing design
  - id: selector
    resource: src/Surface/Painting/Routing/PaintingRouteSelector.php
    title: PaintingRouteSelector
  - id: router
    resource: src/Surface/Painting/Routing/PaintingRouter.php
    title: PaintingRouter
  - id: completion
    resource: designs/painting-completion.md
    title: Painting completion
  - id: painter
    resource: src/Surface/Painting/Routing/RoutedPainter.php
    title: RoutedPainter
  - id: drawer
    resource: src/Surface/Contracts/Painting/PaintingDrawer.php
    title: PaintingDrawer
  - id: drawers
    resource: src/Surface/Painting/PaintingDrawerRepository.php
    title: PaintingDrawerRepository
---

# Routes

Chosen once when a routed painter is made, by `PaintingRouteSelector::select()`:[^selector][^design]

| Priority | `PaintingRoute` | When |
|---|---|---|
| 1 | `THREAD` | ext-parallel is loaded, threads are supported, and the bridge's `leavesMainThread()` is true |
| 2 | `PROCESS` | `shm_open` and `mmap` exist (ext-posi), and the bridge's `leavesProcess()` is true |
| 3 | `INLINE` | otherwise |

# Workers

A bridge whose painters draw on a native handle answers `leavesProcess()` false and is never given `PROCESS`, asked for or not: a handle's address means nothing in another process.

`RoutedPainter::prepareOn($surface)` prepares a painter on a surface where it runs. What crosses is the surface's geometry, its native handle and its API name; the painting side attaches a shader surface of its own with them, through `RoutedSurfaceHost`. The inline and thread workers serve it, and a worker process refuses and logs. Such a painter holds no memory. Before each frame is sent the surface's `generation()` is compared, and the painter is prepared on it again when it differs.

A painting thread is handed its bridge class, the application's config and its fonts as one serialized string, and unserializes them itself. parallel 1.2.15 and 1.2.16 give every thread the same interned copy of a string that crosses as an argument (`php_parallel_copy_string_interned`), and a class name looked up through such a copy resolved to another loaded class on the thread; a string the thread unserialized is its own. A shader set crosses the same way.

When `config.painting.compilers` names any, the painting side of a thread or a worker process also registers `PaintingServiceProvider` and the provider each named compiler's config gives as `painting.shader-compilers.<name>.provider`, so a painter compiles its shaders where it runs.

`PaintingRouter` takes the caller's loop and keeps a pool per route, bounded by `io-pools.pool_workers.threads.max_workers` or `.process.max_workers` (4 when unset); inline has one worker. A painter goes to the worker with the fewest painters and stays there, because native objects cannot cross threads or processes. A worker brings its bridge online before its first painter and offline after its last. `prepare()`, `prepareOn()`, `takeShaders()` and `release()` wait for the painting side; each has a twin that does not, below.[^router][^design]

# Frames

`RoutedPainter::submit(CommandBuffer, Rect ...$changed)` returns a `Promise` of a `PaintingFrameResult` (`ok`, `repainted`, `memory`, `dropped`, `error`). To wait: `$loop->await($painter->submit($buffer))`.

- **Thread**: the worker rings a unix socket per reply, which is a loop resource while a frame is owed.
- **Process**: the worker's reply pipe is the loop resource; pixels cross in shared memory (`SharedPixelBuffer`), commands through `CommandBufferPacker`.
- **Inline** paints on the spot and answers a settled promise, so a caller is written once for all three.
- **One frame in flight and one waiting** per painter. A further `submit()` replaces the waiting frame, whose promise settles `dropped`. Nobody reads the painter's memory between a `submit()` and its promise settling.
- **A painter that throws** is answered as a failed frame with the exception in `error`; the worker keeps serving.
- **A process worker writes frames to descriptor 3**, so what PHP or a library prints goes to the caller's STDOUT and STDERR and never into the frame pipe.
- **A dead worker process** settles everything it owes as failed (`worker died`), is logged once, and the next `prepare()` starts a new process. The painter is not re-prepared silently: its memory went with the worker.[^design]

# Asked without waiting

A routed painter is made without waiting for its worker to attach it. Four calls answer a `Promise` the caller's loop settles, and none waits for the painting side:[^painter]

| Call | Settles with |
|---|---|
| `preparing($geometry, $format, $into)` | true once the painter is prepared; false when it refused, with the painter left as it was |
| `preparingOn($surface)` | true once it is prepared on the surface as the surface was when asked |
| `takingShaders($set, $lazily)` | true once the set is taken; with `$lazily` false, once every shader is compiled where the painter runs |
| `releasing()` | true once its target is let go; the painter holds nothing from the moment it is asked |

- **What is asked is answered in the order it was asked.** A frame submitted while one of these is owed is painted after it.
- **A surface that changed is followed without waiting.** `submit()` sends the prepare and returns; the frame goes once the prepare is answered, and fails with "could not follow its surface's change" when it is refused.
- **The calls that wait are kept** for a caller with no loop running: a console command, a test, a step before the loop starts.
- **A worker's twins** are `attaching()`, `preparing()`, `preparingOn()`, `takingShaders()` and `releasing()` on `PaintingWorker`. A thread or a process settles them as it settles a frame, from the bell or the reply pipe; inline they are settled on the spot.
- **A worker process is started without waiting for it to boot** by the first of them: the boot is one more message answered later, and a child that could not boot is a child that died.
- **A painting thread's start is still waited for**, once for each worker: ext-parallel runs the autoloader on the new thread before it hands the runtime over, and the thread connects its bell before it boots the library. Booting the library, and everything after, is not.
- **A worker that died** settles what it owes as lost: a frame as failed, a prepare as refused, a release as done.

# A package's drawer

A shader painter's mesh calls are made on the painter itself, where it runs. A drawer is how a package is there: an object of its own, made on the painting side, that is handed the painter.[^drawer] It may be an engine's scene, a chart, a video effect or a widget library's shaders; the painter does not know which.

| Call | When | Does |
|---|---|---|
| `draw(Painter $painter, string $values)` | inside a frame, where `drawWith()` lies in the recording | draws with the painter: the commands, and the mesh calls when it is a `DrawsMeshes` |
| `told(Painter $painter, string $message): string` | outside a frame | takes a message from the caller and answers it |
| `released(Painter $painter)` | as the painter is released, before its target is let go | lets go of what it made with that painter |

- **Registered by name.** A package's provider adds its drawer to `PaintingDrawerRepository`, as the object or as a closure that makes it when a painter first asks.[^drawers] `config.painting.drawers` maps the name to that provider. The Painting provider registers each provider named there, and a painting thread or worker process registers the Painting provider as it boots when any is named: the one entry puts the drawer on every side a painter may run on.
- **One drawer for each side.** It is handed the painter on every call, so it serves every painter of its worker and keeps what it makes by painter.
- **In order, between a save and a restore.** The abstract painter saves, calls the drawer, and restores down to where it was, also what the drawer saved and left open, and also when the drawer throws.
- **A name nobody registered** draws nothing and is logged once for each name by each painter.
- **A drawer that throws** fails its frame with what it threw. `render()` ends the frame before it throws on, so the painter takes the next one, and a worker keeps serving.
- **Told by promise.** `RoutedPainter::tell($drawer, $message)` answers a `Promise` settled with the drawer's answer, and rejected with a `PaintingException` when no drawer has that name there, the drawer threw, the painting side was lost, or the painter was released first. A painter used directly has `tell()` itself, from `TellsDrawers`, which refuses inside a frame.
- **Kept in its place among the frames.** Told while a frame is in flight, a message is sent once that frame is back. Told after a frame that waits, it is sent once that frame, or the newer one that took its place, is back. So a drawer told to let a mesh go is told after the frames submitted before it.
- **A worker's twin** is `telling()` on `PaintingWorker`; the painting side's message is `drawer`.

# Readied on the window's side

A painter may run on a thread of its own, and a window system wants what is drawn on made and joined to the window on the thread that owns the window. So a library's bridge is a `ReadiesSurfaces`, and `RoutedPainter` calls it on the caller's side:[^painter]

| Call | When | Does |
|---|---|---|
| `readySurface($handle, $geometry): NativeHandle` | before a prepare on a surface is sent, on every route | makes what the painter draws on, joins it to the window, and answers the handle the painter is handed |
| `leaveSurface($readied)` | once a release is answered; once a prepare is refused; once the painter is prepared somewhere else | takes it out again |

- **The base answers the handle it was handed** and leaves nothing, so a library with nothing to make on that side is prepared exactly as before.
- **Neither call waits** for the painting side. Both are window-system calls that return at once.
- **Prepared again on the same surface,** the surface is readied again and nothing is taken out: what was readied is compared by its handle.
- **The router hands a painter its bridge** for this. A `RoutedPainter` made with no bridge readies nothing.

# Measured

On `fnk` (Pi 5), Blend2D at 640 × 360 with 500 rectangles: hand-over 0.055 ms on the thread route and 0.333 ms on the process route, against paints of 1.144 ms and 1.704 ms.[^completion]

[^design]: Painting routing design
[^selector]: PaintingRouteSelector
[^router]: PaintingRouter
[^completion]: Painting completion
[^painter]: RoutedPainter
