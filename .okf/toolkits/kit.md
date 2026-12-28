---
type: Module
title: Kit and toolkit bridge
description: The toolkit bridge a library's package extends, the per-window Kit it makes for an open window, the settle turn, the mailbox, and the primitives a package registers.
resource: src/Surface/Toolkits/Kit.php
tags: [toolkits, kit, bridge, primitives, mailbox]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-12T05:00:53Z }
sources:
  - id: kit
    resource: src/Surface/Toolkits/Kit.php
    title: Kit
  - id: bridge
    resource: src/Surface/Toolkits/ToolkitLibraryConnectionBridge.php
    title: ToolkitLibraryConnectionBridge
  - id: mailbox
    resource: src/Surface/Toolkits/ToolkitMailbox.php
    title: ToolkitMailbox
  - id: primitive
    resource: src/Surface/Toolkits/UI/
    title: TKPrimitive, TKPrimitiveGroup
  - id: styling
    resource: designs/toolkits-styling.md
    title: Toolkits styling design
  - id: completion
    resource: designs/toolkits-completion.md
    title: Toolkits completion
---

# The toolkit bridge

`ToolkitLibraryConnectionBridge` (`ToolkitBridge` contract) is a library package's toolkit side, registered as `toolkit-bridge:<name>`. `ToolkitBridgeRepository::forWindow($window)` finds it by `$window->toolkit()`. Its window bridge implements the marker `ToolkitWindowFactory`, which `ToolkitShell` requires.[^bridge]

- `api()`: the package's `ToolkitAPI`, which holds the calls every widget shares (styling, click watching, [files dropped](/toolkits/mail.md), transitions, the about panel, links).
- `registerPrimitive(contract, class)` / `primitiveFor(contract)`: which class builds each `Surface\Contracts\Toolkits\UI\TK*` contract.
- `kit($window)`: the window's one `Kit`, kept in a `WeakMap`. Refused (logged, null) unless the window is `HYBRID` and belongs to this toolkit.
- `mailbox()`, `menuCoordinator()`, `clipboard()`, `trash()`.
- `logFailure()`, and `logFailureOnce()` for what the toolkit cannot do, however often it is asked.

# The Kit

One per open window. Made, it hooks the window:[^kit]

| Hook | Does |
|---|---|
| bridge `afterCommit` | `settle()` each commit turn |
| `beforeClose` | detach: unmount content, leave the menu coordinator |
| `onFocusChanged` | menu focus swap, the `onFocusLost()` callbacks when it is lost, then `WindowFocused` / `WindowFocusLost` mail |
| `onResized` | `WindowResized` mail, latest only for each window |
| `onMoved` | `WindowMoved` mail, latest only for each window |
| `onCloseRequested` | `WindowCloseRequested` mail, then close unless `confirmClose()` is on |

It also offers `setMenu()`, `setTitle()`, `browse($url)`, [`openFile()`, `saveFile()`, `alert()`, `presentDialog()`, `clipboard()` and `trash()`](/toolkits/dialogs-and-clipboard.md), [`contextMenu()`](/toolkits/menus.md), `column()` for the root content, `onSettle()`/`forgetSettle()`, `onFocusLost()`/`forgetFocusLost()` (a canvas releases the keys held on it), and transition scheduling.

**`setAppearance(Appearance)`** draws the window, its widgets and the dialogs over it light, dark, or as the system is, while the application's other windows stay as they are. A view reaches it as `$this->window()->setAppearance()`; the primary window starts with [`ui-toolkits.window.appearance`](/core/shells.md). `appearance()` answers what the window has: `SYSTEM` until it is given another. The toolkit does it in `ToolkitAPI::applyAppearance()`, which answers false by default: that is logged once and the window stays as it was. What a canvas draws is the program's own.

**`shownAppearance()`** answers what the window is drawn as at this moment, `LIGHT` or `DARK`, also for one that is as the system is. When it changes, because the window was given another appearance or because the person changed the system's, `WindowAppearanceChanged(window, shown)` is posted, latest only for each window. A program that paints for itself picks its colours by the two. A toolkit takes it up with `ToolkitAPI::shownAppearance()`, null by default, and `watchAppearance()`, which does nothing by default. Without them the Kit goes by what the window was given and takes `SYSTEM` for light. The bridge has the Kit follow this as it makes it, and the watch ends as the window closes.

**`datePattern($fields)`** is the Unicode pattern the system's region settings write those fields of a date with, in their order and with its 12- or 24-hour clock: `yMMMdjm`, where `j` is the hour of that clock. `ToolkitAPI::datePattern()` answers null by default.

**`bringForward()`** puts the window in front of the application's others, with the keyboard, out of the Dock or the taskbar if it was put away. `ToolkitAPI::bringForward()` answers false by default, which is logged once.

**`settle()`** finishes due transitions, runs each settle callback (a canvas refreshes here), then `mailbox->flush()`.

# The mailbox

`ToolkitMailbox` collects mail. With a loop attached (`attachLoop()`, done by `ToolkitShell`), `flush()` posts it to the loop, where it is delivered as signals. With none, as in a sketch, `drain()` hands it over each tick. `postLatest($key, $mail)` keeps only the newest of a kind.[^mailbox]

# Primitives

`TKPrimitive` holds the state in PHP (name, path, uuid, visibility, enabled, style, whether it accepts files); a package's subclass writes `bootstrapNative()`, `destroyNative()`, `applyVisible()`, `applyEnabled()`, `native()`, `size()`. `TKPrimitiveGroup` builds children by contract: `column`, `row`, `label`, `button`, `checkbox`, `toggle`, [`radioGroup`](/toolkits/views-and-sharp.md), `dropdown`, `datepicker`, `slider`, `scrollView`, [`scrollBar`](/toolkits/scrolling.md), `spinner`, `separator`, `link`, `image`, `grid`, `flow`, `fixed`, `overlay`, `table`, `tree`, `video`, `audio`, `canvas`, `spacer`, and more. A contract the package did not register throws `UnregisteredPrimitiveException`; the mounter logs it once per toolkit and contract and calls the element's `failed` handler.[^primitive]

`quietly()` wraps `bootstrapNative()` and every `apply…()` call: mail posted while PHP changes a widget is dropped, so only what a person does is mail.

# Style

Common attributes on every element: `fill`, `align`, `minSize`, `maxSize`, `margin`, `padding`, `background`, `cornerRadius`, `border`, `clip`, `cursor`, `tooltip`, `appear`, `disappear`. Spacing is read in CSS order; a colour is `#RRGGBB`, `#RRGGBBAA` or a bound `Color`, and a bound null means none. Each package carries a parsed `Style` through `ToolkitAPI::applyStyle()`.[^styling]

# Status

The toolkit slice's four gates (templates compile, templates mount, each native widget reads back, the window reports) hold on AppKit, GTK, Qt and Raven as of 2026-12-11. `justify` is kept on the `Column` and `Row` elements and reaches no toolkit.[^completion]

[^kit]: Kit
[^bridge]: ToolkitLibraryConnectionBridge
[^mailbox]: ToolkitMailbox
[^primitive]: TKPrimitive, TKPrimitiveGroup
[^styling]: Toolkits styling design
[^completion]: Toolkits completion
