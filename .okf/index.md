---
okf_version: "0.2"
---

# venusian/topside

* [Toolkit adapters](architecture/adapters.md) - How a toolkit package plugs in - a provider that registers without building, a driver that makes the session and declares its window class, a session that pumps and settles windows.
* [Window lifecycle](architecture/window-lifecycle.md) - What every toolkit window does the same way - the one close path, confirm-close, close() from code, resize mail, the after-pump settle - and the hooks an adapter fills in.
* [Primitives](architecture/primitives.md) - The TK primitive classes - state and rules shared by every toolkit, the factories, column/row/fixed layout, label and button - and the hooks each adapter fills in.
* [Views](architecture/views.md) - Components that describe a window's content from their state, and the Mounter that turns those descriptions into primitives and changes only what differs after each handler.
* [Sharp](architecture/sharp.md) - Markup views - resources/**/*.sharp.php compiled to Component classes, sharing the Mounter and usable as tags.
* [Menu definitions](architecture/menus.md) - The values a menu bar is written with - MenuBar, Menu, Item, Toggle, Choice, standard items, Shortcut - their rules and transforms, menu mail, and the profiles in config.
* [Menu runtime](architecture/menu-runtime.md) - How a window's bar is worked out, shown and answered, what an adapter implements, and where a bad menu is caught. All four adapters have a bar.
* [Graphics](architecture/graphics.md) - What exists of the Graphics component - the contracts and operand contracts, DrawList, the recorder manager with its php and c drivers, the rules every driver shares, what a driver supplies, and what both drivers measured.
* [Pixel formats](architecture/formats.md) - The format vocabulary - FormatSpec, its parts and their defaults, what it refuses so that one format has one spelling, its palette's rules, equals(), key(), describe(), what its bytes address (granularity() and rowBytes()) and the four named formats.
* [GPU](architecture/gpu.md) - What exists of the GPU component - the contracts of one abstract graphics card, the enums and the value classes, the manager, the facade and the config; the four packages that register a driver, and how a frame drawn on the card is shown.
* [Engines](architecture/engines.md) - What exists of the Engines component - the contracts, the request and the response, the drawing kernel and its pipelines, the rules a pipeline enforces, what a driver extends, the offscreen surface, and the config.
* [Targets](architecture/targets.md) - What exists of the Targets component - the Target contract, the Presenter that draws a list on a target, ShowsDrawList, the pixel muxer's contract, its dither word, its two refusals and its config.
* [Windows](architecture/windows.md) - What exists of the Windows component - the staged window and stager contracts, the abstract StagedWindow with its hooks and the place it lends, WindowManager and the Windows facade, the stager poller on the event loop, the WindowClosed mail, the refusals and the config.
* [Panels](architecture/panels.md) - What exists of the Panels component - PanelIC, the target that is the wire to a display chip: what it asks of a chip, its surface, how present() turns the changed rects into spans of memory for the chip, and what it refuses.
* [Mail](architecture/mail.md) - The signals toolkit windows and primitives post, their names, and who posts each.

# Design

* [Engines](design/engines.md) - The design for the first engines, approved, with revision 2, approved: a frame drawn as a request through middleware to a driver, by a drawing kernel; Blend2D, PlutoVG and ThorVG as drivers, Vulkan and Mindbrix deferred; what an engine and its frame are, how an engine says what it cannot draw, the shader debt, and the stages.
* [Graphics](design/graphics.md) - The design for the Graphics component, approved, with revision 3 (a path gives its memory; the php driver on FFI memory) and revision 2: a recorded frame as a program topside defines, operand contracts, DrawList, a recorder manager and its drivers, and the build stages.
* [The places a frame goes](design/places.md) - The design for Targets, Windows, Panels and the toolkit canvas, a draft written one section at a time: what is agreed so far, and pixel muxing, approved - a format as a FormatSpec, the muxer with its c, php and auto drivers, when it joins a pipeline, how regions survive it, and how it converts.
* [The GPU component](design/gpu.md) - The design for `Surface\Gpu`, approved 2026-12-02: one abstract graphics card with a driver for each GPU API, a shader handed over once for each language, presenting into a lent place and reading back, how an engine sits on it, the shader debt, and the stages.
* [The Typography component](design/typography.md) - The design for `Surface\Typography`, a draft: text laid out once into glyph runs that every engine draws, a catalog, a shaper, a face and a line breaker with a driver each, a typesetter over memory in topside's layouts, `Painter::glyphs()`, the three forms an engine draws a run from, bitmap faces as OpenType files with fixed sizes, the bindings it adds, and the stages.
* [The Typography component, drawing and build](design/typography-build.md) - The second part of that design: the three forms an engine draws a run from, bitmap faces, direction and scripts, topside's own drivers, the bindings it adds, the stages and the proposals to approve.
* [The Typography component, spans](design/typography-spans.md) - The third part of that design, built: stage 9, a text of several fonts and paints set as one paragraph, with every offset a byte of the text given.
* [The Typography component, points and characters](design/typography-points.md) - The fourth part, built: stage 10, the place in a text at a point, where a place is drawn, the boxes of a range, the place before, after, left and right, and the word a place is in.
* [The Typography component, color glyphs](design/typography-color.md) - The fifth part, a draft: stage 11, emoji and other color faces as a form of a run, and the rules every part of stages 11 to 13 is held to.
* [The Typography component, fitted glyphs](design/typography-fitted.md) - The sixth part, a draft: stage 12, glyphs fitted to the pixel grid across the line, by a font's own program.
* [The Typography component, features and lines](design/typography-lines.md) - The seventh part, a draft: stage 13, features, stroked glyphs, justified lines, hyphenated words and vertical text.
* [The Images component](design/images.md) - The design for drawing an image, cut into four parts. Part 1, drawing pixels, a draft to approve, first page: the four parts, its status, the rules it is held to, what mature libraries do, and the path of an image.
* [The Images component, the image and its recording](design/images-recording.md) - Part 1, second page: the `Image` operand, pixels in a format an engine names, its parts, and `Painter::image()` with a reader contract of its own.
* [The Images component, engines](design/images-engines.md) - Part 1, third page: how each CPU library and an engine of shaders draws an image's pixels, each row traced through the library's draw path, `ImageEngine` and `ImageCapability`, and what is left out.
* [The Images component, the component and the build](design/images-build.md) - Part 1, fourth page: the converter role, `Surface\Images`, what `ext-drawlist` gains, what is refused, the house rules, the tests, the stages and the proposals to approve.
* [The Images component, files, an earlier draft](design/images-files.md) - Parts 2 to 4 as first written: the decoder role, PNG and JPEG, and opening a file. Not traced and not for approval.
* [Menu bars](design/menus.md) - The design for menu bars, approved 2026-11-22 - definition DTOs, the runtime that shows them, how a window's bar is chosen, standard items, mail, the build stages, and the approved proposals.

# Runbooks

* [Testing](runbooks/testing.md) - The Pest suite in a workbench built from tracked files, beside the local framework as a path repository; zhp with pcov off, and CI.

# API

* [Config](api/config.md) - config/toolkits.php, config/graphics.php, config/engines.php, config/gpu.php, config/targets.php, config/windows.php and config/presentation.php keys - which toolkit runs, which recorder records, which engine draws and the middleware every pipeline runs, which GPU driver gives the device, the muxer and its dither, which stager opens staged windows, the first window's size.
