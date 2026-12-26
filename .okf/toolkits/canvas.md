---
type: Module
title: Canvas
description: TKCanvas hosts a drawing surface in a widget as a staged window does for its whole content — taken at build, attached once in a window, refreshed each settle, released on removal — posts the pointer events it listens for, takes the keyboard focus and posts keys, text and editing commands, takes cursors and tooltips for rectangles of itself, and what each toolkit gives a pixel or shader surface.
resource: src/Surface/Toolkits/UI/TKCanvas.php
tags: [toolkits, canvas, surface-host, drawing, pointer, cursor, tooltip, keyboard, focus, text]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-12T05:00:53Z }
sources:
  - id: contract
    resource: src/Surface/Contracts/Toolkits/UI/TKCanvas.php
    title: TKCanvas contract
  - id: base
    resource: src/Surface/Toolkits/UI/TKCanvas.php
    title: TKCanvas base class
  - id: emitter
    resource: src/Surface/Toolkits/Views/Sharp/ElementEmitter.php
    title: ElementEmitter
  - id: element
    resource: src/Surface/Toolkits/Views/Elements/Canvas.php
    title: Canvas element
  - id: packages
    resource: ../../jovian/
    title: AppkitCanvas, GTKCanvas, QtCanvas, RavenCanvas
  - id: topside-dev
    resource: ../../apps/topside-dev/resources/hello/world.sharp.php
    title: topside-dev hello view
---

# What it is

`TKCanvas extends TKPrimitive, SurfaceHost`: target output 2, at parity with a staged window. Nothing is drawn or presented by it.[^contract]

| Moment | What happens |
|---|---|
| built (`canvas($name, $surface)` on a group) | the surface is claimed; the package checks `unsuited()` |
| first settle with the widget in a window (`realized()`) | attached with `measure()` and `back()`; `CanvasAttached` mail |
| each settle | re-measured; a change reshapes the surface and posts `CanvasResized` |
| removed | detached and released; its settle callback is forgotten with `Kit::forgetSettle()` |

`queueSurface()` and `unqueueSurface()` always refuse on a built canvas, and log why. A view that hands it another surface gets a new canvas.[^base]

# In Sharp

```
<Canvas name="stage" :surface="$surface" fill @attached="attached" @resized="resized" />
```

`:surface` is required. Both handlers get width and height in pixels and the scale. `:cursors` and `:tooltips` take the lists of areas and can only be bound; `@press`, `@release`, `@move`, `@enter`, `@leave` and `@scroll` are below, and so are `focusable`, `takesTab`, `:focus` and the keyboard's events. Keep the surface in a property so each render passes the same object and the widget is kept.[^emitter][^topside-dev]

# A pointer on a canvas

`listen(CanvasEvent ...$events)` says which events the canvas posts: of a pointer, `PRESS`, `RELEASE`, `MOVE`, `ENTER`, `LEAVE`, `SCROLL`. It listens for none until told, and what it does not listen for goes on to what is around it. In Sharp a canvas listens for exactly the events it has handlers for.[^base][^element]

- Positions are in points from the canvas's upper-left corner, y down.
- A button that goes down on the canvas is held until it comes up. Meanwhile its moves and its release are the canvas's wherever the pointer is, so a position can be negative or past the size. A release whose press began elsewhere is not the canvas's. A [context menu](/toolkits/menus.md) opened on the canvas can take the release, so a button still held as the menu closes is released then, where the menu was opened.
- `CanvasLeft` says the pointer went off the canvas, even during a drag, whose moves then go on.
- A release carries its press's click count.
- Of moves with none of the canvas's other pointer or keyboard events between them only the latest is posted; one waiting before a press stays before it. Every scroll that has a distance is posted; a touchpad's start and end, which have none, are taken and post nothing.
- A canvas disabled, hidden, removed or told to listen for no button lets go of what it held and posts nothing.
- Each handled event renders the view again, so a view handles `@move` only when it needs it.

A package's canvas hands what its library reports to `pointerPressed()`, `pointerReleased()`, `pointerMoved()`, `pointerEntered()`, `pointerLeft()` and `pointerScrolled()`. Each answers whether the canvas took the event.

# The keyboard on a canvas

```
<Canvas :surface="$surface" fill focusable :takesTab="$tabs" :focus="$keyboard"
        @focus="focused" @blur="blurred" @keyPress="press" @keyRelease="release" @text="insert" @command="command" />
```

