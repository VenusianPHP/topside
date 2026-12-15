# venusian/topside Update Log

## 2026-12-14
* **Creation**: Input, step 1 of `designs/input.md`: the contracts, enums, values and mail in `Surface\Contracts\Input`; `Surface\Input` with its manager, front, sinks and loop resources; `config/input.php`; `ConnectInputDevices`; the shells watching `main` and `Input::close()` at shutdown. [Input](/input/input.md)
* **Creation**: `designs/input.md`, the Input component's design: one manager with a driver from each of the six window libraries and from evdev, the keyboard, pointer and pad contracts, the sinks that keep state and post mail, and each device's config default.
* **Fix**: the thread route's bell is drained after every blocking request, not only while a frame is owed. The thread rings for every reply; with thousands of refused prepares and no frame, the unread rings filled the socket on Linux, the thread stopped on its next ring, and shutdown waited on it forever. `ThreadRouteTest`'s `refused` scenario: 3,000 refused prepares, then shutdown; it hung at 60 s on fnk before the fix and passes after, with the other six thread scenarios. [Routing](/painting/routing.md)
* **Update**: an application prepares its painter in `ARGB8888`, which every host shows, not in the host's own format, which a painter may not have (SDL's `XRGB8888` on Linux). [Surface](/drawing/surface.md)
* **Creation**: presenting, step 5 of `designs/presenting.md`: `ActorStageShell` stages `main` with a surface it makes, `WindowStageApplication` and its `staged()` hook, the `LoadStageSignals` bootstrapper and `window-stages.window`; `WindowedShell`'s hook takes any `NativeWindow`. [Kernel](/core/kernel.md), [shells](/core/shells.md)
* **Update**: both kernels extend `TopsideApplicationKernel`, which holds their shutdown; `staged()` waits for the surface to be drawable. [Kernel](/core/kernel.md)
* **Creation**: the `Painting` and `Images` fronts, the `ConnectPaintingLibraries` bootstrapper, and their release at the kernel's shutdown, so an app asks for a painter or an image statically. [Painters](/painting/painters.md)
* **Creation**: presenting, step 1 of `designs/presenting.md`: `DrawingSurface::present()`, `SurfaceHost::showPixels()` and `logFailure()`, the `OutputsPixels` contract, and `RoutedPainter` as a `PaintsMemory` with `onPainted()`. [Surface](/drawing/surface.md)

## 2026-12-12
* **Creation**: bundle written from the source, the design pages and the git history: [package](/orientation/package.md); Core [kernel](/core/kernel.md), [shells](/core/shells.md), [console](/core/console.md); Windowing [bridge](/windowing/bridge.md), [windows](/windowing/window.md); Drawing [surface](/drawing/surface.md), [command buffer](/drawing/command-buffer.md); Painting [painters](/painting/painters.md), [routing](/painting/routing.md); Toolkits [kit](/toolkits/kit.md), [navigation](/toolkits/navigation.md), [views and Sharp](/toolkits/views-and-sharp.md), [menus](/toolkits/menus.md), [mail](/toolkits/mail.md), [canvas](/toolkits/canvas.md); [the Sharp editor extension](/tools/sharp-editor.md); [code style](/conventions/code-style.md), [designs and commits](/conventions/designs-and-commits.md), [testing](/runbooks/testing.md); three decisions. Every concept is `draft` until reviewed.

