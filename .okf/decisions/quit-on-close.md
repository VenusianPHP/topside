---
type: Decision
title: Closing the main window quits, opt-out by config
description: Quit and Cmd+Q post QuitRequested, which stops the loop; closing main does the same unless ui-toolkits.window.quit_on_close is false; an app hooks in by listening, and a posted quit cannot be vetoed.
tags: [decisions, core, toolkits, quit, config]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-12T05:00:53Z }
sources:
  - id: signals
    resource: src/Surface/Core/Bootstrap/LoadSignals.php
    title: LoadSignals
  - id: breaker
    resource: src/Surface/Core/Bootstrap/LoadEventLoopBreaker.php
    title: LoadEventLoopBreaker
  - id: config
    resource: config/ui-toolkits.php
    title: ui-toolkits config
---

# Decision

Made 2026-12-11.

- **Quit item and Cmd+Q are one path.** Cmd+Q is Quit's default shortcut; choosing it posts `QuitRequested`, and `LoadEventLoopBreaker` stops the loop with 0.[^breaker]
- **Closing `main` quits by default.** `ui-toolkits.window.quit_on_close` is `true`; `LoadSignals` turns `WindowClosed` for `main` into `QuitRequested`. Set it false for an app that lives on without its window (a menu-bar app, or one that reopens it); it then ends on Quit alone.[^signals][^config]
- **An app hooks in by listening**, with nothing from topside: `WindowCloseRequested` (with `$kit->confirmClose()` the window stays open until the app closes it — where an unsaved-changes alert goes), `WindowClosed`, `QuitRequested`.
- **A posted quit is unconditional.** Listeners run before the loop stops but cannot stop it. A vetoable quit would be a separate opt-out.

# Why a config key

The common case is that closing the only window ends the app, so it is on without code; the exception is one line in a published config, not a kernel subclass.

[^signals]: LoadSignals
[^breaker]: LoadEventLoopBreaker
[^config]: ui-toolkits config
