---
type: Module
title: Shader sets and compiling
description: A shader set is what a package that owns shaders ships; ShaderCompiling answers a stage in the language a painter reads; ShaderPainter is the base a graphics language's package extends to draw the fifteen commands with a set's shaders.
resource: src/Surface/Painting/Shading/
tags: [painting, shaders, compiling]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-17T23:30:00Z }
sources:
  - id: design
    resource: designs/painting-shaders.md
    title: Painting shaders design
  - id: contracts
    resource: src/Surface/Contracts/Painting/Shading/
    title: Shading contracts
  - id: compiling
    resource: src/Surface/Painting/Shading/ShaderCompiling.php
    title: ShaderCompiling
  - id: painter
    resource: src/Surface/Painting/Shading/ShaderPainter.php
    title: ShaderPainter
  - id: meshes
    resource: src/Surface/Contracts/Painting/Shading/DrawsMeshes.php
    title: DrawsMeshes
---

# What ships

Topside ships no shaders, and names no shading language: a language is a string a package reads.[^design] A package that owns shaders registers a `ShaderSet` in `ShaderSetRepository`.

| Type | Holds |
|---|---|
| `ShaderSource` | `language`, `stage` (`VERTEX`, `FRAGMENT`), `code`, `entry`, and `bindings`: the name of the block or sampler at each binding, for a language with no binding numbers of its own, where a painter binds by name |
| `Shader` | a name, a `ShaderRole` or none, a portable source for each stage, and any source written by hand, by language |
| `ShaderSet` | a name and its shaders; `filling($role)` answers the last shader that names the role |
| `ShaderRole` | `COVERAGE`, `SOLID`, `LINEAR_GRADIENT`, `RADIAL_GRADIENT`, `IMAGE`, `MASK`: the jobs the drawing commands need a shader for |

A shader with no role is drawn by its owner through `DrawsMeshes`, with a `VertexLayout` of its own.[^contracts]

A shader with a `COMPUTE` stage draws nothing. Its owner runs it through `Computes`, which a painter is when its package extends `ComputingPainter`: on buffers the painter keeps, in order with the frames and draws around it. `reading()` answers a `ReadBack`, a promise with no event loop behind it: `settled()` looks at the library, and `wait()` waits for it where the painter runs. The memory it lends is good until the buffer is read back again.

# Compiling

`ShaderCompiling::source($shader, $language, $stage)` answers, in this order: the source written by hand for that language, the portable source as it is when it is in that language already, the portable source compiled.[^compiling]

- A `ShaderCompiler` driver states its `conversions()` and compiles one source to one language. Its package adds it to `ShaderCompilerManager`; `config.painting.compilers` (env `SHADER_COMPILERS`) names the drivers used, in order.
- A route is one driver before a chain of two, two before three, the driver named first among equals, and is chosen once for each pair of languages.
- A source is compiled once for each language and kept while the source object lives.
- What a source compiled to is kept for the next boot by `ShaderCache`, in the folder `config.painting.shader-cache` names (env `SHADER_CACHE`, `storage/framework/shaders`; empty turns it off). An entry is named by a hash of the source, the target and each compiler's `NamesItsBuild::build()` and class file, so a change is another entry. A driver without `NamesItsBuild` is never kept. A test of compiling itself sets the key to null.
- Null is answered and logged for: no source for the stage, no route, a named driver no package added, and a refusal, which is logged with the compiler's own `refusal()`.
- `ShaderCompiling::close()` has each used driver let its library go; the kernel calls it after the painters are released.

# The shader painter

`Surface\Painting\Shading\ShaderPainter extends CommandPainter` is the base a graphics language's package extends. It holds no shader and knows no graphics language; the package writes its hooks (target, offscreen, texture, mesh, memory, pass, draw, copy, show, read).[^painter]

- It draws into a target of its own that keeps its pixels between frames. `prepareOn($surface)` makes it on the surface's handle and `end()` shows it; `prepare()` makes it offscreen and `end()` copies it into memory. A surface whose generation changed is prepared on again at `begin()`, and the whole frame is repainted.
- **Text.** A run given as an outline is filled as a path. A run a library set is drawn from a mask: `config.painting.text` names the painting library that sets text when `painting.default`'s added no text setting driver (`TextSettingManager::getDefaultDriver()`), and that library's own painter, reached through `PaintingLibraryConnectionBridge::library()`, draws the run in white through the run's transform into memory the size of the run's box plus an em. The memory is uploaded once (`MaskImage`) and laid down with the `MASK` role with no transform. `GlyphMask` keeps a mask for each way a run is drawn; unused ones are freed as a frame begins. On a thread or worker process the text library's providers are registered on the painting side from `text_bridge_class` in the boot values. A colour glyph is drawn in the run's colour.
- A path's fan is marked in the stencil with the `COVERAGE` shader and its bounds covered with the source's role. A stroke is outlined (`StrokeOutliner`) to polygons that all wind one way and filled by the non-zero rule. Paths are flattened to a quarter of a pixel and kept for each power of two of the scale (`FlattenedPath`).
- Clip rectangles are the scissor. Clip paths and layers are second targets laid down with `IMAGE`. A mask with a colour is one `MASK` draw; with another source, a second target kept where the mask's alpha is.
- `NORMAL`, `SCREEN` and `ADD` are blend factors; every other mode is `NORMAL`, logged once.
- Every role's shader gets a position in pixels, a point in user space, `PaintBlock` (432 bytes, std140) and one image.
- A role no set it holds fills, or whose shader did not compile, draws nothing and is logged once.

