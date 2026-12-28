---
type: Module
title: Views and Sharp
description: The .sharp.php template language, what it compiles to, the Component a view is, the Mounter that reconciles elements against live primitives, and how events reach handlers.
resource: src/Surface/Toolkits/Views/
tags: [toolkits, views, sharp, templates, components]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-12T05:00:53Z }
sources:
  - id: design
    resource: designs/toolkits-views.md
    title: Toolkits views design
  - id: sharp
    resource: src/Surface/Toolkits/Views/Sharp.php
    title: Sharp
  - id: emitter
    resource: src/Surface/Toolkits/Views/Sharp/ElementEmitter.php
    title: ElementEmitter
  - id: mounter
    resource: src/Surface/Toolkits/Views/Mounter.php
    title: Mounter
  - id: provider
    resource: src/Surface/Toolkits/ToolkitsServiceProvider.php
    title: ToolkitsServiceProvider
  - id: reference
    resource: ../../apps/stargazer/stargazer0_11
    title: Stargazer 0.11, the reference app
---

# Files

A view is `<name>.sharp.php` under the Sharp resources path (`ui-toolkits.sharp.resources`, default `resources/`); the compiled class is cached under `storage/cache/sharp`. `hello.world` is `resources/hello/world.sharp.php`. A PascalCase tag that is not built in (`<StoryDrawer>`) is a component, found as `story-drawer.sharp.php` in the folders of `ui-toolkits.sharp.components` (`components`, `layouts`).[^sharp][^provider]

# The language

One `@template … @endtemplate` with one root element, and at most one `@script … @endscript`.[^design]

- **Script:** leading `use` lines move to the top of the compiled file; the rest is the class body. No `strict_types`, so a literal attribute converts to the property's type.
- **Template:** `attr="text"`, `:attr="expression"`, bare `attr` (true), `@event="handler"`, `{{ expression }}`, `{{-- comment --}}`, `@if/@elseif/@else/@endif`, `@foreach/@endforeach`, `<Children />` (the slot), `<Spacer />`. A value runs to the next `"`; single quotes are refused.
- **Handlers:** `open` → `$this->open(...)`; `step(-1)` → `fn () => $this->step(-1)`; a closure as written. An event the element does not have is a compile error naming the ones it has.
- **Inline text:** `<b>` and `<span color="…">` inside a `Label`.

The built-in tags are the keys of `ElementEmitter::$elementAttributes`; [the editor extension](/tools/sharp-editor.md) is held to that list.[^emitter]

# Events

| Elements | Event | Handler gets |
|---|---|---|
| `Button`, `Link`, `Column`, `Row`, `Overlay` | `click` | nothing |
| `TextInput`, `TextArea`, `ComboBox` | `change` (and `submit` on `TextInput`) | the text |
| `Checkbox`, `Toggle`, `ToggleButton` | `change` | the state |
| `Slider`; `Dropdown`, `SegmentedControl`, `RadioGroup`, `TabView`; `Datepicker`; `SplitView` | `change` | value; index; date; position |
| `TabView` around [`<Tab>`](/toolkits/tabs.md) | `change`, `close`, `reorder` | index and key; key; every key in order |
| `Table`, `ListView`, `Tree`, `CollectionView` | `select` (and `activate`) | row index or item id |
| `WebView` | `loaded`, `failed` | address or reason |
| `Video`, `Audio` | `playing`, `paused`, `ended`, `failed` | nothing; `failed` the reason |
| `ScrollView` | `scroll` | distance across and down, width, height, in points |
| `ScrollView` | `resized` | width, height in points |
| `ScrollBar` | `change` | value |
| `LazyColumn` | `window`, `nearEnd` | first and last row wanted |
| `Canvas` | `attached`, `resized` | width, height in pixels, scale |
| `Canvas` | `press`, `release` | x, y in points, `PointerButton`, click count, `Modifiers` |
| `Canvas` | `move` | x, y, the list of buttons held, `Modifiers` |
| `Canvas` | `enter`, `leave` | x, y, `Modifiers` |
| `Canvas` | `scroll` | distance across, distance down, whether in points, x, y, `Modifiers` |
| `TextInput` | `cancel`: Escape was pressed, and what was typed is still in the field | nothing |
| `Canvas` | `focus`, `blur` | nothing |
| `Canvas` | `keyPress` | `Key`, `Modifiers`, whether a repeat |
| `Canvas` | `keyRelease` | `Key`, `Modifiers` |
| `Canvas` | `text` | the text entered |
| `Canvas` | `command` | `TextCommand`, `TextMotion` or null |
| every element | `drop` | the paths, x, y in points |
| every element | `dragEnter`, `dragMove` | x, y in points, how many files or null |
| every element | `dragLeave` | nothing |

