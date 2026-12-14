---
type: Module
title: Painting routing
description: Running any painter off the caller's loop — the thread, process and inline routes, how one is chosen, worker pools, one frame in flight, failures answered as frames, and measured hand-over times.
resource: src/Surface/Painting/Routing/
tags: [painting, routing, threads, processes, shared-memory]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-12T05:00:53Z }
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
---

# Routes

Chosen once when a routed painter is made, by `PaintingRouteSelector::select()`:[^selector][^design]

| Priority | `PaintingRoute` | When |
|---|---|---|
| 1 | `THREAD` | ext-parallel is loaded, threads are supported, and the bridge's `leavesMainThread()` is true |
| 2 | `PROCESS` | `shm_open` and `mmap` exist (ext-posi) |
| 3 | `INLINE` | otherwise |

# Workers

`PaintingRouter` takes the caller's loop and keeps a pool per route, bounded by `io-pools.pool_workers.threads.max_workers` or `.process.max_workers` (4 when unset); inline has one worker. A painter goes to the worker with the fewest painters and stays there, because native objects cannot cross threads or processes. A worker brings its bridge online before its first painter and offline after its last. `prepare()`, `attach()` and `release()` block.[^router][^design]

# Frames

`RoutedPainter::submit(CommandBuffer, Rect ...$changed)` returns a `Promise` of a `PaintingFrameResult` (`ok`, `repainted`, `memory`, `dropped`, `error`). To wait: `$loop->await($painter->submit($buffer))`.

- **Thread**: the worker rings a unix socket per reply, which is a loop resource while a frame is owed.
- **Process**: the worker's reply pipe is the loop resource; pixels cross in shared memory (`SharedPixelBuffer`), commands through `CommandBufferPacker`.
- **Inline** paints on the spot and answers a settled promise, so a caller is written once for all three.
- **One frame in flight and one waiting** per painter. A further `submit()` replaces the waiting frame, whose promise settles `dropped`. Nobody reads the painter's memory between a `submit()` and its promise settling.
- **A painter that throws** is answered as a failed frame with the exception in `error`; the worker keeps serving.
- **A process worker writes frames to descriptor 3**, so what PHP or a library prints goes to the caller's STDOUT and STDERR and never into the frame pipe.
- **A dead worker process** settles everything it owes as failed (`worker died`), is logged once, and the next `prepare()` starts a new process. The painter is not re-prepared silently: its memory went with the worker.[^design]

# Measured

On `fnk` (Pi 5), Blend2D at 640 × 360 with 500 rectangles: hand-over 0.055 ms on the thread route and 0.333 ms on the process route, against paints of 1.144 ms and 1.704 ms.[^completion]

[^design]: Painting routing design
[^selector]: PaintingRouteSelector
[^router]: PaintingRouter
[^completion]: Painting completion
