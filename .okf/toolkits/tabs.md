---
type: Module
title: Tabs
description: TKTabView with a list of titles, and one that manages its tabs, which are opened and closed at any place, ask before they close, carry a mark and are dragged into another order, with every other page left alone.
resource: src/Surface/Toolkits/UI/TKTabView.php
tags: [toolkits, tabs, pages, reorder, mail]
status: draft
generated: { by: claude/opus-5.6, at: 2026-12-26T00:00:00Z }
sources:
  - id: base
    resource: src/Surface/Toolkits/UI/TKTabView.php
    title: TKTabView base class
  - id: tab
    resource: src/Surface/Contracts/Toolkits/UI/Tab.php
    title: Tab
  - id: elements
    resource: src/Surface/Toolkits/Views/Elements/
    title: TabView and Tab elements
  - id: tests
    resource: tests/Unit/Toolkits/TabsTest.php
    title: TabsTest
---

# Two kinds

| | With titles | Managed |
|---|---|---|
| In Sharp | `<TabView :titles="[…]">` around any children | `<TabView>` around `<Tab>` elements, or with `@close` or `@reorder` |
| From code | `tabView($name, $titles, $selected)` | `tabView($name, managed: true)` |
| A page's title | the entry at its place in the list | its `Tab`, which stays with it |
| For | a fixed set of pages | documents that come and go |

A tab view is made as one or the other and stays so.

# Managed tabs in a view

```
<TabView fill :selected="$at" @change="chosen" @close="close" @reorder="reorder">
    @foreach ($open as $id => $page)
    <Tab :key="$id" :title="$page->title" :changed="$page->changed" :closable="$page->closable">
        …
    </Tab>
    @endforeach
</TabView>
```

| Event | Mail | Handler gets |
|---|---|---|
| `change` | `TabSelected` | the index, then the tab's key |
| `close` | `TabCloseRequested` | the tab's key |
| `reorder` | `TabsReordered` | every key, in the new order |

- **A `<Tab>` needs a `:key`.** Its page is that key's for as long as a render has it: other tabs opened, closed, selected or moved do not touch it.[^elements] The page is a column, so the common attributes, `spacing` and the children are the page's.
- **Closing asks.** Nothing is removed until a render leaves the tab out. Without `@close` no tab has a control for it, and one with `:closable="false"` never has.
- **Reordering is done when the tab is let go**, and then posted. A view that keeps its old order gets it back with its next render.
- **`:selected` is an index into the order of the same render.** It is applied once the tabs are there, and only when it names another tab than the render before.
- **Give the tab view a size**, with `fill` or a least size: a managed one takes none from its pages.
- Titles beside tabs, a child that is no `<Tab>`, and a `<Tab>` with no key throw `ViewException`.

# From code

`insertTab($index, $name, $tab)` answers the empty page, `removeTab($index)`, `setTab($page, $tab)`, `tabs()`, `setClosable()`, `setReorderable()`.[^base] A page made with any other call, `$tabs->column('notes')`, gets a tab with its own name.

**What is on show stays on show** as others come and go, in both kinds, and `selected()` follows it. When it is removed, the page that takes its place is shown, or the last. None of this posts mail.

# Taking it up in a package

| Hook | Does |
|---|---|
| `applyTab($page, $tab)` | shows the tab as it is described, the mark included |
| `applyClosable($closable)` | gives the tabs a close control; its press is reported with `closePressed($page)` |
| `applyReorderable($reorderable)` | lets a person drag a tab; the place it is let go at is reported with `tabDropped($page, $index)` |

Each answers whether it did, and by default does not: the toolkit then shows the tabs with its own, by their titles, and what it lacks is logged once. A package reads `$managed` in `bootstrapNative()`, and `tabOf($page)`.

A page must be left where it is when only the order changes: a library that takes it out of its window to move it loses its focus.

| Toolkit | Managed tabs |
|---|---|
| AppKit | mark, close control, dragging |
| GTK, Qt, Raven | titles and selecting only |

Tests: `Unit/Toolkits/TabsTest`.[^tests]

[^base]: TKTabView base class
[^tab]: Tab
[^elements]: TabView and Tab elements
[^tests]: TabsTest
