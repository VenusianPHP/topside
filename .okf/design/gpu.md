---
type: Design
title: The GPU component
description: The design for Surface\Gpu, approved 2026-12-02 - one abstract graphics card with a driver for each GPU API, what a driver is handed as a shader while there is no cross-compiler, how a frame drawn on the card reaches a lent place or memory, what each driver takes when a place is lent, how an engine sits on it, the bindings it adds, the shader debt, and the build stages.
tags: [topside, rendering, gpu, design]
status: approved
generated: { by: claude-fable/5.2, at: 2026-12-04T17:43:27Z }
sources:
  - id: engines
    resource: /design/engines.md
    title: Engines design, revision 2 with its amendments (Vulkan deferred to this layer; what a frame holds; the shader debt)
  - id: places
    resource: /design/places.md
    title: The places a frame goes (targets, the staged window and its kinds of surface)
  - id: study
    resource: ../../rendering-study/
    title: Rendering pipeline study, "bgfx, sokol, wgpu" and the proposal's Surface\Gpu
  - id: extensions
    resource: ../../php-io-extensions/
    title: The stubs of ext-metal, ext-vulkan, ext-opengl and ext-sdl3, read 2026-12-02
  - id: review
    resource: the Engines team's three reads of this draft against the four extensions' stubs and topside, 2026-12-02
    title: What the first and second drafts got wrong, each fault with its stub line
  - id: sdlgpu
    resource: https://wiki.libsdl.org/SDL3/CategoryGPU
    title: SDL's GPU API - shaders supplied per language, resources bound by slot
  - id: godot
    resource: https://docs.godotengine.org/en/latest/engine_details/architecture/internal_rendering_architecture.html
    title: Godot's internal rendering architecture
---

# Status: approved

Approved by Angel on 2026-12-02, with its eleven proposals: "put the work on the board and you can get started". Every class name is a working name and Angel's to change. Before it was approved it was read three times against the four extensions' stubs and topside by the Engines team, and each fault found is corrected here.[^review]

What is built, read 2026-12-04:

* **Stages 1 to 3** are built: topside's part, in [GPU](/architecture/gpu.md), and the drivers `metal`, `opengl`, `vulkan` and `sdl3`, each in its package's `src/` with a suite of its own.
* **Of stage 4,** the test engine and the test application are built, on the `metal` driver: one AppKit staged window over a lent `CAMetalLayer`, and a check with no window. The engine's frame gives a `Texture` and a `SwapTarget` and no `PixelMemory`, so showing it by reading back is not built, and the application does not present on the other three drivers.
* **Of stage 5,** `Presenter`'s change and the abstract targets' are built in topside. The kinds that lend are the Metal kind of the AppKit stager, the Metal, OpenGL, Vulkan and SDL GPU kinds of the SDL 3 stager, and the OpenGL and Vulkan kinds of the GLFW stager. No toolkit's canvas lends a place.

**How to read it**

