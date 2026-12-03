---
type: Design
title: The places a staged window hands out
description: The design for each stager's kinds of surface handing out the place a GPU driver takes, ordered 2026-12-03 once the four GPU drivers were built - what each kind hands out, what topside's abstract window answers, how a place is kept and released, the bindings it adds, and how it is checked.
tags: [topside, windows, gpu, design]
status: approved
generated: { by: claude-opus/5.5, at: 2026-12-03T00:00:00Z }
sources:
  - id: places
    resource: /design/places.md
    title: The places design, the staged window section
  - id: gpu
    resource: /design/gpu.md
    title: The GPU component, what each driver takes
---

# The places a staged window hands out

Ordered by Angel on 2026-12-03. Each stager's kinds of surface hand out the place a GPU driver takes, beside the kinds that show memory for CPU engines, which stay as they are.[^places] No engine is wired here: the Engines team's test engines draw into these places.

# What each kind hands out

Each is a value of its stager's existing surface config key.

| Stager | Kind | It hands out | The driver that takes it |
|---|---|---|---|
| AppKit | `metal` | a `CAMetalLayer` set on the content view | Metal |
| GLFW | `opengl` | its context, made current: `CGLContextObj` on macOS, `EGLContext` on Linux | OpenGL |
| GLFW | `vulkan` | on Linux, the X11 or Wayland create-info from GLFW's native handles | Vulkan |
| SDL3 | `metal` | the `CAMetalLayer` of `SDL_Metal_CreateView()` | Metal |
| SDL3 | `opengl` | SDL's context, made current; OpenGL ES through EGL on Linux | OpenGL |
| SDL3 | `vulkan` | the create-info: `VkMetalSurfaceCreateInfoEXT` on macOS, X11 or Wayland on Linux | Vulkan |
| SDL3 | `sdl3` | the `SDL_Window` | SDL's GPU API |

The forms are the drivers' own.[^gpu]

* **GLFW to Metal is not built.** Angel: "not using appkit when you wanna use metal is a footgun". GLFW's `native` keeps its throw.

# Topside

* The abstract `StagedWindow`'s `lends()` and `lend()` answer its kind's place.
* `lend()` answers the same object for the same place while the window lives.
* Its docblock no longer says the window lends nothing.

# Every kind

* **Its extensions** are in its package's `suggest`, each checked with `extension_loaded()` and refused with its own message.
* **It keeps the place sized** on a resize or a scale change: a layer's `drawableSize` and `contentsScale`.
* **It releases the place before the window** on close.

# Bindings it adds

* **`ext-vulkan`:** `VkXlibSurfaceCreateInfoKHR`, `VkWaylandSurfaceCreateInfoKHR`, `vkCreateXlibSurfaceKHR`, `vkCreateWaylandSurfaceKHR`, `VK_KHR_XLIB_SURFACE_EXTENSION_NAME` and `VK_KHR_WAYLAND_SURFACE_EXTENSION_NAME`, on the Linux side.
* **The Vulkan driver** takes the two Linux create-infos, knowing a place by its display and window or surface. That is The Vision's team's change to `jovian/venusian-vulkan`.

# How it is checked

* Each package's suite opens a hidden window of each kind and reads back what it hands out: its class, its native handle, and the same object asked twice.
* A probe for each route, not a suite test, hands the place to its driver's `Gpu::target()` and gets a `SwapTarget`: on the Mac, and on the gaming PC for the Linux routes.
* Nothing depends on the machine's screens, and no window suite is run.

[^places]: The staged window section of the places design.
[^gpu]: The GPU design, "What each driver takes".
