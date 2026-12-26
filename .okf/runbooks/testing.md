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

Topside keeps no `vendor/` of its own. Its suite runs on an application's install, `apps/topside-dev`, whose `vendor/venusian/topside` is a link to this repo. Through the ZTS PHP (`zhp` on the Mac), one file per command, from `apps/topside-dev`:

```
zhp vendor/bin/pest -c ../../venusian/topside/phpunit.xml --test-directory=../../venusian/topside/tests ../../venusian/topside/tests/Unit/Toolkits/CanvasTest.php
```

- Pest takes its root from the autoloader it started on, so `--test-directory` is what makes it load topside's `tests/Pest.php`.
- `phpunit.xml` boots `tests/autoload.php`: the install's Composer autoloader with `Venusian\Topside\Tests\` added. It puts the install's vendor folder in `TOPSIDE_TEST_VENDOR`, which a child script, a painting thread and a worker process the suite starts all read, so each boots from the same file. `testAutoload()` in `tests/Pest.php` is its path, and is what a test hands a `PaintingRouter` or a worker.
- The three route files in `tests/Unit/Painting/Routing/` start `route-scenario.php` as a child process this way. On 2026-12-17 they passed on `topside-dev`: inline 5, thread 7, process 7.

On the Mac a hook allows one test file per command and at least 10 seconds between runs.[^agents]

# CI

`.github/workflows/tests.yml` runs one job per system, with every PHP of that system inside it. Nothing is compiled: a job installs PHP and the suite's extensions, lets Composer resolve, and runs Pest.

| Jobs | Where | PHPs |
|---|---|---|
| Sequoia | the runner `RUNNER_MACOS_15` names, else GitHub's `macos-15` | 8.4, 8.5, 8.6, each NTS and ZTS |
| Tahoe, Golden Gate | `RUNNER_MACOS_26`, `RUNNER_MACOS_27`; Golden Gate runs only where its variable names a runner | one ZTS PHP each |
| Trixie, Noble, Resolute, each on x86, Arm64 and 32 | GitHub's Linux runners, in the release's own container | the ZTS PHPs of the php-io-extensions apt repository, and the release's own or packages.sury.org's |

- The job scripts are `.github/scripts/cells.sh` (macOS) and `linux-cells.sh`. `bash .github/scripts/cells.sh "8.4:nts 8.4:zts"` runs the same thing by hand; it works in a copy, so no `vendor/` or `composer.lock` is left here.
- **ext-posi** is required of the suite (`require-dev`): it holds and reads the memory a display, a painter and a muxer are given. It comes from the tap or the apt repository. Without it 35 tests cannot run.
- **ext-parallel** goes on every ZTS PHP, and a ZTS cell that cannot run a thread fails before the suite starts. The seven tests of the thread route skip on an NTS PHP, which has no threads.
- **The PHP floor** in `composer.json` is enforced by Composer itself, which resolves once per PHP series.
- **A commit is tested once.** A push to `main` reuses the development branch's successful run for the same commit. A `v*` tag runs `split.yml`, which calls `tests.yml`; that call reuses the commit's successful run on the development branch or `main`, and runs the suite when there is none. The `Result` job is the one verdict `split.yml` waits for.
- A self-hosted runner serves one GitHub organization, so the runners and the three variables are this organization's own.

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
