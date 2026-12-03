---
type: Module
title: Windows
description: What exists of the Windows component - the staged window and stager contracts, the abstract StagedWindow with its hooks and the place it lends, WindowManager and the Windows facade, the stager poller on the event loop, the WindowClosed mail, the refusals and the config.
resource: src/Surface/Windows/StagedWindow.php
tags: [topside, rendering, windows]
status: draft
generated: { by: claude-sonnet/5.5, at: 2026-12-03T08:00:21Z }
sources:
  - id: design
    resource: .okf/design/places.md
    title: The staged window
  - id: contracts
    resource: src/Surface/Contracts/Windows/
    title: StagedWindow, Stager, WindowException and Mail\WindowClosed
  - id: abstract
    resource: src/Surface/Windows/StagedWindow.php
    title: StagedWindow, the abstract, and WindowSurface
  - id: handouts
    resource: .okf/design/handouts.md
    title: The places a staged window hands out
  - id: manager
    resource: src/Surface/Windows/WindowManager.php
    title: WindowManager, Windows and WindowsServiceProvider
  - id: poller
    resource: src/Surface/Windows/EventLoop/StagerPoller.php
    title: StagerPoller
  - id: config
    resource: config/windows.php
    title: config/windows.php
  - id: tests
    resource: tests/Unit/Windows/
    title: WindowManagerTest.php and StagedWindowTest.php
  - id: fakes
    resource: tests/Fakes/Windows/
    title: FakeStager and FakeStagedWindow
---

# The pieces

A [staged window](/design/places.md#the-staged-window) is a whole window from a windowing library, with no toolkit in it, and a [target](/architecture/targets.md).[^design] Topside holds the contracts, the abstract window, the manager and the poller; it registers no stager and names none. Each stager's package registers itself from its own provider.

| Piece | Where | What it is |
|---|---|---|
| `StagedWindow` | `Surface\Contracts\Windows` | `extends Target`: `title()`, `setTitle()`, `size()` in the stager's units, `resize()`, `show()`, `hide()`, `close()`, `isOpen()`; and for a list: `setShown()`, `shown()`, `setEngine()`, `engine()`, `redraw()` |
| `Stager` | `Surface\Contracts\Windows` | `open(string $title, int $width, int $height): StagedWindow` and `pump(): void`, which hands the library its turn to deliver its windows' events without waiting |
| `WindowException` | `Surface\Contracts\Windows` | the refusals below |
| `WindowClosed` | `Surface\Contracts\Windows\Mail` | the mail a window posts when it is gone, carrying its `title` |
| `StagedWindow` | `Surface\Windows` | the abstract, on [ShowsDrawList](/architecture/targets.md#showsdrawlist) |
| `WindowSurface` | `Surface\Windows` | what the window's `surface()` answers |
| `WindowManager`, `Windows` | `Surface\Windows` | the manager, registered as `windows`, and its facade |
| `StagerPoller` | `Surface\Windows\EventLoop` | the loop resource that calls a stager's `pump()` |

```php
Windows::extend('name', fn () => new SomeStager());   // from a stager package's provider
$window = Windows::open('Orrery', 1024, 768);         // from the stager windows.default names
$window->setShown($list);                             // drawn by the configured engine
```

# The abstract window

`surface()` is a `WindowSurface` of the window's size in pixels, its scale, the formats it shows and the forms it lends its place in, asked fresh each call.[^abstract] `present()` shows a frame that gives a [SwapTarget](/architecture/gpu.md) on it from the frame's `Texture`, on the card, asking no memory and taking a place with no image to give for no error; of any other frame it takes the `PixelMemory` the response's frame gives and hands it with the changed rects to the stager; it keeps that memory until the next one is taken. A response with no rects changed and the memory already shown asks nothing of the stager.

The stager's side is four hooks, and the contract's window controls:

| Hook | What the stager answers |
|---|---|
| `readPixelSize(): array` | width and height in pixels |
| `readScale(): float` | how many pixels one of its units covers |
| `readFormats(): array` | the formats the window shows, the one it takes best first; a list, because a stager may show more than one byte order |
| `applyMemory(PixelMemory $memory, array $rects): void` | shows the memory; the memory stays alive until the next call |

# The place it lends

A window with a place for a GPU driver lends it through its surface, in the driver's own extension's types, which topside carries as class names and never reads.[^handouts] Two hooks answer it, and a window that overrides neither lends nothing:

| Hook | What the stager answers |
|---|---|
| `readLends(): array` | the forms the place is lent in, most wanted first |
| `lendPlace(string $form): object` | the place in one of them; the same object for the same place while the window lives |

`lendPlace()` is asked at every `lend()`, so a library that has to hear each one, as a context made current has to, hears it. `lend()` refuses a form the surface does not state without asking the window, and refuses once the window is closed, a surface asked for before included. A kind that shows no pixel memory answers no format.

A stager's window calls `sizeChanged()` when its library says the window may have changed size or scale; the list it shows is drawn again when the size in pixels or the scale differs from the last draw. It calls `closed()` when its library says the window is gone, and its own `close()` closes the window in the library and then calls `closed()`. `closed()` releases the presenter and the memory shown, makes `isOpen()` false, and posts one `WindowClosed` on the event loop when the loop is there; a second call does nothing. The window posts no other mail.

# Refusals

| Refusal | When |
|---|---|
| `WindowException::noStagerNamed()` | the manager is asked for its default while `windows.default` is null; lists the registered stagers |
| `WindowException::formatNotShown()` | `present()` of memory in none of the window's formats |
| `WindowException::sizeDiffers()` | `present()` of memory of another size than the window's pixels now |
| `WindowException::closed()` | `present()`, `setShown()`, `setEngine()`, `redraw()` or a lend once the window is closed |
| `EngineException::notLent()` | a lend in a form the window does not lend its place in; lists the forms it lends |

# The manager and the loop

`WindowManager::getDefaultDriver()` answers `config('windows.default')` or refuses.[^manager] A stager made while the application runs joins the event loop at once, as `StagerPoller` under `windows.poller.<name>`; one made before the loop is made joins it when the loop is made (`WindowsServiceProvider`). The poller is never crowned: the loop sleeps in its own waiter, so an application's timers and the windows' events share one loop.[^poller]

# Mail

`WindowClosed` is a `NamedSignal` named `windows.closed.<title>`, carrying the title alone, as every mail in topside carries plain values. An application hears it with `$app['signals']->listen(WindowClosed::class, ...)`. Nothing in topside stops the run when a window closes: that is the application's to decide.

# Config

`config/windows.php` holds `default`; see [Config](/api/config.md).[^config]

# Tests

The suite's `FakeStager` counts its pumps and opens what a test gives it; `FakeStagedWindow` has a pretend library whose sizes, scale and formats a test sets, and records each memory it is shown; `FakeLendingWindow` lends its place in two forms and records each lend.[^fakes] `WindowManagerTest.php` and `StagedWindowTest.php` drive both through the public API.[^tests]

[^design]: .okf/design/places.md
[^abstract]: src/Surface/Windows/StagedWindow.php
[^handouts]: .okf/design/handouts.md
[^manager]: src/Surface/Windows/WindowManager.php
[^poller]: src/Surface/Windows/EventLoop/StagerPoller.php
[^config]: config/windows.php
[^fakes]: tests/Fakes/Windows/
[^tests]: tests/Unit/Windows/
