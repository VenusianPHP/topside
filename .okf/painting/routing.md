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

# Measured

On `fnk` (Pi 5), Blend2D at 640 × 360 with 500 rectangles: hand-over 0.055 ms on the thread route and 0.333 ms on the process route, against paints of 1.144 ms and 1.704 ms.[^completion]

[^design]: Painting routing design
[^selector]: PaintingRouteSelector
[^router]: PaintingRouter
[^completion]: Painting completion
[^painter]: RoutedPainter
