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
| `Slider`; `Dropdown`, `SegmentedControl`, `TabView`; `Datepicker`; `SplitView` | `change` | value; index; date; position |
| `Table`, `ListView`, `Tree`, `CollectionView` | `select` (and `activate`) | row index or item id |
| `WebView` | `loaded`, `failed` | address or reason |
| `Video`, `Audio` | `playing`, `paused`, `ended`, `failed` | nothing; `failed` the reason |
| `ScrollView` | `resized` | width, height in points |
| `LazyColumn` | `window`, `nearEnd` | first and last row wanted |
| `Canvas` | `attached`, `resized` | width, height in pixels, scale |

After a handler returns, `MountedView::dispatch()` renders the view again.[^design]

# Components and mounting

A view is a `Component` subclass with `render(): Element`, `mounted()`, `refresh()`, `kit()`, `navigator()`, `alert()`, `saveFile()` and `menu()`. `Mounter::reconcile()` matches the new elements to the live primitives by `:key` or position and patches only what changed; an element of a different shape is rebuilt. Keys are expected on every `@foreach` child.[^mounter]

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
