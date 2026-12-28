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

- `clipSpace()` tells the caller, whose shader does its own transform, whether y runs down and whether depth runs from 0 to 1 or from -1 to 1.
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
