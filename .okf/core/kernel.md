---
type: Module
title: WindowedMVCApplication
description: The kernel a windowed app's MainApplication extends — its four bootstrappers, the run from startup() through the loop to shutdown(), and how quit and widget mail are wired.
resource: src/Surface/Core/Kernels/WindowedMVCApplication.php
tags: [core, kernel, bootstrappers, lifecycle]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-12T05:00:53Z }
sources:
  - id: kernel
    resource: src/Surface/Core/Kernels/WindowedMVCApplication.php
    title: WindowedMVCApplication
  - id: voyager-kernel
    resource: ../framework/src/Voyager/Core/ApplicationKernel.php
    title: Voyager ApplicationKernel
  - id: bootstrap
    resource: src/Surface/Core/Bootstrap/
    title: Topside bootstrappers
  - id: topside-dev
    resource: ../../apps/topside-dev/
    title: topside-dev, the app that runs it
---

# Overview

`Surface\Core\Kernels\WindowedMVCApplication` replaces Voyager's `ApplicationKernel` in a VenusianPHP app's `MainApplication`. It is the toolkit flavour of a topside kernel: it opens the primary window on the configured UI toolkit, navigates it to the first route, and closes everything when the loop ends.[^kernel]

# Bootstrappers

After Voyager's seven (environment, configuration, mail to signals, exceptions, register and boot providers, database) and before the app's own `$app_bootstrappers`:[^kernel][^voyager-kernel]

| Bootstrapper | Does |
|---|---|
| `LoadEventLoopBreaker` | listens for `Toolkits\Mail\QuitRequested` and stops the loop with 0 |
| `LoadSignals` | `WindowClosed` for `main` dispatches `QuitRequested` unless `ui-toolkits.window.quit_on_close` is false; every `PrimitiveMail` goes to `Navigator::mountedView($mail->window())?->dispatch()` |
| `ConnectWindowingBridge` | makes the `ApplicationShell`; refuses one that is not a `WindowedShell`. Making a `ToolkitShell` brings its library online |
| `LoadNavigationService` | requires the app's `routes/navigation.php` when present, then makes the one `Navigator` |

Each implements `Surface\Contracts\Core\Bootstrap\TopsideBootstrapper`.[^bootstrap]

# The run

Voyager's `run()`: `startup()`, `activate()`, `$loop->run()`, and `shutdown()` in a `finally`, so it runs however the loop ends.[^voyager-kernel]

| Hook | In this kernel |
|---|---|
| `startup()` | empty, for the app to override: the bridge is online, so a splash window, shader compile or data fetch goes here |
| `activate()` | for a `ToolkitShell`: `open()` the shell, then `Navigator::go(ui-toolkits.starting_route, window: 'main')` |
| `shutdown()` | `releaseVisualOutputs()`: `WindowedShell::close()` |

What `open()` and `close()` do is on [shells](/core/shells.md).

# Ending the app

- **Quit item and Cmd+Q** post `QuitRequested` through the toolkit mailbox; `LoadEventLoopBreaker` stops the loop.
- **Closing `main`** posts `WindowClosed`; with `quit_on_close` on (the default) `LoadSignals` turns it into `QuitRequested`. The app's own `WindowClosed` listeners run first. See [the quit decision](/decisions/quit-on-close.md).
- **A signal** (Ctrl+C) stops the loop through Voyager's stop-signal handling.

# Examples

`apps/topside-dev`: `App\MainApplication extends WindowedMVCApplication`, `AppShellServiceProvider` binds `ApplicationShell` to `ToolkitShell` when `main.presentation.mode` is `toolkit`, and `routes/navigation.php` maps `/` to `HelloWorldController@index`. Run it with `zhp main` (ZTS PHP with the toolkit extensions and ext-kqueue).[^topside-dev]

[^kernel]: WindowedMVCApplication
[^voyager-kernel]: Voyager ApplicationKernel
[^bootstrap]: Topside bootstrappers
[^topside-dev]: topside-dev, the app that runs it
