---
type: Module
title: Input
description: The Input front, the InputManager and its drivers, the keyboard, pointer and game controller sinks that keep state and post mail, which driver each device uses, and how input reaches the loop.
resource: src/Surface/Input/Input.php
tags: [input, keyboard, pointer, gamepad, manager, drivers]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-14T23:00:00Z }
sources:
  - id: front
    resource: src/Surface/Input/Input.php
    title: Input
  - id: contracts
    resource: src/Surface/Contracts/Input/
    title: Input contracts, enums and mail
  - id: sinks
    resource: src/Surface/Input/Keyboard.php
    title: Keyboard, Pointer and Gamepads
  - id: design
    resource: designs/input.md
    title: Input design
---

# Overview

`Surface\Input\Input` is a static front, made by `InputServiceProvider` as `Painting` is. Each device is read by a driver a library's `jovian/topside-*` package adds to `InputManager` with `extend()`. Topside holds no driver of its own.[^front][^design]

| Contract, in `Surface\Contracts\Input` | A driver implements it when its library |
|---|---|
| `WatchesKeyboards` | reports keys and text, for a window or for the machine |
| `WatchesPointers` | reports a mouse |
| `ReadsGamepads` | reads game controllers as state |
| `WakesOnDescriptors` | reads devices through descriptors, so the loop wakes it; `rescan()` every two seconds |

[^contracts]

# Which driver

`config/input.php` has `keyboard.default`, `pointer.default` and `gamepads.default`. Null carries on: a window's keys and pointer to the library that made the window, game controllers to the library of the application's output (`ConnectInputDevices` passes the shell's `library()` to `Input::open()`).[^front]

- A library that does not implement a device's contract is no driver for it: nothing is watched and nothing logged.
- A name no package registered is logged.
- A driver of another library than the window's reads the whole machine's device, so the window hears it only while focused.

# Sinks keep the state

Drivers translate and call a sink; they keep nothing and post nothing.[^sinks]

| Sink | Keeps | Posts |
|---|---|---|
| `Keyboard` | keys held | `KeyPressed` (a press of a held key repeats unless the library says), `KeyReleased` (only for a key seen going down), `TextEntered` |
| `Pointer` | position in points, buttons held, bounds from `confine()` | `PointerMoved`, `PointerPressed`, `PointerReleased`, `PointerScrolled` |
| `Gamepads` | each controller's last `GamepadSnapshot` | `GamepadConnected`, button and axis changes, `GamepadDisconnected` |

- A watched window lets go of what it held when it loses focus, and when it closes, whatever driver reads it.
- Control characters a library hands over as a key's text, a carriage return for Enter or a delete for Backspace, are no text.
- A modifier key's own modifier is on as it goes down and off as it comes up, whatever the library reported: libraries differ on whether they report the modifiers from before the key or after it.
- A press is a repeat only of a key seen going down. A device that reports only movement starts the pointer at the upper-left corner, and bounds that shrink move it inside them.
- A snapshot's axes are held to their ranges.
- Mail implements `InputMail`, is posted to the loop, and is dispatched through signals.
- Text entry is off until `Input::textEntry($window, true)`, and refused for a window holding a toolkit's widgets.

# On the loop

| Resource | When |
|---|---|
| `input:poll` (`InputPoller`) | the game controller driver is polled: read once each turn |

With no event loop, game controllers are not read and their driver is left unconnected. A waking driver's controllers are read as it connects.
| `input:wake` (`InputWaker`) and the `input:rescan` timer | a driver in use wakes on descriptors |

# In the kernels

`ConnectInputDevices` is the last bootstrapper of both kernels. `ActorStageShell` and `ToolkitShell` call `Input::watch()` on `main` once it is up. `TopsideApplicationKernel::shutdown()` calls `Input::close()` first.[^front]

[^front]: Input
[^contracts]: Input contracts, enums and mail
[^sinks]: Keyboard, Pointer and Gamepads
[^design]: Input design
