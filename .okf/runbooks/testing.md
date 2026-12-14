---
type: Runbook
title: Testing
description: Topside's Pest suite on fakes that open no window, the per-test application, the fixtures, how the jovian packages' window tests are limited, which machine runs what, and cleaning up after.
tags: [testing, pest, fixtures, linux]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-12T05:00:53Z }
sources:
  - id: pest
    resource: tests/Pest.php
    title: Pest bootstrap
  - id: fixtures
    resource: tests/Fixtures/
    title: Test fixtures
  - id: agents
    resource: AGENTS.md
    title: Project instructions
  - id: completion
    resource: designs/toolkits-completion.md
    title: Toolkits completion, how the gates are run
---

# Topside's own suite

`tests/Unit/<Component>/` per component; `tests/Feature/` is empty. No test in topside opens a window: every library is a fake.[^pest]

- **Each test gets its own app**: a `RenderedInstance` with a config `Repository` built from topside's own config files and a `RecordingLog` that keeps what it is told, so a test reads back the warning a refusal logged. `ui-toolkits.menus.default` is set to null; a test that wants a bar sets one.
- **After each test** the test window bridge and test painting bridge are reset, since a library is online for the whole process.
- **`testLoop()`** builds a real `EventLoop` on a stream-select waiter, for tests that wait on frames.

# Fixtures

| Folder | Stands in for |
|---|---|
| `Windowing/` | `TestWindowBridge` (registered name `test`), `TestWindow` |
| `Toolkits/` | `TestToolkitBridge`, `TestToolkitAPI` (records every call), `TestPrimitives`, `TestNativeMenuBar`, `FakeHybridWindow`, and `reference/`, a copy of Stargazer 0.11's templates |
| `Painting/` | `TestPaintingBridge`, `TestPainter`, the routing probe bridge and painter |
| `Drawing/` | command buffer fixtures |

[^fixtures]

# Running

Through the ZTS PHP (`zhp` on the Mac), one file per command:

```
zhp composer install
zhp vendor/bin/pest tests/Unit/Toolkits/CanvasTest.php
```

Then delete `vendor/` and `composer.lock`.[^agents] On the Mac a hook allows one test file per command and at least 10 seconds between runs.

# Window tests in the jovian packages

A package's feature test opens **at most one real window in the whole file**: one test opens it and asserts everything on it; refusals that open no window are separate tests. On the Mac, more than that needs the owner's go-ahead each time. Run only the feature's own file, once. A run installs through a throwaway `composer.run.json` with path repositories for topside and the framework, removed afterwards with its lock and `vendor/`.[^completion]

| Machine | Use |
|---|---|
| Mac (`zhp`) | AppKit, GTK, Qt, Raven, Core Graphics, Mindbrix |
| `gamingpc` | x86_64, X11; GTK 4.14, Qt 6.4 (the floor), Raven, the portable painters |
| `fnk` | Pi 5, Wayland (labwc); GTK 4.18, Qt 6.8; no Raven |

[^pest]: Pest bootstrap
[^fixtures]: Test fixtures
[^agents]: Project instructions
[^completion]: Toolkits completion, how the gates are run