A canvas takes the keyboard focus only once `setFocusable(true)`: from a click, in the window's Tab order, and from `focus()`. Keys, text and commands reach only a canvas that has the focus and listens for them (`FOCUS`, `BLUR`, `KEY_PRESS`, `KEY_RELEASE`, `TEXT`, `COMMAND`).[^contract][^base]

- `focused()` says whether the window sends the keyboard to it. It stays so while another window is in front.
- `focus()` before the canvas is attached is kept and done then. A canvas that is not focusable, is disabled, hidden or without a surface, or whose library does not give the focus, logs why and answers false.
- Each change of the focus is posted once, whoever made it, `focus()` included. A canvas disabled, hidden or no longer focusable gives the focus up, and that is posted too; a canvas removed posts nothing.
- A press is a repeat only of a key seen going down on the canvas, and a release of any other key is not the canvas's. The keys held are released, with mail, when the canvas loses the focus and when the window loses the keyboard.
- Text is what the system committed: plain typing, a character composed with a dead key, text from an input method. Control characters are left out. What is still being composed is not reported.
- A command is what the system made of a key by the person's own key bindings: a `TextCommand`, with a `TextMotion` for `MOVE`, `SELECT`, `DELETE` and `SCROLL`. One key posts its press, then its text or its command.
- Tab and Shift-Tab move the focus on until `setTakesTab(true)`; then they are the commands `TAB` and `BACK_TAB`.

A view keeps no primitives, so it keeps a `Surface\Toolkits\UI\KeyboardFocus`, as it keeps the surface, and binds it with `:focus`. `take()` gives the canvas the focus, or does so once there is one; `held()` asks. A canvas built anew for another surface does not inherit the focus.

A package's canvas says when its widget takes or gives up the focus with `focusChanged()`, and hands on what its library reports with `keyPressed()`, `keyReleased()`, `textCommitted()` and `textCommanded()`. It takes up `applyFocusable()` and `applyFocus()`, which do nothing by default: `focus()` is then refused. A library with no editing commands of its own has its package translate the keys its own text fields read.

`Input::textEntry()` stays refused for a window of widgets, and a watched window goes on posting its own `KeyPressed` and `KeyReleased` for every key.

# Cursors and tooltips on a canvas

`setCursors(list<CanvasCursor>)` and `setTooltips(list<CanvasTooltip>)` give rectangles of the canvas a cursor or a text, in points from its upper-left corner. A list replaces the one before it; an equal list changes nothing.[^contract]

- A cursor area may lie wholly inside another and has its way there. One that partly overlaps an earlier one is logged and left out.
- Tooltip areas do not overlap. While there is any, the `tooltip` style is not shown.
- An empty area, or a tooltip with no text, is logged and left out.
- They reach the library once the surface is attached, and again after a resize. They stay where they were declared: a view whose drawing moved declares new ones.

A package takes them up with `applyListening()`, `applyCursors()` and `applyTooltips()`, which do nothing by default: the canvas of a package that has not taken them up posts no pointer mail and shows no areas.

# Each toolkit

| Toolkit | `PixelSurface` | `ShaderSurface` | Named API |
|---|---|---|---|
| AppKit | the view's layer | the view's layer | refused |
| GTK | `GtkPicture`, no handle | macOS: the layer of a view laid over the widget (through ext-appkit); Linux: refused | `opengl`, on a `GtkGLArea` |
| Qt | `QLabel`, no handle | a `QWindow` in a window container, its handle | `opengl`, `vulkan`, `metal` |
| Raven | texture mode, told RGBA byte order, no handle | a native child window's handle | refused |

A pixel surface is composited by the toolkit, so it clips and overlays like any widget. A shader surface on Qt and Raven is a native child that nothing clips or draws over. See [the decision](/decisions/canvas-paths.md).[^packages]

# Status

The pointer, the cursor and tooltip areas and the keyboard are taken up by AppKit alone. On the other toolkits a canvas posts neither pointer nor keyboard mail, shows no areas, and `focus()` is refused and logged.

All four have a canvas and a one-window feature test that passes on the Mac; GTK and Qt also on gamingpc (X11) and fnk (Wayland), Raven on gamingpc. topside-dev's hello view shows one on each toolkit.

[^contract]: TKCanvas contract
[^base]: TKCanvas base class
[^emitter]: ElementEmitter
[^element]: Canvas element
[^packages]: AppkitCanvas, GTKCanvas, QtCanvas, RavenCanvas
[^topside-dev]: topside-dev hello view
