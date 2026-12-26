---
type: Module
title: Scrolling
description: TKScrollBar, a scroll bar on its own with a value, a maximum and a page, which posts what a person does to it, and TKScrollView, which reports where it is scrolled to and is scrolled from code without mail.
resource: src/Surface/Toolkits/UI/TKScrollBar.php
tags: [toolkits, scroll-bar, scroll-view, offset, mail]
status: draft
generated: { by: claude/opus-5.6, at: 2026-12-26T00:00:00Z }
sources:
  - id: bar
    resource: src/Surface/Toolkits/UI/TKScrollBar.php
    title: TKScrollBar base class
  - id: view
    resource: src/Surface/Toolkits/UI/TKScrollView.php
    title: TKScrollView base class
  - id: position
    resource: src/Surface/Toolkits/UI/ScrollPosition.php
    title: ScrollPosition
  - id: element
    resource: src/Surface/Toolkits/Views/Elements/ScrollBar.php
    title: ScrollBar element
  - id: tests
    resource: tests/Unit/Toolkits/
    title: ScrollBarTest, ScrollToTest
---

# A scroll bar on its own

```
<Row fill>
    <Canvas :surface="$surface" fill />
    <ScrollBar :maximum="$rows - $seen" :page="$seen" :value="$first" @change="scrolled" />
</Row>
```

For something that scrolls what it draws itself, a canvas for one. It counts in whatever unit the view does: rows, lines or points, and does not round.[^bar]

| | |
|---|---|
| `value` | where it stands, from 0 to the maximum |
| `maximum` | the greatest value: the length of the content less what is seen of it |
| `page` | how much is seen at once. The thumb is `page / (maximum + page)` of the track, and a click in the track moves by a page. With a page of 0 such a click does nothing |
| `horizontal` | which way it runs; another way is another bar |

- `@change` gets the value, as `ScrollBarMoved`. Of several moves waiting only the last is posted.
- What PHP sets posts nothing. A maximum that shrinks below the value brings the value down with it, and that posts nothing either.
- With a maximum of 0 the library's bar is disabled, and `isEnabled()` still answers what PHP asked for.
- When the maximum changes, the element gives the view's value again, so a bar brought down by a shorter content goes back when the content does.[^element]
- Whether a click in the track pages or jumps is the library's to say, and its own bar's look is what is shown.

A package writes `applyValue()` and `applyRange()`, reads `proportion()` and `scrolls()`, and reports with `moved()` and `paged()`. A toolkit that registers no scroll bar refuses it as it does any primitive: logged once, and left out of the view.

# A scroll view

`TKScrollView` reports where it is scrolled to and how much is seen with `ScrollViewMoved`, in whole points from the content's upper-left corner. `<ScrollView>` has `@scroll` (x, y, width, height) and `@resized` (width, height).

`scrollTo($x, $y)` scrolls it from code:[^view]

- As near as the content reaches. An axis the view does not scroll stays, and a negative number is 0.
- It posts nothing, unless the size of what is seen changed meanwhile, which is the layout's news.
- Asked for in the turn the content is built or grows, before it is laid out, it stops short and is tried once more as the window settles. A person scrolling, or another `scrollTo()`, ends that.
- A package takes it up with `applyOffset()`, which answers the offset it came to. By default it answers null: the call is refused, logged once for each view.

## From a view

A view keeps no primitives, so it keeps a `Surface\Toolkits\UI\ScrollPosition` and binds it with `:position`, as it does a canvas's focus.[^position] `scrollTo()` scrolls the view, or does once there is one; `offset()` answers where it is.

Two scroll views that follow each other:

```
<ScrollView :position="$left" @scroll="leftScrolled">…</ScrollView>
<ScrollView :position="$right" @scroll="rightScrolled">…</ScrollView>
```

```php
public function leftScrolled(int $x, int $y): void { $this->right->scrollTo($x, $y); }
public function rightScrolled(int $x, int $y): void { $this->left->scrollTo($x, $y); }
```

Each moves only the other, quietly, so there is no loop. It is a handle and not an attribute because the person moves the view too: an attribute would hand an old offset back and pull the view away from them.

`LazyColumn` takes no `:position`: it builds its rows from the mail its scrolling posts, and scrolling from code posts none.

# Each toolkit

| Toolkit | Scroll bar | `scrollTo()` |
|---|---|---|
| AppKit | yes | yes |
| GTK, Qt, Raven | not registered | refused and logged |

[^bar]: TKScrollBar base class
[^view]: TKScrollView base class
[^position]: ScrollPosition
[^element]: ScrollBar element
[^tests]: ScrollBarTest, ScrollToTest
