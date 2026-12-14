---
type: Module
title: Menus
description: Menu bars written in config or code, the default bar, aliases, the four layers that pick a window's bar, macOS and Linux bar handling, and the mail a chosen item posts.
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

[^coordinator]: MenuCoordinator
[^config]: ui-toolkits config
[^kind]: StandardKind
[^design]: Toolkits design, slice 2