## 2026-12-11
* **Creation**: `editors/sharp`, the Cursor and VS Code extension for `.sharp.php`, its grammar held to the compiler's own tag list; `/editors` is export-ignored (`18ecc17`). [Sharp editor](/tools/sharp-editor.md)
* **Fix**: `sharp:cache`, `make:controller` and `make:middleware` are bound in the container as well as registered, so the console can load them (`733bab7`). [Console](/core/console.md)
* **Creation**: `TKCanvas`, the toolkit canvas as a surface host — contract, base class, `canvas()` on the group, the `Canvas` element and `<Canvas :surface>` tag, `CanvasAttached` and `CanvasResized` mail, `Kit::forgetSettle()` (`9c1de78`). AppKit, GTK, Qt and Raven each gained a canvas in their own packages. [Canvas](/toolkits/canvas.md), [decision](/decisions/canvas-paths.md)
* **Creation**: `WindowedMVCApplication` runs a windowed app from its kernel: the four bootstrappers, `ToolkitShell` opening `main` from `ui-toolkits.window`, the default menu bar, Quit and close-to-quit, widget mail to the mounted view, `View::render()`, and one Navigator for every window (`d00494e`). [Kernel](/core/kernel.md), [shells](/core/shells.md), [navigation](/toolkits/navigation.md), [one Navigator](/decisions/one-navigator-per-app.md), [quit on close](/decisions/quit-on-close.md)
* **Update**: `designs/toolkits-completion.md` records where the four toolkit gates stand after runs on gamingpc, fnk and the Mac (`6b1d2b1`, `dbd63eb`).
* **Fix**: only what a person does is mail, and a window's opening size is not a resize (`83d959c`); the group contract declares `containerClicked()` (`6bda70a`). [Mail](/toolkits/mail.md)
* **Creation**: the Toolkits component — Kit, menus, views, Sharp, navigation, primitive bases (`60a1738`); then the Sharp language, `Style`, `LazyColumn`, window notices, dialogs and menus (`4915c3d`); `experiments/toolkit-demo.php` takes a library name (`d79917a`). Planned in `designs/toolkits-completion.md` and its views, styling and widgets pages (`89a9826`). [Kit](/toolkits/kit.md), [views](/toolkits/views-and-sharp.md), [menus](/toolkits/menus.md)
* **Update**: Painting finished per `designs/painting-completion.md` (`2242dc0`): routing answers a frame on the loop, forgets what the caller dropped, and answers a worker that throws, prints or dies (`e6674c2`); 40 shared scenes and `SceneCheck` (`d600073`, later 43); the base painter clips a turned rectangle as a path, spreads gradients and dashes strokes a library cannot (`49ca836`); scene fixes (`25b2459`, `0867e5d`); runs measured again on fnk, Swoole removed there (`7520d86`, `ea84c46`, `1e277d7`). [Painters](/painting/painters.md), [routing](/painting/routing.md)

## 2026-12-10
* **Creation**: painting routing — inline, process on shared memory, parallel thread workers (`538dad8`). [Routing](/painting/routing.md)
* **Creation**: one design page per painter library — Blend2D, ThorVG, PlutoVG, LVGL, Cairo, Core Graphics, Mindbrix (`2c37709` … `dd79d04`); a frame composites the second targets still open at its end (`e19a3c9`).
* **Creation**: `Surface\Painting` — contracts, component, shared scenes and stage 1 tests (`e9f35fb`), after the `designs/painting.md` series (`9ec077f` … `bc02202`). [Painters](/painting/painters.md)
* **Creation**: `CommandBuffer`, `PathBuilder`, `CommandDump` and the command contracts (`fe13491`), from `designs/command-buffer.md` (`5b37170`). [Command buffer](/drawing/command-buffer.md)
* **Creation**: the drawing surface — contracts (`c95e6c0`), the surface with its host, attachment and generation, pixel and shader kinds (`e9639a1`), and windows that host the surface they stage, kept in line each turn (`e420a17`); from `designs/drawing-surface.md` (`da3a94d` … `c44cbc9`). [Surface](/drawing/surface.md), [windows](/windowing/window.md)
* **Creation**: Windowing — the bridge's loop resources and windows, the window states, the windowed shell (`61b49c6`). [Bridge](/windowing/bridge.md)

## 2026-12-09
* **Update**: the connection bridge keeps one online mark per library for the process and logs a refusal (`35cce4f`). [Bridge](/windowing/bridge.md)
* **Creation**: a library's session on the loop, its windows, and their size and close notices (`18d6cdd`).
* **Deprecation**: reset to an empty vessel for the 0.11 rewrite (`32fd077`); tests of the removed classes deleted (`b9a04f3`). Code before this commit is not a reference for the rewrite.
* **Creation**: `experiments/blank-window`, one blank window per library in plain PHP (`513752b`).

## 2026-12-08
* **Creation**: `StartingResolutionService` read the primary target's resolution from config, the database or Redis (`d0665f6`, `becca85`); removed by the 2026-12-09 reset.
