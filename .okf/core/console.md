---
type: Module
title: Console commands
description: sharp:cache, make:controller, make:middleware and topside:install, and why each is bound in the container as well as registered.
resource: src/Surface/Core/Console/
tags: [core, console, sharp]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-12T05:00:53Z }
sources:
  - id: provider
    resource: src/Surface/Core/Providers/TopsideServiceProvider.php
    title: TopsideServiceProvider
  - id: commands
    resource: src/Surface/Core/Console/
    title: The three commands
---

# Commands

| Command | Class | Does |
|---|---|---|
| `sharp:cache` | `SharpCacheCommand` | compiles every `.sharp.php` under the Sharp resources path into its cache |
| `make:controller` | `ControllerMakeCommand` | a controller for a navigation route, from `stubs/controller.stub` |
| `make:middleware` | `MiddlewareMakeCommand` | a navigation route middleware, from `stubs/middleware.stub` |
| `topside:install` | `TopsideInstallCommand` | sets a fresh venusian/venusian app up for Topside; see below |

Run in an app as `zhp computer sharp:cache`.[^commands]

# topside:install

Listed only while `app/Providers/AppShellServiceProvider.php` is the skeleton's and maps no Topside shell, so it is gone once it has run. `--entry`, `--application` and `--mode` answer its three questions; `venusian new` passes them.

| Step | What changes |
|---|---|
| config | `vendor:publish --tag=surface-config`; `config/main.presentation.php` is the file that sets `main.presentation.mode`, over `config/main.php` |
| main application | extends the mode's kernel (`Presentation::kernel()`); the skeleton's comment-only `startup()`, `activate()` and `shutdown()` are removed, since the last two would stand in for the kernel's; an `activate()` or `shutdown()` with a body is refused |
| names | the entry script and the class renamed as asked, `bootstrap/main.php` following |
| shell provider | one match arm per shell of the mode (`Presentation::shells()`), each `$this->app->make(...)`: `toolkit`, `staged`, or both `mapped` and `panel` for a display app |
| mode | written into `config/main.php` and, when it is there, the default of `config/main.presentation.php` |
| toolkit only | `routes/navigation.php` with `/`, `app/Main/Controllers/WelcomeController.php`, `resources/welcome.sharp.php`, `app/Main/Middleware/` |

The file changes are `SkeletonSetup`, which checks every file before it writes any and puts back what it wrote when a step fails. A toolkit app opens its window once a toolkit package is installed and named in `ui-toolkits.default` (`UI_TOOLKITS_DEFAULT_LIBRARY`). Tests: `Unit/Core/TopsideInstallTest`, on a copy of the skeleton's five files under `tests/Fixtures/Skeleton`.

# Registration

`boot()` passes the classes to `commands()`, and `register()` binds each with `registerSingleton()`. Both are needed: the console's loader is Symfony's `ContainerCommandLoader`, whose `has()` asks the container, and Voyager's container answers "is it bound", not "could it be built". The two make commands are built with a `Voyager\Filesystem\Filesystem`, as the framework binds its own.[^provider]

[^provider]: TopsideServiceProvider
[^commands]: The three commands
