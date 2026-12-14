---
type: Module
title: Console commands
description: sharp:cache, make:controller and make:middleware, and why each is bound in the container as well as registered.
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

Run in an app as `zhp computer sharp:cache`.[^commands]

# Registration

`boot()` passes the classes to `commands()`, and `register()` binds each with `registerSingleton()`. Both are needed: the console's loader is Symfony's `ContainerCommandLoader`, whose `has()` asks the container, and Voyager's container answers "is it bound", not "could it be built". The two make commands are built with a `Voyager\Filesystem\Filesystem`, as the framework binds its own.[^provider]

[^provider]: TopsideServiceProvider
[^commands]: The three commands
