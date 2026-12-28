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

A primitive, the Kit or the menu coordinator posts to the toolkit mailbox. Each settle the mailbox posts to the loop, and the loop's `signal` mail handler dispatches each piece through `signals` under its class and each interface it implements. In a kernel-run app, `LoadSignals` sends every `PrimitiveMail` to the handler of the view on screen in that window, which hands on what is a [dialog's](/toolkits/dialogs-and-clipboard.md). Everything else is for the app to listen for.[^signals]

# The mail

| Namespace `Surface\Contracts\Toolkits\Mail\…` | Mail |
|---|---|
| `Views\` (all `PrimitiveMail`: window, path, uuid, and what changed) | `ButtonClicked`, `PrimitiveClicked`, `TextChanged`, `TextSubmitted`, `Toggled`, `ValueChanged`, `SelectionChanged`, `DateChanged`, `SplitMoved`, `TabSelected`, `TabCloseRequested`, `TabsReordered`, `RowSelected`, `NodeSelected`, `ItemActivated`, `ScrollViewMoved`, `ScrollBarMoved`, `WebViewLoaded`, `WebViewFailed`, `VideoPlaying`, `VideoPaused`, `VideoEnded`, `VideoFailed`, `AudioPlaying`, `AudioPaused`, `AudioEnded`, `AudioFailed`, `CanvasAttached`, `CanvasResized`, `CanvasPressed`, `CanvasReleased`, `CanvasMoved`, `CanvasEntered`, `CanvasLeft`, `CanvasScrolled`, `CanvasFocused`, `CanvasBlurred`, `CanvasKeyPressed`, `CanvasKeyReleased`, `CanvasTextEntered`, `CanvasCommanded`, `FileDragEntered`, `FileDragMoved`, `FileDragLeft`, `FilesDropped` |
| `Windows\` | `WindowFocused`, `WindowFocusLost`, `WindowResized` (points), `WindowMoved` (the upper-left corner of its frame, in points from the main display's), `WindowAppearanceChanged` (light or dark, [as it is drawn](/toolkits/kit.md)), `WindowCloseRequested`, and a [dialog's](/toolkits/dialogs-and-clipboard.md) `OpenAnswered`, `SaveAnswered`, `AlertAnswered`, `DialogAnswered` |
| top level | `WindowClosed`, `QuitRequested` |
| `Menus\` (`MenuMail`) | `MenuItemClicked`, `MenuItemToggled`, `MenuOptionChosen`, from the menu bar and from a [context menu](/toolkits/menus.md) |
| `Menus\` | `ContextMenuClosed`, after the mail of the item chosen, or with a null id |

[^mail]

# A pointer on a canvas

`CanvasPressed` to `CanvasScrolled` are posted by a [canvas](/toolkits/canvas.md) for the events it listens for. Positions are in points from the canvas's upper-left corner, and each carries the `Modifiers` held. `CanvasPressed` and `CanvasReleased` have the `PointerButton` and the click count, `CanvasMoved` the buttons held, `CanvasScrolled` its distance and whether it is in points. They are the canvas's own: the window's `PointerMoved` and its siblings are [input mail](/input/input.md), in the window's points, and a watched window posts both.

A move replaces only a waiting move with none of the canvas's other pointer events between them, so the order is what happened.

# The keyboard on a canvas

`CanvasFocused` to `CanvasCommanded` are posted by a [canvas](/toolkits/canvas.md) that takes the keyboard focus. `CanvasKeyPressed` has the `Key`, the `Modifiers` and whether it is a repeat, `CanvasKeyReleased` the first two, `CanvasTextEntered` the text, `CanvasCommanded` a `TextCommand` and a `TextMotion` or null. The window's `KeyPressed`, `KeyReleased` and `TextEntered` are [input mail](/input/input.md) and stay as they are.

# Scrolling

`ScrollViewMoved` has how far across and down a scroll view is scrolled and the width and height of what is seen, in points. `ScrollBarMoved` has the value of a [scroll bar](/toolkits/scrolling.md) in its view's own unit; it is not `ValueChanged`, which says a setting was chosen. Of either only the latest waiting is delivered. A scroll view scrolled from code posts only when the size of what is seen changed with it.

# Tabs

`TabCloseRequested` says a tab's close control was pressed, and removes nothing. `TabsReordered` has every tab's key in the order they are in after a drag. Both, and `TabSelected`, name a [managed tab](/toolkits/tabs.md) by the key its view gave it, since an index is out of date once a tab has gone in the same turn. `TabSelected`'s key is null in a tab view with titles.

# Files dropped from another application

A primitive told to `acceptFiles()` posts what a drag of files does on it, in points from its upper-left corner. None accepts until asked.

- `FileDragEntered` and `FileDragMoved` have the position and how many files and folders the drag carries, null when the library tells only as they are dropped. `FileDragLeft` says it went off, or ended with nothing dropped.
- `FilesDropped` has the paths, in the order the system gave them. It ends the drag: no `FileDragLeft` follows. Its `$path` is the primitive's; the files are `$paths`.
- **The innermost primitive under the pointer that takes files gets the drag.** One that does not accept, or is disabled or hidden, is passed over for what is around it.
- **A window accepts through the column that fills it**, so there is no window mail for it: `<Column fill @drop>` as a view's root, or `$kit->content()->acceptFiles()`, whose mail has the path `root`.
- A drag the program ended by disabling, hiding or removing the primitive, or having it accept no more, posts nothing.
- Only the latest of a run of moves is delivered. Text, pictures and files that are only promised are not reported.

A package takes it up with `ToolkitAPI::watchFileDrops()`, which does nothing by default: until it does, its primitives get no drop. The library's question whether a drop would be taken is answered at once from `TKPrimitive::takesFiles()`, never by a view. AppKit has taken it up.

# Only what a person does is mail

GTK and Qt raise the same signal for a value the program sets as for one a person changes. Two rules in the base classes keep a page from hearing its own changes:[^widgets]

- **Quiet while PHP changes the widget:** `TKPrimitive::quietly()` runs `bootstrapNative()` and every `apply…()`; mail posted inside it is dropped. Web views and media widgets are not quieted when they load, play, pause or seek, since their notices are the answers.
- **No change, no mail:** an event carrying the value the primitive already holds posts nothing.

One exception: a canvas posts every change of its keyboard focus, whoever made it. A view draws by it, and the toolkit moves the focus as often as a person does.

A window's opening size is not a resize, and a container watches clicks only while it has a `click` handler.

[^mail]: Mail classes
[^signals]: LoadSignals
[^widgets]: Toolkits widgets design
