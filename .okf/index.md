---
okf_version: "0.2"
---

# venusian/topside

The Venusian visual output framework at 0.12.5: windowing, drawing surfaces, command buffers, painters and UI toolkits, with each library supplied by a `jovian/topside-*` package. Read this index first and open only the concepts a task needs. Every concept is `status: draft` until a person verifies it.

# Orientation

* [venusian/topside](orientation/package.md) - The package at 0.12.5: split components, requirements, provider, config files, target outputs and the jovian packages.

# Core

* [WindowedMVCApplication and WindowStageApplication](core/kernel.md) - The toolkit and staged kernels a windowed app extends: bootstrappers, startup → activate → loop → shutdown, quit and widget mail wiring.
* [Application shells](core/shells.md) - WindowedShell, ToolkitShell, ActorStageShell: library choice, online, opening main, releasing.
* [Console commands](core/console.md) - sharp:cache, make:controller, make:middleware, and why each is bound.

# Windowing

* [Windowing bridge](windowing/bridge.md) - WindowingEngine, the repository, one online mark and loop resource per library, commit turns, poller and sleepers.
* [Windows](windowing/window.md) - Staged versus open windows, provisioning states, the hosted surface, notices.

# Drawing

* [Drawing surface](drawing/surface.md) - DrawingSurface and SurfaceHost, geometry and backing, pixel and shader kinds, generation.
* [Frame pacing](pacing/frames.md) - A frame source says when to draw; the timer driver, the limit, and a manager with no default.
* [Command buffer](drawing/command-buffer.md) - The fifteen commands, and the drawer command, recorded as a flat list, finished once, played onto any receiver.

# Displays

* [Displays with no window system](displays/displays.md) - A mapped display and a wired panel as hosts of a surface, through ScrapyardIO, with their shells and one kernel.

# Fonts

* [Fonts and text](fonts/fonts.md) - List a font, set a line or a paragraph, draw it, and who draws it on a CPU painter and on a graphics card.
* [Glyph shapes](fonts/glyph-shapes.md) - For a package that sets text for painters with shaders: what it hands over and when it is asked.

# Painting

* [Painters](painting/painters.md) - Painter and PaintsMemory, the abstract Painter, the seven libraries, shared scenes.
* [Painting routing](painting/routing.md) - Thread, process and inline routes, worker pools, one frame in flight, failures as frames.
* [Shader sets and compiling](painting/shaders.md) - ShaderSet, portable and hand-written sources, roles, compiler drivers chained from config.

# Muxing

* [Pixel muxing](muxing/muxing.md) - Converting a painter's pixels to the format a host shows: the driver contract, the router and its chains, one surface's muxer.

# Input

* [Input](input/input.md) - The Input front, the manager and its drivers, the sinks that keep state and post mail, which driver each device uses.

# Media

* [Media](media/media.md) - The Media front, players, sound engines, decoders and sound outputs by driver, a decoder and an output joined into a player, the loop kept alive while they play, a video's picture as an Image.

# Toolkits

* [Kit and toolkit bridge](toolkits/kit.md) - The toolkit bridge, the per-window Kit, settle, the mailbox, primitives and style.
* [Navigation](toolkits/navigation.md) - Routes, the app-level Navigator, a route opening to a controller, View::render().
* [Views and Sharp](toolkits/views-and-sharp.md) - The .sharp.php language, components, the Mounter, events.
* [Menus](toolkits/menus.md) - Menu bars in config or code, the four layers, macOS and Linux bars, menu mail, context menus.
* [Dialogs, the clipboard and the trash](toolkits/dialogs-and-clipboard.md) - The open dialog for files, folders or either, the save dialog and alerts, a dialog that holds a view, text written to the clipboard and read as a paste is carried out, and files moved to the system's trash.
* [Toolkit mail](toolkits/mail.md) - Every piece of mail, how it reaches a view or the app, only what a person does.
* [Canvas](toolkits/canvas.md) - TKCanvas as a surface host, its pointer events, keyboard focus, text and commands, cursor and tooltip areas, and what each toolkit gives each surface kind.
* [Scrolling](toolkits/scrolling.md) - A scroll bar on its own, with a value, a maximum and a page, and a scroll view that reports its offset and is scrolled from code.
* [Tabs](toolkits/tabs.md) - A tab view with titles, and one whose tabs open, close when the view agrees, carry a mark and are dragged into another order.

# Decisions

* [One Navigator per app](decisions/one-navigator-per-app.md) - One singleton, an optional window name, the opening window by default, else main.
* [Quit on close](decisions/quit-on-close.md) - Quit and Cmd+Q stop the loop; closing main does too unless quit_on_close is off.
* [Canvas paths](decisions/canvas-paths.md) - A pixel surface is composited, a shader surface is a native child; canvas mail for the app.

# Conventions and runbooks

* [Code style and house patterns](conventions/code-style.md) - Laravel style, contract placement, is_null, enums over constants, no gaps, repeated patterns.
* [Design pages and commits](conventions/designs-and-commits.md) - Design before code, what each kind of page holds, the commit line.
* [Testing](runbooks/testing.md) - Pest on fakes, per-test app, fixtures, one window per file in the packages, machines.

# Tools

* [Sharp editor extension](tools/sharp-editor.md) - editors/sharp: the grammar held to the compiler, build and install.

# Log

* [log.md](log.md) - Changes, newest first.