# A caller's meshes: depth, facing, indices

A shader with no role is drawn through `DrawsMeshes`. As it always was, a draw is made in the order it is asked, every triangle, with no depth. What a caller may now add to a draw, each refused and logged by a painter whose package cannot:[^meshes]

| A caller gives | It does |
|---|---|
| a `DrawState`: a `DepthCompare`, whether depth is written, a `CullMode`, a `Winding` | tests and writes depth, and leaves out triangles by the way they face. `Winding` is the order a front-facing triangle's corners run in, in the picture as it is shown |
| `indices($data, IndexFormat)`, then `draw(..., indices: $indices, first: $n)` | draws `$vertices` indices from `$first`, each naming a record of a mesh that steps by vertex |
| `mesh(MemorySpan, $layout)`, `indices(MemorySpan, ...)` | uploads from an address by the library; PHP reads none of it |
| `update($mesh_or_indices, $data, $first)` | writes over records in place; nothing grows. In a frame the open pass is ended and the next draw opens it again without clearing |
| a `TextureBinding` in a draw's textures | reads that texture with the filter and spread given; one given bare is read smooth and held at its edge |

- `clipSpace()` tells the caller, whose shader does its own transform, whether y runs down and whether depth runs from 0 to 1 or from -1 to 1. The depth answer is for a shader written by hand in the library's language: a portable shader writes 0 to 1 for every library, and its compiler maps that.
- **Depth is asked for by the application**: `config.painting.depth` (env `PAINTING_DEPTH`, false). A draw that tests or writes depth while it is off is refused, logged once.
- **A package says what its library can do** through hooks that answer "cannot" until they are written: `takesDrawState()`, `clipSpaceDepthFromZero()`, `makeMeshFrom()`, `makeIndices()`, `freeIndices()`, `writeMesh()`, `writeIndices()`. No hook that existed changed its signature, so a package made before these paints exactly as it did.
- A package that takes a draw's state gives its targets depth when `asksForDepth()` on its bridge is true, and clears it to the far value wherever a pass clears colour.
- `ShaderDraw` carries the state, the index data, its format and the first index, after the fields it had, each defaulting to the draw as it was.
- Index data is kept and freed as a mesh is: weakly, swept at the next frame once nothing holds it, freed at release.

`Surface\Painting\Testing\RoleShaders::set($language)` answers a plain shader for each role, from GLSL 450 sources in `Testing/Shaders/`, for a package to check the painting scenes with. No provider registers it, and the caller names the language.

`Painting::painter()` hands each set `config.painting.shaders` names to a new painter, whole or lazily; `ConnectPaintingShaders` stops the boot when one is not registered.

[^design]: Painting shaders design
[^contracts]: Shading contracts
[^compiling]: ShaderCompiling
[^painter]: ShaderPainter
[^meshes]: DrawsMeshes

# A caller's targets: size, colours, depth, samples

**Data.** `data($bytes, DataFormat, $width, $height)` uploads whole numbers in rows, by string or by address: `UBYTE`, `UBYTE_4` or `SHORT`. The bytes fill every row exactly. A shader declares an integer sampler and reads with `texelFetch`, in either stage; a filter or spread given with it is ignored. `update()` replaces whole rows from a row on, in order with the draws around it. It is for tables: a palette, a color lookup, a height map, a file's records.

`offscreen($width, $height)` makes a target shaped like the frame. `target(TargetShape)` makes one of the caller's own shape. Its shape owes nothing to the frame's, so, like a mesh, it is kept until the painter is released: preparing the painter again, for a window that was resized or moved to another display, leaves it as it is. A frame-shaped `offscreen()` and the capture are let go when the painter's own target is remade.

