---
type: Module
title: Windowing bridge
description: WindowingEngine, the bridge repository and WindowingLibraryConnectionBridge — one online mark and one loop resource per library for the process, commit turns, and the poller and sleepers that put a library on the event loop.
resource: src/Surface/Windowing/WindowingLibraryConnectionBridge.php
tags: [windowing, bridge, event-loop, loop-resource]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-12T05:00:53Z }
sources:
  - id: engine
    resource: src/Surface/Windowing/WindowingEngine.php
    title: WindowingEngine
  - id: repository
    resource: src/Surface/Windowing/WindowBridgeRepository.php
    title: WindowBridgeRepository
  - id: bridge
    resource: src/Surface/Windowing/WindowingLibraryConnectionBridge.php
    title: WindowingLibraryConnectionBridge
  - id: contract
    resource: src/Surface/Contracts/Windowing/WindowBridge.php
    title: WindowBridge contract
  - id: resources
    resource: src/Surface/Windowing/LibrarySleeper.php
    title: LibraryPoller, LibrarySleeper, ThreadWokenSleeper, WakeThread
---

# WindowingEngine

A static front over the container, made once by `WindowingServiceProvider` with `WindowingEngine::make($app)`. It is how code with no container at hand reaches a bridge.[^engine]

| Call | Does |
|---|---|
| `bridge(?string $name)` | the bridge registered as `window-bridge:<name>`; null when there is none, false when the engine was never made |
| `addToEventLoop(?string $name)` | adds `factoryResource($loop->descriptor())` to the loop as `windowing:<bridge class>`; a `LoopResourceException` is logged and answers false |
| `removeFromEventLoop(?string $name)` | `forget()`s that resource and has the bridge drop it |

`WindowBridgeRepository::bridge(null)` falls back to `windowing.default`.[^repository]

# WindowBridge

`bringOnline()`, `takeOffline()`, `getEngine()` (the registered name), `window($name)`, `commit($wait)`, `afterCommit()`, `factoryResource()`, `forgetResource()`.[^contract]

# WindowingLibraryConnectionBridge

The base a library's package extends. It writes `wireAPILibrary()`, `factoryWindow($name)` and `commitLibrary($wait)`.[^bridge]

- **Online once per process.** A library is started once, so the online mark is kept per bridge class in a static map; every bridge object of one class answers from it.
- **One loop resource per library.** Asked again with the same descriptor, `factoryResource()` hands back the same resource; a different descriptor releases the old one first.
- **Windows by name.** `window($name)` makes a window on first ask and keeps it. `closeWindows()` closes every staged or open one.
- **A commit turn.** `commit($wait)`: the library handles its events (waiting up to `$wait`), each `Window` is `refresh()`ed, then each `afterCommit` callback runs. A Kit's settle is one of those callbacks.
- **Refusals are logged**, through `logFailure()`, as warnings on the app's log.

# Loop resources

| Resource | When |
|---|---|
| `LibraryPoller` | the default: the loop waits and the library is polled each turn |
| a `LibrarySleeper` subclass | the library waits inside its own call and can end that wait when the loop's descriptor turns readable; the bridge overrides `makeResource()` and calls `requireDescriptor()` |
| `ThreadWokenSleeper` | the library cannot watch a descriptor but can be woken from any thread: a `WakeThread` on ext-parallel watches the descriptor and calls the library's wake. Chosen by `threadWokenResource()` when the loop gives a descriptor and threads are supported, else the poller |

A sleeper lets go of its watch before its library goes offline (`releaseSleeper()`).[^resources]

[^engine]: WindowingEngine
[^repository]: WindowBridgeRepository
[^bridge]: WindowingLibraryConnectionBridge
[^contract]: WindowBridge contract
[^resources]: LibraryPoller, LibrarySleeper, ThreadWokenSleeper, WakeThread
