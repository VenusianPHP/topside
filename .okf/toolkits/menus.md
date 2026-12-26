---
type: Module
title: Menus
description: Menu bars written in config or code, the default bar, aliases, the four layers that pick a window's bar, macOS and Linux bar handling, the mail a chosen item posts, and a context menu opened at a point of a primitive.
resource: src/Surface/Toolkits/Menus/MenuCoordinator.php
tags: [toolkits, menus, config, mail]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-12T05:00:53Z }
sources:
  - id: coordinator
    resource: src/Surface/Toolkits/Menus/MenuCoordinator.php
    title: MenuCoordinator
  - id: config
    resource: config/ui-toolkits.php
    title: ui-toolkits config
  - id: kind
    resource: src/Surface/Contracts/Toolkits/Menus/StandardKind.php
    title: StandardKind
  - id: design
    resource: designs/toolkits.md
    title: Toolkits design, slice 2
---

# Writing a bar

| Builder | Makes |
|---|---|
| `MenuBar::make(Menu ...)` | a bar |
| `Menu::make($title, ...)`, `Menu::application(...)` | a menu; the application menu |
| `Item::make($label, $id)->shortcut('Primary+O')` | an item that posts mail |
| `Toggle::make($label, $id, $checked)`, `Choice::make($id, $options, $selected)` | stateful items |
| `About::panel(name:, version:)` | shows the toolkit's about panel |
| `StandardItem::quit()`, `::hide()`, `::undo()`, …, `StandardItem::editMenu()` | items the toolkit knows by `StandardKind` |
| `Separator::make()` | a line |

A menu in config holds no closures, since a closure cannot be cached. `Primary` (also written `Cmd`, `Meta`, `Super`) is the platform's main modifier, which each package maps to its library. Only Quit has a default shortcut (`StandardKind::defaultShortcut()`: `Primary+Q`); the Edit items post mail and do not perform the native action, so they take no default key from text fields.[^kind][^config]

# Config

`ui-toolkits.menus.default` is the bar for `main`, inherited by other windows; null for none. The package's default is an application menu (About with `APP_NAME` and `APP_VERSION`, a separator, Hide, Quit) and the standard Edit menu. `ui-toolkits.menus.aliases` holds named bars a window swaps to with `$kit->setMenu('alias')`.[^config][^design]

# Which bar a window shows

`MenuCoordinator` (one per toolkit bridge) resolves a window's bar in four layers: window, then route (`->menu()` on a route), then page (`Navigator::setPageMenu()`), then view (`Component::menu()`). On macOS the bar follows the focused window, falling back to the default when none is focused; on Linux each window has its own bar.[^coordinator]

# What a chosen item posts

| Item | Mail |
|---|---|
| `Item`, a `StandardItem` other than Quit | `MenuItemClicked(window, id)` |
| `About` | shows the about panel, then `MenuItemClicked` |
| Quit | `QuitRequested(window)` — stops the loop, see [kernel](/core/kernel.md) |
| `Toggle` | `MenuItemToggled(window, id, checked)` |
| `Choice` | `MenuOptionChosen(window, id, value)` |

A disabled item posts nothing.[^coordinator]

# A context menu

A view opens a menu at a point of one of its primitives, in points from the primitive's upper-left corner:

```php
public function pressed(float $x, float $y, PointerButton $button, int $clicks, Modifiers $modifiers): void
{
    if ($button === PointerButton::RIGHT) {
        $this->contextMenu(
            Menu::make('Row', Item::make('Open', 'row.open'), MenuToggle::make('Marked', 'row.marked', $this->marked)),
            'stage', $x, $y,
            fn (ContextMenuClosed $closed) => $this->answered($closed),
        );
    }
}
```

- The name is the primitive's, or the end of its path when others in the window share it: `left.stage`. One that finds none, or several, throws `ViewException`. Code with a Kit and a primitive calls `$kit->contextMenu($primitive, $menu, $x, $y, $answered)`.
- The `Menu`'s own title is not shown. In a Sharp view, import `Toggle` and `Separator` of `Menus` under another name, since the elements of those names are imported already.
- **A chosen item posts the mail in the table above.** `ContextMenuClosed` (window, path, uuid, id, value) follows, as mail and to the closure, which is optional. Its id is null when nothing was chosen. Its value is a toggle's new state or the option chosen. It is not `MenuMail`. As with a dialog's, a view that changes in the closure calls `refresh()`.
- **State is the view's.** The menu is not kept: the next one is built from what the view knows.
- **One is open at a time**, over all windows of a toolkit. Asking for another closes the first, which is answered with nothing chosen.
- **The primitive removed, or its window closed,** closes the menu, and nothing is posted or called.
- **A shortcut is only shown.** Its key does nothing while the menu is closed; the menu bar is what answers keys.
- A menu with nothing to show, and a toolkit with no context menu, are logged once and answered with nothing chosen.
- A library follows the pointer while its menu is open, so the release of the press that opened it may never reach a [canvas](/toolkits/canvas.md). The canvas lets go of the button, with its mail, before the menu is answered.

A package takes it up with `ToolkitAPI::showContextMenu()` and `closeContextMenu()`. AppKit has.

[^coordinator]: MenuCoordinator
[^config]: ui-toolkits config
[^kind]: StandardKind
[^design]: Toolkits design, slice 2
