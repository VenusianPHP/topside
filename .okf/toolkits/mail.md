---
type: Module
title: Toolkit mail
description: Every piece of mail a toolkit posts — widget, window, dialog, menu and quit — how it reaches a view's handler or an app listener, and the rule that only what a person does is mail.
resource: src/Surface/Contracts/Toolkits/Mail/
tags: [toolkits, mail, signals, events]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-12T05:00:53Z }
sources:
  - id: mail
    resource: src/Surface/Contracts/Toolkits/Mail/
    title: Mail classes
  - id: signals
    resource: src/Surface/Core/Bootstrap/LoadSignals.php
    title: LoadSignals
  - id: widgets
    resource: designs/toolkits-widgets.md
    title: Toolkits widgets design
---

# How mail travels

A primitive, the Kit or the menu coordinator posts to the toolkit mailbox. Each settle the mailbox posts to the loop, and the loop's `signal` mail handler dispatches each piece through `signals` under its class and each interface it implements. In a kernel-run app, `LoadSignals` sends every `PrimitiveMail` to the handler of the view on screen in that window. Everything else is for the app to listen for.[^signals]

# The mail

| Namespace `Surface\Contracts\Toolkits\Mail\…` | Mail |
|---|---|
| `Views\` (all `PrimitiveMail`: window, path, uuid, and what changed) | `ButtonClicked`, `PrimitiveClicked`, `TextChanged`, `TextSubmitted`, `Toggled`, `ValueChanged`, `SelectionChanged`, `DateChanged`, `SplitMoved`, `TabSelected`, `RowSelected`, `NodeSelected`, `ItemActivated`, `ScrollViewMoved`, `WebViewLoaded`, `WebViewFailed`, `VideoPlaying`, `VideoPaused`, `VideoEnded`, `VideoFailed`, `AudioPlaying`, `AudioPaused`, `AudioEnded`, `AudioFailed`, `CanvasAttached`, `CanvasResized` |
| `Windows\` | `WindowFocused`, `WindowFocusLost`, `WindowResized` (points), `WindowCloseRequested`, `SaveAnswered`, `AlertAnswered` |
| top level | `WindowClosed`, `QuitRequested` |
| `Menus\` (`MenuMail`) | `MenuItemClicked`, `MenuItemToggled`, `MenuOptionChosen` |

[^mail]

# Only what a person does is mail

GTK and Qt raise the same signal for a value the program sets as for one a person changes. Two rules in the base classes keep a page from hearing its own changes:[^widgets]

- **Quiet while PHP changes the widget:** `TKPrimitive::quietly()` runs `bootstrapNative()` and every `apply…()`; mail posted inside it is dropped. Web views and media widgets are not quieted when they load, play, pause or seek, since their notices are the answers.
- **No change, no mail:** an event carrying the value the primitive already holds posts nothing.

A window's opening size is not a resize, and a container watches clicks only while it has a `click` handler.

[^mail]: Mail classes
[^signals]: LoadSignals
[^widgets]: Toolkits widgets design
