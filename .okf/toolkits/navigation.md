---
type: Module
title: Navigation
description: Routes in routes/navigation.php, the one app-level Navigator with a WindowNavigation per window, how a route opens through middleware to a controller, and View::render().
resource: src/Surface/Toolkits/Navigation/Navigator.php
tags: [toolkits, navigation, routes, controllers, views]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-12T05:00:53Z }
sources:
  - id: navigator
    resource: src/Surface/Toolkits/Navigation/Navigator.php
    title: Navigator
  - id: window-nav
    resource: src/Surface/Toolkits/Navigation/WindowNavigation.php
    title: WindowNavigation
  - id: route
    resource: src/Surface/Toolkits/Navigation/ToolkitPageRoute.php
    title: ToolkitPageRoute
  - id: view
    resource: src/Surface/Toolkits/View.php
    title: View
---

# Routes

Declared in the app's `routes/navigation.php`, which `LoadNavigationService` requires at boot:[^route]

```php
use Surface\Toolkits\Navigation\ToolkitPageRoute as Route;

Route::get('/', [HelloWorldController::class, 'index']);
Route::get('/settings', [SettingsController::class, 'index'])->menu('settings');
Route::middleware(EnsureOnline::class)->group(function () { /* … */ });
```

A route has a name, a `[controller, action]`, optional middleware and an optional menu (alias, `MenuBar` or closure).

# The Navigator

One per app, a container singleton. Each window's `Kit` is attached to it (`attach($kit)`), which makes that window's `WindowNavigation`; closing the window drops it. See [the decision](/decisions/one-navigator-per-app.md).[^navigator]

Every call takes an optional window name: `go`, `back`, `forward`, `canGoBack`, `canGoForward`, `current`, `setPageMenu`, `render`, `mountedView`, `kit`, `window`. With none, it is **the window whose route is opening right now**, else `main`. `mountedView()` answers null for a window not attached; the others throw `ToolkitException`.

# Opening a route

`WindowNavigation::go()` records history, then `open()`: inside `Navigator::opening($window, …)` and the menu coordinator's `navigating()`, a `Pipeline` sends a `Visit` (name, args, navigator) through the route's middleware to `$controller->{$action}(...$args)`.[^window-nav]

# Rendering

`View::render($view, $props = [], ?$window)` from a controller or middleware; it forwards to `Navigator::render()`. `ToolkitsServiceProvider` hands `View` the app with `View::serve()`.[^view]

`WindowNavigation::render()` resolves the view (a `Component`, a component class, or a Sharp name like `hello.world` for `resources/hello/world.sharp.php`), unmounts the old one, mounts the new one in the Kit's root column and tells the menu coordinator. A component's `$this->navigator()` is its own `WindowNavigation`, so a click navigates the window it is in.

[^navigator]: Navigator
[^window-nav]: WindowNavigation
[^route]: ToolkitPageRoute
[^view]: View