An element accepts [files dropped on it](/toolkits/mail.md) while it has a `@drop` handler, so one of the three drag events without it is a compile error. A render that leaves `@drop` out, with the same `:key`, stops it.

After a handler returns, `MountedView::dispatch()` renders the view again.[^design]

# A button's icon

`<Button style="borderless" symbol="star" iconPosition="above" color="#C00000">Mark</Button>`. `symbol` is the toolkit's own name for an icon, `icon` a picture file in its place.

- `leading` (the default) and `trailing` put the icon beside the label at the size of its text.
- `above` puts it over the label, larger than the text, as on a toolbar. The button's `color` is then the icon's alone.
- A toolkit that cannot draw one over a label puts it before the label. AppKit draws it above; GTK, Qt and Raven put it before.

`WidgetOptionsTest` holds this on fakes.

# A list with a selected row

`<ListView :rows="$rows" selected="general" />`, or `:selected="$id"`, marks the row with that id. Null, and none given, mark no row. Nothing is posted for a row the view marks.

# A radio group

`<RadioGroup :options="['Size', 'Date']" :selected="$way" :disabledOptions="[1]" horizontal @change="choose" />`, or `radioGroup($name, $options, $selected, $horizontal)` on a group.

- Exactly one option is selected, -1 only while there is none. An index out of range is the nearest there is, and fewer options keep the last selected.
- `enabled` is for the whole group, `disabledOptions` for single options, by index. A person cannot choose a disabled one; the view can.
- One under the other, or side by side with `horizontal`. A group turned the other way is another group.
- Two groups never clear each other, wherever they are.

A person's choice is `SelectionChanged`. `RadioGroupTest` holds this on fakes. AppKit has one.

# Components and mounting

A view is a `Component` subclass with `render(): Element`, `mounted()`, `refresh()`, `kit()`, `navigator()`, [`alert()`, `openFile()`, `saveFile()`, `presentDialog()`, `clipboard()`](/toolkits/dialogs-and-clipboard.md), `menu()` for the window's bar and [`contextMenu()`](/toolkits/menus.md) for a menu at a point of a primitive. `Mounter::reconcile()` matches the new elements to the live primitives by `:key` or position and patches only what changed; an element of a different shape is rebuilt. An element's `apply()` runs before its children are matched, and `completed()` once they are there. Keys are expected on every `@foreach` child.[^mounter]

# Examples

```
@template
<Column fill spacing="16">
    <Label align="center" font="28 bold">Hello, {{ $name }}!</Label>
    <Button @click="greet">Greet</Button>
</Column>
@endtemplate

@script
public string $name = 'World';

public function greet(): void
{
    $this->name = 'Venus';
}
@endscript
```

The templates of Stargazer 0.11 are the reference: a copy under `tests/Fixtures/Toolkits/reference/` must compile and mount.[^reference]

[^design]: Toolkits views design
[^sharp]: Sharp
[^emitter]: ElementEmitter
[^mounter]: Mounter
[^provider]: ToolkitsServiceProvider
[^reference]: Stargazer 0.11, the reference app