| `TargetShape` | Says | Default |
|---|---|---|
| `width`, `height` | its size in pixels | |
| `colors` | a `TextureFormat` for each colour a draw writes: `BGRA_8` premultiplied as the frame is, `RGBA_16_FLOAT` keeping values past 1 and below 0, `R_8` one channel | one `BGRA_8` |
| `depth` | whether it has depth, whatever `painting.depth` says of the frame | false |
| `reads_depth` | whether a later draw reads that depth as a texture | false |
| `samples` | 1 or 4 | 4 |

- **`Target`** answers `color($index)` and `depth()`, each a `Texture` a later draw binds. A fragment shader's output at location N is written to colour N, and a draw's blend applies to every colour it writes.
- **`into($target, $draw, $keeps)`** takes a `Target` as it takes an offscreen's texture. It clears the target as it enters; with `$keeps` the pass loads what the target holds, so a target is drawn into again and added to.
- **Refused, logged, answered null:** a size below one or past what the library holds; no colour, something that is no format, or more colours than the library writes in a pass; samples other than 1 or 4; more than one colour, or depth that is read, with four samples; depth that is read without depth; a package whose library makes no such target.
- **Refused in a draw:** a depth test or write into a target without depth; a texture of the target being drawn into; a texture the painter no longer holds: an offscreen or a capture from before the painter was prepared again, and anything after it is released.
- **`capture()`** is of the frame and answers null while draws go into a target of the caller's own.
- **A package** answers `targetLimits()`, the largest side and the most colours its library reports, and writes `makeShapedTarget()`, `freeShapedTarget()`, `shapedTargetColor()` and `shapedTargetDepth()`. Each has a default that refuses, so a package from before this paints as it did. `beginPass()` is handed the target the package made, and the package draws into it with pipelines made for its formats and samples. Every such target carries a stencil, so the drawing commands fill paths in it.

# Showing a whole frame

A frame on a surface ends by closing its last pass and calling `show()`, which a package answers by copying the finished picture onto the surface. A package may instead finish a whole frame straight onto the surface:

- **`finishOnSurface($target): bool`** is asked when the frame was begun whole, the painter is on a surface, and the frame's last pass is still open on the frame's target. True means the package ended that pass by resolving its samples into the surface's own picture and showed it. False leaves the pass open and untouched; the base closes it and calls `show()`, which is also what a package that does not write the hook gets.
- **`endsOnSurface(): bool`** is for a library that must be told where a pass resolves as the pass is opened. Inside `beginPass()` it says whether the pass being opened is on the frame's target, in a whole frame, on a surface, and so may be the one the package is asked to finish.
- **The target keeps its samples,** so a later frame of changed rectangles draws over what was there. A frame of changed rectangles, a frame in memory, and a frame whose last pass was on another target end as they always did.

# Whether a shown frame waits for the display

`PresentSync` has three ways: `SYNCED`, a shown frame waits for the display's next refresh; `IMMEDIATE`, it is shown at once and may tear; `LATEST`, it does not tear and the newest takes the place of one still waiting.

- **A shader painter is a `SyncsFrames`:** `sync()` and `setSync($sync)`. It is apart from `PaintsSurface`, which a painter outside this base implements as it stands.
- **Synced is what every library shows unasked,** so with `config.painting.sync` at its default nothing is asked of a package.
- **`config.painting.sync`** (env `PAINTING_SYNC`) is asked for the first time a painter is prepared on a surface. A way the library or the surface has not keeps synced and is logged.
- **A package answers `applySync($sync)`**, false from one that does not write it. It is asked again each time the painter's target is made on a surface, since what it set may have been made anew.
- **A painter in memory has no sync.**
- **`RoutedPainter::syncing($sync)`** answers a promise and never waits. The worker's twin is `syncing()`, and the painting side's message is `sync`.
- **`RoutedPainter::sync()`** is the way the painting side last said its painter shows frames: its answers to a prepare on a surface and to `sync` both carry it, and the worker keeps it as `shows($name)`. So a way config asked of the painter, which the loop never asked for, is read here too.

# Leaving a surface

A shader painter is a `LeavesSurfaces`: `leaveSurface()` frees its frame target, calls the package's `forgetHandle()` for whatever else it kept on the surface's native handle between prepares, and leaves the painter unprepared. It keeps its compiled programs, meshes, textures and its own targets, and can be prepared again on any surface or in memory.

- **A painter registers with the surface it is prepared on** when the surface is an `AnnouncesLeaving`, and takes the registration back when it is released, prepared elsewhere, or has left.
- **On the loop** it leaves in the call. **A routed painter** asks the painting side with `leaving()`, by promise: the worker's twin is `leaving($name)` and the painting side's message is `leave`. A frame sent before it is painted first.
- **A painter in a worker process** is never on a surface and answers false.
- **A package writes `forgetHandle()`** only when it keeps something on the handle that `freeFrameTarget()` does not free.