* **Agreed:** decided in conversation on 2026-12-02, with what Angel said.
* **Proposed:** a detail the conversation did not settle, with its reason. Each is listed again in [Proposals to approve](#proposals-to-approve), and all are approved.

# What this phase is

**Agreed.**

* **The phase is the GPU component and its four drivers.** Angel: "lets just do the GPU component that fux with the GLs". The four are Metal, Vulkan, OpenGL and SDL's GPU API.
* **Shaders are drawing logic, and whoever ships them ships the engine.** Angel: "Didn't we say that sahders are the equivalent of the drawing logic in a cpu renderer? If so, that means that even though the GPU component has drivers, It would be an app like stargazer or a package like silk would need to register an Engine driver, which relies on those saders". The component and its drivers hold no shader and draw nothing by themselves.
* **The shader service is after this phase.** Angel: "Since the cross compiler is separate ands a couple of library bindings, we'll work on it after this phase, whether its the next phase or not, depends."
* **Shaders and engine drivers for testing are written by hand.** Angel: "you can hand write shaders and engine drivers for your testing." Silk is shelved, and no shader is taken from another library.
* **What a test shows on.** Angel: "being able to open an appkit, glfw or sdl3 window or TKCanvas with any of the 4 toolkits."
* **A window is never reached through memory.** Reading a frame back into memory is for a destination that takes bytes and nothing else. A window would upload the same pixels to the card again on every frame.
* **The lending side follows this phase.** Angel: "When we are done, I will go back over to DC and they will plug in the Metal layer into Appkit's Stager and you will be able to show GPU-birthed pixels on some glass."

# The three layers

| Layer | Who | What it knows |
|---|---|---|
| The engine | a package or an application that owns shaders | draw lists, and its own shaders. It registers with `Gfx`, as every engine does |
| `Surface\Gpu` | topside | one abstract graphics card: a device, what it makes, what it runs. No shader, no draw list |
| The driver | `jovian/venusian-metal`, `-vulkan`, `-opengl`, `-sdl3` | its own extension, and nothing of draw lists or of the other three |

Both attempts before this one lacked the middle layer, so each GPU package was a whole 2D engine.[^study] The four packages' `deprecated2` folders hold about 12,300 lines between them: the same painter, filters and caster, written four times.[^old]

# The contracts

**Proposed.** Interfaces, enums and the exception in `Surface\Contracts\Gpu`; the manager, the facade and the value classes in `Surface\Gpu`. The component is `venusian-surface/gpu`. The words are the ones the GPU layers of the study share: a device, what it makes, a pass, a swap target.[^study][^sdlgpu]

```php
$device   = Gpu::device();                                        // from the driver gpu.default names
$texture  = $device->texture(new TextureSpec(640, 480, TextureFormat::RGBA8, [TextureUse::TARGET]));
$pipeline = $device->pipeline(new PipelineSpec($vertex, $fragment, $layout, TextureFormat::RGBA8, $blend, $stencil));

$commands = $device->commands();
$pass     = $commands->render(new PassSpec($texture, LoadAction::CLEAR));
$pass->pipeline($pipeline);
$pass->draw(3);
$pass->end();
$commands->submit();

$memory = $device->read($texture, FormatSpec::rgba8Premultiplied());   // a PixelMemory, in memory the library owns
```

| Piece | What it is |
|---|---|
| `GpuDriver` | what a driver package registers: `takes()`, `device()`, `target(object $lent)` |
| `Device` | `supports(Feature)`, `renders(TextureFormat)`, `samples(TextureFormat)`, `reads(TextureFormat, FormatSpec)`, `languages()`; makes a `Texture`, `Buffer`, `Sampler`, `Shader` and `Pipeline`; `commands()`; `read()` |
| `Texture`, `Buffer`, `Sampler`, `Shader`, `Pipeline` | what a device makes. Each has `release()` and nothing a caller can reach inside |
| `Commands` | one batch of work: `render(PassSpec)`, `copy()`, `submit()` |
| `RenderPass` | `pipeline()`, `viewport()`, `scissor()`, `stencilReference()`, `vertices()`, `indices()`, `textures()`, `uniforms()`, `draw()`, `drawIndexed()`, `end()` |
| `CopyPass` | `upload()` from an address into a buffer; `pixels()` from a `PixelMemory` into a texture, at a place in it; `end()` |
| `SwapTarget` | a lent place: `device()`, `format()`, `present(Texture)`, `release()` |
| `GpuException` | the refusals |
| `GpuManager`, `Gpu` | registered as `gpu`, as `WindowManager` is; `config('gpu.default')` is `env('GPU_DRIVER')`, null when unset, and null throws when used |

* **A driver registers itself** from its own provider, as a stager does. Topside names none.
* **The value classes say what is wanted:** `TextureSpec`, `BufferSpec`, `SamplerSpec`, `ShaderCode`, `PipelineSpec` and `PassSpec`.
* **The color formats are `TextureFormat::RGBA8` and `BGRA8`,** named by their byte order so an engine that uploads an image knows where red is. Every device renders to `RGBA8`; `renders()` says whether it renders to the other.
* **A stencil target is `TextureFormat::DEPTH_STENCIL`,** the packed depth and stencil format. Which packed format that is on a card is the driver's. All four have one; a stencil alone is not bound for OpenGL, and the packed one is what a 3D engine will ask for too.
* **A pipeline's blend** has a source and a destination factor for color and for alpha, and one operation for both. **Its stencil** has one comparison, one reference and one pair of masks for both faces, and its three operations for each face, which is what filling a path by its winding in one pass needs. Every one of the four carries exactly this with calls bound today.[^review]
* **A `TextureSpec` lists the uses a texture is made for,** since no API adds one later: a target that a later pass samples says `TARGET` and `SAMPLED`. A texture made as a target can always be presented and read; the driver gives it what its API asks for that.
* **`samples()` answers the most samples a multisampled target of a format takes.** A texture that cannot be made is refused by name when it is asked for; there is no table of limits, because two of the four have no call that answers the largest texture.[^review]
* **The enums hold the cases every one of the four carries,** and no other. A case is added when an engine needs it and every driver is taught it in the same change. They are listed in [The enums and the value classes](#the-enums-and-the-value-classes).
* **No pixel and no vertex passes through PHP.** `upload()` takes an address and a length, `pixels()` takes a `PixelMemory`, whose stride and byte order it honors, and `read()` answers a `PixelMemory`.
* **An upload's length, and its offset in the buffer, are multiples of four bytes,** as WebGPU requires of a buffer write, and for its reason: one of the four APIs takes host data for a buffer in no other size.[^webgpu] The uniform values of one draw are a short string the engine packs: two of the four take them no other way.[^review]

## The enums and the value classes

Ruled for stage 1 on 2026-12-02, from what the builder asked before coding.

| Enum | Cases |
|---|---|
| `TextureFormat` | `RGBA8`, `BGRA8`, `DEPTH_STENCIL` |
| `TextureUse` | `TARGET`, `SAMPLED` |
| `BufferUse` | `VERTEX`, `INDEX` |
| `ShaderStage` | `VERTEX`, `FRAGMENT` |
| `LoadAction` | `CLEAR`, `LOAD` |
| `BlendFactor` | `ZERO`, `ONE`, `SOURCE_COLOR`, `ONE_MINUS_SOURCE_COLOR`, `DESTINATION_COLOR`, `ONE_MINUS_DESTINATION_COLOR`, `SOURCE_ALPHA`, `ONE_MINUS_SOURCE_ALPHA`, `DESTINATION_ALPHA`, `ONE_MINUS_DESTINATION_ALPHA` |
| `BlendOperation` | `ADD`, `SUBTRACT`, `REVERSE_SUBTRACT`, `MIN`, `MAX` |
| `CompareFunction` | `NEVER`, `LESS`, `EQUAL`, `LESS_OR_EQUAL`, `GREATER`, `NOT_EQUAL`, `GREATER_OR_EQUAL`, `ALWAYS` |
| `StencilOperation` | `KEEP`, `ZERO`, `REPLACE`, `INCREMENT_CLAMP`, `DECREMENT_CLAMP`, `INVERT`, `INCREMENT_WRAP`, `DECREMENT_WRAP` |
| `PrimitiveKind` | `TRIANGLE_LIST`, `TRIANGLE_STRIP` |
| `VertexFormat` | `FLOAT`, `FLOAT2`, `FLOAT3`, `FLOAT4`, `UBYTE4_NORMALIZED` |
| `VertexRate` | `VERTEX`, `INSTANCE` |
| `IndexFormat` | `UINT16`, `UINT32` |
| `SamplerFilter` | `NEAREST`, `LINEAR` |
| `SamplerAddress` | `CLAMP_TO_EDGE`, `REPEAT`, `MIRRORED_REPEAT` |
| `Feature` | `COMPUTE` |

* **No "don't care" load.** One of the four cannot leave a target's old pixels undefined on the platform it is built for, and clearing costs nothing where discarding would help.
* **No lines and no points.** How wide a line is and how its edge is smoothed differs across the four; a 2D engine draws a line as triangles.

| Value class | What it holds |
|---|---|
| `TextureSpec` | width, height, `TextureFormat`, the list of `TextureUse`, the sample count |
| `BufferSpec` | length in bytes, `BufferUse` |
| `SamplerSpec` | the filter when shrunk and when enlarged, the address mode across and down |
| `ShaderCode` | the stage, the count of texture slots and of uniform-block slots, a `ShaderSource` keyed by language name |
| `ShaderSource` | the code in one language and its entry point |
| `VertexLayout` | the vertex buffers, each a stride in bytes and a `VertexRate`; the attributes, each a location, the buffer it reads, a `VertexFormat` and a byte offset |
| `BlendSpec` | a source and a destination factor for color, the same for alpha, one `BlendOperation` |
| `StencilSpec` | one `CompareFunction`, a read mask, a write mask, and for the front and for the back face the operation on fail, on depth fail and on pass |
| `PipelineSpec` | the vertex and the fragment `Shader`, the `VertexLayout` and the color `TextureFormat`, all four stated; then a `BlendSpec` or none, a `StencilSpec` or none, whether color is written, the `PrimitiveKind`, the sample count |
| `PassSpec` | the color `Texture`, its `LoadAction` and clear color; the texture a multisampled color target is resolved into, or none; the stencil `Texture` or none, its `LoadAction` and clear value |

* **Instances are in from the start.** A buffer read once for each instance is how a 2D engine draws many shapes in one call, and adding it later would change every pipeline's layout. `draw()` takes the vertex count, the instance count and the first vertex.
* **Whether color is written** is in the pipeline because filling a path through the stencil has a pass that writes the stencil and no color.
* **A multisampled target is resolved in the pass,** since a multisampled texture can be neither sampled, presented nor read.
* **The stencil's reference is the pass's,** set with `stencilReference()`. There is no depth test and no depth write: the packed format's depth is not used by a 2D engine.
* **No culling. The front face is the one wound counter-clockwise as seen on the target with its first row at the top;** each driver sets its API so that holds.

## Ruled from the four extensions

Every method and every enum case of the contract was read against each extension's stubs on 2026-12-02, before the drivers were built.[^mapping] What the reading settled:

* **Clip space, a target and a texture have one orientation on every driver.** +Y of clip space is up. A target's first row is its top. The texture coordinate (0, 0) is the first texel of the first row, in a texture that was uploaded and in one that was drawn into alike. This is Metal's own and SDL's.[^sdlcoords] The Vulkan driver holds it with a viewport of negative height, as SDL does on Vulkan. OpenGL has no call for it on either platform it is built for, so its driver states one more rule of its GLSL, beside the slot names: the vertex stage ends by negating `gl_Position.y`. It is the line a cross-compiler writes for OpenGL, and the shader service will write it. Nothing is then flipped to read, and the copy into a window is flipped once.
* **The entry point is each language's.** GLSL's is always `main`, and Metal's language has no function of that name: `ext-sdl3`'s own suite names `run` for Metal and `main` for SPIR-V.[^entry] `ShaderCode` holds, for each language, a `ShaderSource`: the code and its entry point.
* **A pipeline is for the shape of pass it states:** its color format, its sample count, and a stencil target when it has a `StencilSpec` and none when it has not. `RenderPass::pipeline()` refuses a pipeline in a pass of another shape, by name. A pipeline that leaves the stencil alone in a pass that has one says so: `ALWAYS`, `KEEP` on both faces, a write mask of 0. Three of the four fix this when a pipeline is made, and so does WebGPU; a driver makes its pipeline in `Device::pipeline()`, so code a card refuses is refused there and not in the middle of a pass. Vulkan also fixes whether the pass resolves, and its driver makes that second pipeline the first time a pass asks for it.
* **Code a card refuses is one refusal for all four:** `GpuException::shaderRefused()` and `pipelineRefused()`, carrying the library's own text. No driver has an exception class for it.
* **Vulkan's pass is recorded and run at `end()`.** The values of a draw's uniform block reach a buffer by `vkCmdUpdateBuffer` and no other bound call, and Vulkan does not take that call inside a render pass. The driver's `RenderPass` keeps its calls; at `end()` it writes every block, begins the pass and issues them. wgpu records a pass and runs it at its end too.
* **`present()` never scales.** A place's image has the size its owner gave the place, and the copy takes what fits, from the first texel of the first row. This holds on all four: a lent place's size is its owner's, and no driver changes it.
* **A stencil target and a multisampled target are never sampled.** `TextureSpec` refuses `SAMPLED` with `DEPTH_STENCIL` and with more than one sample. On OpenGL both are renderbuffers.
* **`pixels()` takes a stride that is a whole number of pixels,** since three of the four count a row in pixels; another is refused by name. **`stencilReference()` takes 0 to 255,** and another is refused. **A scissor is cut to the target** by the driver.

**What it changes in stage 1 as built:** `ShaderCode` and the new `ShaderSource`; `TextureSpec`'s refusal; `GpuException::shaderRefused()`, `pipelineRefused()`, `pipelineNotForPass()` and `strideNotInPixels()`; the docblocks of `RenderPass`, `CopyPass` and `SwapTarget`; the fake driver and its tests.

## Features

A device says what its card and its API can do; an engine reads that and decides. The component decides nothing.[^study]

| | Metal | Vulkan | OpenGL | SDL's GPU API |
|---|---|---|---|---|
| Compute shaders | the API has them; `ext-metal` binds none yet | bound | none in the API on either platform it is built for | bound |

* `Feature::COMPUTE` is in the contract from the start, because one of the four can never answer yes.
* `ext-metal` gains its compute calls when the first engine that needs compute is built, in that engine's stage.

# A shader with no cross-compiler

**Proposed.** A shader is handed to a device as `ShaderCode`: the stage, how many slots it uses, and the code once for each language with its entry point, keyed by the language's name. `Device::languages()` names the languages its driver takes, the one it wants first. A device handed code in none of its languages refuses it. Topside names no language: the names are the drivers', as an engine's name is.

* **Why per language:** it is SDL's position, and it is the seam the shader service joins at. When the service exists it fills the same `ShaderCode` from one source, and no driver changes.[^sdlgpu]
* **What a shader binds is said by slot.** Each stage has numbered slots for its textures with their samplers, and numbered slots for its uniform blocks. `ShaderCode` carries the count of each for its stage and nothing else. SDL's GPU API describes a shader this way, and runs on Vulkan, Metal and Direct3D 12 with it.[^sdlgpu][^sdlstub]
* **How a slot is spelled in a language is the driver's to state,** in its own knowledge bundle, as SDL states its own: the index for Metal, the set and binding for SPIR-V, the name for a language that binds by name. `ShaderCode` carries no name and no index of any one API.
* **Two drivers that take one language spell a slot the same way,** the way SDL's GPU API states it, so one file serves both and the debt below is written three times and not four. For SPIR-V that is a set for each stage's textures and a set for each stage's uniform blocks. For Metal's language it is a texture and its sampler at the slot's index, a uniform block at the slot's buffer index, and vertex buffer 0 at buffer index 14, the next at 15, and so on.[^sdlheader]
* **Two drivers that take one language give it one name,** in the table below. The names are the drivers'; topside holds none.
* **Metal's code is text,** compiled when the shader is made: the offline compiler ships only with the full developer tools.

| Language | Its name | Drivers that take it |
|---|---|---|
| Metal's shading language, as text | `msl` | Metal; SDL's GPU API on macOS |
| SPIR-V | `spirv` | Vulkan; SDL's GPU API on Linux |
| GLSL for desktop OpenGL, at the version the driver states | `glsl` | OpenGL on macOS |
| GLSL for OpenGL ES, at the version the driver states | `essl` | OpenGL on Linux |

# How a frame reaches a place

**Proposed.** An engine always draws into a texture of its own. Presenting is one more step, the driver's: it copies that texture into the lent place's next image, on the card, and shows it. No memory is touched.

```php
$target  = Gpu::target($surface->lend($form));         // the same SwapTarget for the same place, while it lives
$device  = $target->device();                           // the device whose textures this place can show
$texture = $device->texture(new TextureSpec($width, $height, $target->format(), [TextureUse::TARGET]));
// ... the engine draws into $texture ...
$target->present($texture);                             // true when shown; false when the place has no image to give
```

**Why the engine does not draw into the place's own image.** Three things the Engines design already holds an engine to cannot be kept there.[^engines][^review]

| What Engines requires | What a place's image does |
|---|---|
| A frame keeps the last draw, so a driver redraws only what changed (`LAST_DRAW`), or keeps a backdrop (`BACKDROP`) | the images rotate: the next one is two or three frames old |
| A frame the kernel drops is never shown | on SDL's GPU API and on Metal the image is shown by the same submit that draws it, before the kernel has answered |
| A frame can always be given as `PixelMemory` | a place's image is, by default, one that cannot be read |

Godot does the same: it renders offscreen and a final pass copies the result to the swap chain, skipped when the window has none.[^godot] The copy is on the card and is measured for each driver at its stage.

* **`present()` is whole.** It acquires the place's next image, copies the texture in, and shows it, in the driver's own order.
* **It answers false, and shows nothing, when the place has no image to give:** hidden, no size, mid-resize. Nothing was acquired. An image once acquired is always shown, and a failure after an image is acquired is a `GpuException`.
* **`SwapTarget::format()` is the format a texture is presented in.** A copy on Metal does not change byte order and OpenGL has one color format, so the engine makes its frame's texture in the place's format. `present()` refuses a texture in another format, and a texture of another device.
* **There is no `resize()`.** A place's image has the size its owner gave the place, and the copy takes what fits and never scales. This holds on all four: a lent place's size is its owner's, and no driver changes it.
* **A driver recognizes a place by its native handle,** not by the PHP object that carries it: `Gpu::target()` answers the same `SwapTarget` for the same layer, window or context while it lives, and holds it weakly, so a closed window's target goes with it.

## What each driver takes

A lent place is in the driver's own extension's types. The target's package and the driver's package both use that extension, and topside carries the form as a class name and never reads it. The places design already gives each stager's kinds of surface to the stager's own package, with the extension in its `suggest`.[^places]

| Driver | The form it takes | Its device | Bound today |
|---|---|---|---|
| Metal | `CAMetalLayer`, of `ext-metal`. The driver sets its device and its pixel format on the layer | one for the process | yes |
| Vulkan | the surface's create-info, of `ext-vulkan`: the lender fills it with its native handles and the driver makes the surface on its own instance. On macOS that is `VkMetalSurfaceCreateInfoEXT` | one for the process | macOS yes. The Linux create-infos are bound with the first Linux lender |
| OpenGL | the context the window's owner made, of `ext-opengl`, lent while it is current: `CGLContextObj` on macOS, `EGLContext` on Linux. The driver reads the display and the surface that are current with it | one for each lent context | yes |
| SDL's GPU API | `SDL_Window`, of `ext-sdl3`: the device claims the window | one for the process | yes |

* **For three, the device comes first and presents into many places.** This is how SDL's GPU API, wgpu and Godot do it.[^study] `SwapTarget::device()` answers that one device.
* **For OpenGL, a device is a context.** A context belongs to its window, and what one context may share with another is fixed when it is made, by whoever makes it; a window library shares only among its own windows.[^review] So `SwapTarget::device()` answers a device on the lent context, and `Gpu::device()`, with no place, answers one on a context of the driver's own with no window. The driver makes a device's context current before each call on it and puts back the one that was current, and a `release()` after the context is gone calls nothing.
* **An OpenGL place is the context with what it draws to.** On Linux a context can draw to more than one window, so the place is the context together with the surface that was current with it when it was lent. On macOS it is the context, and its lender keeps one drawable for each context it lends.
* **What an engine made on one device is not on another.** It keeps its shaders, pipelines and textures by device, held weakly so they go with the device, and makes and uploads them again for a device it has not met. This holds for every driver and is what OpenGL needs.
* **Vulkan's device is made before any surface exists.** At a place, the driver asks whether its queue presents there and refuses by name when it does not.
* **`DrawingSurface::lend()` answers the same object for the same place while the place lives.** This is added to its docblock. It is what lets `Presenter` keep a frame; a lender that does not costs a new frame each draw and nothing else, since the driver knows the place by its handle.
* **Which targets lend which form** is the lending side, built after this phase, each kind in its stager's or toolkit's package. The first is the Metal layer of the AppKit stager.

## Reading back into memory

`Device::read(Texture, FormatSpec)` answers a `PixelMemory` of the texture's pixels: top row first, in memory the driver's own library allocates, owned by an object of the driver's that keeps that memory mapped for as long as it lives. It is for an embedded panel, a canvas whose toolkit shows memory and nothing else, and a test that reads chosen pixels.

* **`Device::reads(TextureFormat, FormatSpec)` says whether a texture of that format is read back in that byte order.** Three of the four read the byte order of the texture and no other; desktop OpenGL reads either, and OpenGL ES one. A destination that wants another gets it from a converter in the pipeline, as with every engine.
* **Premultiplied or straight is the engine's to state,** since it is what its shaders wrote. `reads()` answers by byte order alone, and `read()` states in the `PixelMemory` the alpha kind it was asked for. An engine that gives straight alpha does it with a pass of its own into a second texture: taking the alpha back out is drawing logic.
* **Each of the four already binds a way** to copy a texture into memory it owns and give that memory's address.[^extensions] No driver flips to read: a target's first row is its top on all four.

# How an engine sits on it

No signature in `Surface\Contracts\Engines` changes.

| The engine's answer | What it is on a card |
|---|---|
| `takes()` | its driver's `takes()`: the forms of place it presents into |
| `draws()` | empty: it draws into no lent pixel memory |
| `frame(DrawingSurface)` | a texture of its own: on the lent place's device and in its format when a place is lent, else on `Gpu::device()` |
| `Frame::gives()` | `Texture` and `PixelMemory` always; `SwapTarget` too over a lent place |
| `makes()` | the formats its device reads its frame's texture as, with the alpha kind its shaders write |

* **The target presents.** A target that lent a place asks the response's frame for its `SwapTarget` and its `Texture` and calls `present()`. A dropped frame is not presented, as today, and nothing was shown or acquired for it.
* **`LAST_DRAW` and `BACKDROP` hold as they do for a CPU engine,** because the frame's texture is the engine's and is kept.
* **An engine made for a device that lacks a feature it needs** refuses to be made, naming the feature and the driver.

**What it changes in what is built.**

* `Presenter` makes a frame on every draw for a surface that lends anything, which was written for lent memory. For a surface that lends a place on a card, it keeps the frame while the size, the scale and the lent object are the same, and makes a new one, releasing the old first, when any differs. This closes the question the Engines reviewer left open when `Presenter` was read.
* The abstract canvas and the abstract staged window show a frame by its `SwapTarget` when the response's frame gives one. `Surface\Contracts\Gpu` is in `venusian-surface/contracts`, which both already require.
* `DrawingSurface::lend()`'s docblock gains the sentence above.

# The test engine and the test application

**Proposed.** An engine written by hand, registered by a test application from its own provider, as an application registers its own. It lives in no package: not in topside, and not in a driver's package.

* **It draws solid-color fills.** How much more of a list it draws is decided at its stage; what it leaves out it reports, as every engine does.
* **It gives straight alpha when a surface asks for it,** with the pass named above, because one toolkit's canvas takes straight alpha and nothing else.
* **Each driver's own suite needs no engine.** It makes a texture, runs a pass with a shader in its own language, and reads chosen pixels back. No driver's suite presents: a suite runs the same with no screen, and showing a frame needs one. Presenting on all four first runs in the test application.
* **A driver's suite uses ext-posi, and the package does not.** Angel, 2026-12-02: "you can use the ext-posi in your testing suite only and make that clear in the readme". It allocates and writes the memory a test hands over as an address, and reads the bytes of a pixel at the address `read()` answers. It is in the package's `require-dev` and `suggest`, never in its `require`; the README says the suite needs it and the package does not; a test that needs it is skipped with a message that names it where it is not loaded. This is how `ext-raven` declares it.
* **The test application proves presenting on all four.** An application may use two extensions where a package may not: it makes a window with a windowing library, hands its layer, context or surface to the driver as the lent place, and shows the test engine's frame on glass with no memory in between. This is what the lending kinds do later, inside their own packages.
* **On the stagers and canvases as built,** which lend nothing and show memory, the test engine is shown by reading back. That proves `read()` on every target and is not how an application presents.

# Bindings this design adds

Each is a call or a constant of the library's own that the extension does not bind today.[^review] No extension gains a helper: `ext-vulkan`'s own rule is that it has none, and that host data moves through `vkCmdUpdateBuffer` and the host image copy calls, which is how its driver uploads. They are bound in the stage that needs them, and their `bindings.json` entries are asked of Angel then.

| Extension | What is bound | For |
|---|---|---|
| `ext-metal` | a render encoder's vertex-stage texture and sampler setters; the blit encoder's copy from a buffer into a buffer; the indexed draw that takes an instance count | a vertex shader that reads a texture; `upload()`; `drawIndexed()` with instances |
| `ext-opengl` | sampler objects (`glGenSamplers`, `glBindSampler`, `glSamplerParameteri`, `glDeleteSamplers`); `GL_FRAMEBUFFER_UNDEFINED`; `glVertexAttribDivisor`, `glDrawArraysInstanced`, `glDrawElementsInstanced`; the constants of the enums' cases it lacks (`GL_SRC_COLOR`, `GL_ONE_MINUS_SRC_COLOR`, `GL_DST_COLOR`, `GL_ONE_MINUS_DST_COLOR`, `GL_DST_ALPHA`, `GL_ONE_MINUS_DST_ALPHA`, `GL_FUNC_SUBTRACT`, `GL_FUNC_REVERSE_SUBTRACT`, `GL_MIN`, `GL_MAX`, `GL_LEQUAL`, `GL_GREATER`, `GL_GEQUAL`, `GL_INCR`, `GL_DECR`, `GL_REPEAT`, `GL_MIRRORED_REPEAT`, `GL_LESS`) | `Sampler` as its own object; knowing a lent context has no image on macOS; instances; every case of the enums |
| `ext-vulkan` | `vkResetDescriptorPool`; `vkCmdCopyBuffer` | a pass that binds for each draw. `vkCmdCopyBuffer` was written before the reading showed that `vkCmdUpdateBuffer` carries `upload()` alone; it lands as the plain call it is, and the driver does not use it |
| `ext-sdl3` | `SDL_BindGPUVertexSamplers`; `SDL_memcpy` | a vertex shader that reads a texture; `upload()` |

# Shaders are a debt

The debt of the Engines design stands.[^engines] Every shader this phase writes is written by hand once for each language, three times in all, and is listed here and in its package's knowledge bundle with its language and how it is compiled. The table is filled as the stages add files.

| File | Language | Belongs to | Compiled |
|---|---|---|---|
| `tests/Shaders/suite.metal` | Metal's shading language (`msl`) | `jovian/venusian-metal`, its suite | from its text, by Metal, when each shader is made |
| `tests/Shaders/suite.metal` | Metal's shading language (`msl`) | `jovian/venusian-sdl3`, its GPU suite | from its text, by SDL, when each shader is made |
| `tests/Shaders/placed.vert`, `covering.vert`, `solid.frag`, `sampled.frag` | GLSL 4.10 core (`glsl`) | `jovian/venusian-opengl`, its suite | by OpenGL, when the shader is made |
| `tests/Shaders/placed.vert`, `covering.vert`, `solid.frag`, `sampled.frag` | GLSL 450, for `spirv` | `jovian/venusian-vulkan`, its suite | `glslangValidator -V` by hand; each `.spv` committed beside its source |
| `resources/shaders/rects.metal` | Metal's shading language (`msl`) | the test application, its engine | from its text, by Metal, when each shader is made |

# What becomes of the four packages

* **Each driver is built in its package's `src/`.** In `jovian/venusian-metal`, `-opengl` and `-vulkan` that folder is empty: the code, shaders and tests of the earlier attempts are in each package's `deprecated` folders, where Angel put them, and they stay there.
* **`jovian/venusian-sdl3` holds the stager in `src/`,** and gains its driver beside it as a second registration.
* **A driver's stage begins by reading its package as it stands,** commits what Angel has staged there, and brings the package's `composer.json` to the driver's own requires and provider.

# The build stages

1. **Topside:** the contracts, the value classes, the manager, the facade, `config/gpu.php`, and a fake driver of the suite's own.
2. **Metal and OpenGL, together.** They are the two most unlike: one has command buffers and one device, the other has global state and a device for each context. Each: a device, a pass into a texture with a hand-written shader, uploading, reading back. The bindings of both.
3. **Vulkan and SDL's GPU API,** the same, with their bindings first.
4. **The test engine and the test application:** the engine on every driver; presenting on glass on all four, the application lending the place; reading back on each stager and each toolkit's canvas. The copy to a place and the copy to memory are measured for each driver.
5. **Handed to the targets' team:** the kinds that lend, the Metal layer of the AppKit stager first. `Presenter`'s change and the abstract targets' are built here.

Each stage ends with a report: what was built, the test lines, the measurements, the shader table, any binding added.

# Proposals to approve

1. The contracts and their names, in `Surface\Contracts\Gpu` and `Surface\Gpu`.
2. `gpu.default` is `env('GPU_DRIVER')`, null when unset, and null throws when used.
3. A shader is handed over once for each language and binds by numbered slot; each driver states how a slot is spelled in its language; the Vulkan driver's SPIR-V layout is the one SDL states.
4. An engine draws into a texture of its own, and presenting copies it into the lent place on the card.
5. A lent place is in the driver's own extension's types and is known by its native handle. One device for the process on three drivers; a device for each context on OpenGL.
6. `DrawingSurface::lend()` answers the same object for the same place.
7. `Feature::COMPUTE` from the start; `ext-metal`'s compute calls with the first engine that needs them.
8. `Presenter` keeps a frame over a lent place on a card while the size, the scale and the lent object are the same.
9. The test engine lives in a test application, draws solid-color fills, gives straight alpha with a pass of its own, and the application lends the place for the presenting proofs.
10. The bindings in the table, each bound in its stage.
11. The five stages, Metal and OpenGL first.

[^engines]: /design/engines.md: "What a frame holds when it is drawn", the kernel's rules, and "Shaders are a debt".
[^places]: /design/places.md, "The staged window".
[^study]: ../../rendering-study/, the system "bgfx, sokol, wgpu", the proposal's `Surface\Gpu`, and the layer "GPU hardware layer".
[^extensions]: `MTLBlitCommandEncoder` copying a texture to an `MTLBuffer` and its `contents()`; `vkCmdCopyImageToBuffer` and `vkMapMemory`; `glReadPixels` into a mapped buffer; `SDL_DownloadFromGPUTexture` and `SDL_MapGPUTransferBuffer`.
[^review]: The Engines team's three reads, 2026-12-02. The stub lines they rest on: `SDL_AcquireGPUSwapchainTexture` takes a command buffer and `SDL_PushGPUVertexUniformData` takes a string (ext-sdl3 `stubs/SDL_gpu.stub.php` 211, 179); `CGLCreateContext` and `eglCreateContext` take the context to share with (ext-opengl `stubs/CGL.stub.php` 104, `stubs/EGL.stub.php` 409); `vkGetPhysicalDeviceSurfaceSupportKHR` takes a surface (ext-vulkan `stubs/vk_surface.stub.php` 226); `CAMetalLayer::setFramebufferOnly()` and `setPixelFormat()` (ext-metal `stubs/CAMetalLayer.stub.php` 24, 20); `glBlendFuncSeparate` and `glStencilOpSeparate` are bound and their per-face comparison and per-channel operation are not (ext-opengl `stubs/gl.stub.php` 945, 961); `VkMetalSurfaceCreateInfoEXT::$pLayer` and `SDL_Window::pointer()` are the native handles (ext-vulkan `stubs/vk_metal.stub.php` 12, ext-sdl3 `stubs/SDL_video.stub.php` 14).
[^sdlgpu]: https://wiki.libsdl.org/SDL3/CategoryGPU
[^sdlheader]: `SDL_gpu.h`, the notes on `SDL_CreateGPUShader`: the SPIR-V sets for each stage, and for Metal's language "Vertex buffer 0 is bound at [[buffer(14)]], vertex buffer 1 at [[buffer(15)]], and so on."
[^webgpu]: `GPUQueue.writeBuffer()`: the size of the data and the buffer offset are multiples of 4 bytes. https://developer.mozilla.org/docs/Web/API/GPUQueue/writeBuffer ; `vkCmdUpdateBuffer` takes `dataSize` and `dstOffset` in multiples of four, 65,536 bytes at most a call.
[^sdlstub]: `SDL_GPUShaderCreateInfo` in ext-sdl3's `stubs/SDL_gpu_types.stub.php`: `stage`, `entrypoint`, `num_samplers`, `num_storage_textures`, `num_storage_buffers`, `num_uniform_buffers`.
[^godot]: Godot's `servers/rendering/renderer_rd/renderer_compositor_rd.cpp`, `blit_render_targets_to_screen()`, and its rendering architecture page: https://docs.godotengine.org/en/latest/engine_details/architecture/internal_rendering_architecture.html
[^mapping]: Four read-only surveys, one for each extension, 2026-12-02, each claim checked against the stub line it names. Missing for the contract: `ext-metal`'s indexed draw with an instance count (`MTLCommand.stub.php` binds the form without one at line 230); `ext-opengl`'s `GL_LESS`; nothing in `ext-sdl3`; nothing in `ext-vulkan` that its driver uses.
[^sdlcoords]: `SDL_gpu.h`, "Coordinate System": normalized device coordinates run from (-1, -1) at the lower left to (1, 1) at the upper right; viewport and texture coordinates have (0, 0) at the top left; "If the backend driver differs from this convention (e.g. Vulkan, which has an NDC that assumes +Y is down), SDL will automatically convert the coordinate system behind the scenes".
[^entry]: `ext-sdl3`'s `tests/GpuComputeTest.php`: `$info->entrypoint = $metal ? 'run' : 'main';`.
[^old]: `deprecated2/` in `jovian/venusian-metal`, `-opengl`, `-sdl3` and `-vulkan`, counted 2026-12-02: 2,425, 2,587, 2,373 and 4,923 lines.
