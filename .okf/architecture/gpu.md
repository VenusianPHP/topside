---
type: Module
title: GPU
description: What exists of the GPU component - the contracts of one abstract graphics card, the enums and the value classes, the manager, the facade and the config; the four packages that register a driver, and how a frame drawn on the card is shown.
resource: src/Surface/Gpu/
tags: [topside, rendering, gpu]
status: draft
generated: { by: claude-fable/5.2, at: 2026-12-04T17:43:27Z }
sources:
  - id: design
    resource: .okf/design/gpu.md
    title: The GPU component, approved 2026-12-02, with its enums and value classes ruled for stage 1
  - id: contracts
    resource: src/Surface/Contracts/Gpu/
    title: GpuDriver, Device, Texture, Buffer, Sampler, Shader, Pipeline, Commands, RenderPass, CopyPass, SwapTarget, the enums and GpuException
  - id: manager
    resource: src/Surface/Gpu/GpuManager.php
    title: GpuManager
  - id: tests
    resource: tests/Unit/Gpu/
    title: The component's suite, with the fake driver in tests/Fakes/Gpu
  - id: drivers
    resource: ../../jovian/
    title: The providers and driver classes of jovian/venusian-metal, -opengl, -vulkan and -sdl3, read 2026-12-04
---

# The pieces

Topside's part of [the design](/design/gpu.md): the contracts, the value classes, the manager, the facade and the config. Topside registers no driver, holds no shader and draws nothing; each [driver](#drivers) is a package of its own.[^design]

| Piece | Where | What it is |
|---|---|---|
| Contracts | `Surface\Contracts\Gpu` | `GpuDriver` (`takes()`, `device()`, `target(object $lent)`); `Device` (`supports()`, `renders()`, `samples()`, `reads()`, `languages()`; makes a `Texture`, `Buffer`, `Sampler`, `Shader` and `Pipeline`; `commands()`; `read()`); `Commands` (`render()`, `copy()`, `submit()`); `RenderPass`; `CopyPass` (`upload()` from an address into a buffer, its length and offset multiples of four bytes; `pixels()` from a `PixelMemory` into a texture at a place, at the memory's stride); `SwapTarget` (`device()`, `format()`, `present(Texture)`, `release()`); `GpuException`[^contracts] |
| Enums | `Surface\Contracts\Gpu` | `TextureFormat` (`RGBA8`, `BGRA8`, `DEPTH_STENCIL`), `TextureUse`, `BufferUse`, `ShaderStage`, `LoadAction`, `BlendFactor`, `BlendOperation`, `CompareFunction`, `StencilOperation`, `PrimitiveKind`, `VertexFormat`, `VertexRate`, `IndexFormat`, `SamplerFilter`, `SamplerAddress`, `Feature` (`COMPUTE`): the cases every one of the four drivers carries, as the design lists them |
| Value classes | `Surface\Gpu` | `TextureSpec`, `BufferSpec`, `SamplerSpec`, `ShaderCode` (a `ShaderSource`, the code and its entry point, for each language), `VertexLayout` with `VertexBuffer` and `VertexAttribute`, `BlendSpec`, `StencilSpec` with `StencilFace`, `PipelineSpec` (its shaders, layout and color format always stated), `PassSpec`; readonly, each refusing what it cannot hold with `InvalidArgumentException` |
| Manager | `Surface\Gpu\GpuManager` | registered as `gpu`; `getDefaultDriver()` reads `gpu.default` and with none refuses, listing the registered drivers; `device()`; `target()`[^manager] |
| Facade | `Surface\Gpu\Gpu` | `extend()`, `driver()`, `device()`, `target()` |

`GpuServiceProvider` registers the manager. The component is `venusian-surface/gpu`.

# Drivers

Each registers itself with `Gpu::extend()` from its own provider, and `gpu.default` names the one in use.[^drivers]

| Name | Package | The forms of place it takes |
|---|---|---|
| `metal` | `jovian/venusian-metal` | `CAMetalLayer` |
| `opengl` | `jovian/venusian-opengl` | `CGLContextObj` on macOS, `EGLContext` on Linux |
| `vulkan` | `jovian/venusian-vulkan` | `VkMetalSurfaceCreateInfoEXT`, `VkXlibSurfaceCreateInfoKHR`, `VkWaylandSurfaceCreateInfoKHR` |
| `sdl3` | `jovian/venusian-sdl3` | `SDL_Window` |

Topside carries a form as a class name and never reads it. How a slot is spelled in a driver's shading language, and the shaders of its suite, are in that package's knowledge bundle.

# Orientation and shape

One orientation on every driver: +Y of clip space is up, a target's first row is its top, and the texture coordinate (0, 0) is the first texel of the first row. A pipeline is for the shape of pass it states, its color format, its sample count and whether there is a stencil target, and `RenderPass::pipeline()` refuses it in another. `Device::pipeline()` makes it, so code the card refuses is refused there. A stencil reference is 0 to 255; a scissor is cut to the target. A stencil texture and a multisampled one are never sampled: `TextureSpec` refuses `SAMPLED` with either. `present()` never scales.

# Targets

`Gpu::target($lent)` asks the default driver each time and keeps nothing. The driver answers the same `SwapTarget` for the same place, knowing it by its native handle, and holds it weakly.[^manager]

# Showing a frame

An engine on a card draws into a texture of its own and never presents. Its frame gives the `Texture`, and the `SwapTarget` too when the surface lent a place its driver takes. The [staged window](/architecture/windows.md) and the [canvas](/architecture/primitives.md) show a frame that gives a `SwapTarget` by calling `present()` on it with the frame's `Texture`, and ask no memory. The [Presenter](/architecture/targets.md#presenter) keeps that frame while the size, the scale, the form taken and the object lent are unchanged; it reads no formats for a frame over a lent place.

# What a refusal says

`GpuException`: `noDriverNamed()`, `noLanguage()` (the languages the code is given in and the ones the device takes), `shaderRefused()` and `pipelineRefused()` (the card's own text), `pipelineNotForPass()` (the part of the pass's shape that differs, with both values), `strideNotInPixels()`, `textureNotMade()`, `anotherDevice()`, `formatNotPresented()`, `uploadNotInFours()` (the length and the offset), `pixelsNotInOrder()` and `pixelsDoNotFit()` (from `pixels()`), `formatNotRead()` (the texture's format and the memory's, by `describe()`).

# Testing

`tests/Unit/Gpu` drives the manager and the facade with a fake driver of the suite's own (`tests/Fakes/Gpu`): it takes the language `fake`, refuses a source whose code is `refuse`, makes pipelines of one sample, refuses a pipeline in a pass of another shape, renders `RGBA8` and `DEPTH_STENCIL`, reads nothing back, keeps one target for each lent object weakly, and records what it is asked. Each value class's refusals are tested by message.[^tests]

[^design]: .okf/design/gpu.md
[^contracts]: src/Surface/Contracts/Gpu/
[^manager]: src/Surface/Gpu/GpuManager.php
[^tests]: tests/Unit/Gpu/
[^drivers]: ../../jovian/
