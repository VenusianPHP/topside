---
type: Decision
title: One Navigator for the app, a WindowNavigation per window
description: The Navigator is one app-level singleton that takes an optional window name, defaulting to the window whose route is opening, else main; each window's history and view live in its own WindowNavigation.
tags: [decisions, toolkits, navigation, windows]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-12T05:00:53Z }
sources:
  - id: navigator
    resource: src/Surface/Toolkits/Navigation/Navigator.php
    title: Navigator
  - id: commit
    resource: d00494e
    title: "Core: a windowed MVC application runs from its kernel, with one Navigator for every window"
---

# Decision

Made 2026-12-11, implemented in `d00494e`.[^commit]

- `Navigator` is a container singleton; the shell attaches each window's Kit to it.
- Its calls take `?string $window`. With none: the window whose route is opening right now (tracked as a stack, so nested opens resolve), otherwise `main`.
- A window's state (Kit, history, mounted view) is a `WindowNavigation`, dropped when the window closes.
- A component's `$this->navigator()` is its own `WindowNavigation`, so a click navigates the window it is in.[^navigator]

# Why

A navigator bound to one Kit and kept on the shell sends window B's clicks to window A's view as soon as there are two windows. A plain "assume `main`" default has the same fault for `View::render()` in a second window's controller. Every piece of mail already names its window, so a lookup by name serves listeners, and the "opening" default serves controllers and middleware, which never name one.

# Consequences

- `View::render($view, $props)` needs no window argument in a controller or middleware.
- A menu listener navigates with `$navigator->go('/settings', window: $mail->window())`.
- Widget mail reaches its view with `mountedView($mail->window())?->dispatch($mail)`; late mail for a closed window is dropped.

[^navigator]: Navigator
[^commit]: "Core: a windowed MVC application runs from its kernel, with one Navigator for every window"
