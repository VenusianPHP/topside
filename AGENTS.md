Refer to the coding style in https://laravel.com/php/docs/contributions
for how to format code.

When using event loops, always import the Loop like so: 
use Voyager\Contracts\IOPools\Loop as LoopInterface;

Exceptions, Interface Contracts, Enums go in Surface\Contracts.
Some DTOs can go in Surface\Contracts but only if they so generic, 
yet extra-specific to a component could live in Surface\Contracts instead 
of Surface\NutsAndBolts;

An `ApplicationShell` for any `TargetOutputShell` can be invoked outside
any ApplicationKernel. It could even be invoked in a `computer probe` shell, or
a `rocket` sketch, but a `TopsideApplicationKernel` will register all the shells
you want your application to use.

The `TopsideApplicationKernel` replaces `ApplicationKernel` in a VenusianPHP app's
`MainApplication`.

There are several flavors of `TopsideApplicationKernal` and they serve to:
* Set up the Library Bridge and Open the Primary Window if `staged` or `toolkit`
* Set up the GPIO Connection and Run the boot sequence of the primary IC if `panel`
* Bootstrap the GFX pipeline if `staged` or `panel`


If you run a test suite, delete the vendor and composer.lock files when you are done.

Eventual target outputs - 
1. The drawing surface of a window stage
2. The drawing surface of a toolkit canvas
3. /dev/fb DMA on a linux device (for example an ST7796 over mipi-dbi-spi, or a terminal only session on an HDMI display)
4. SPI/I2C IC Panels

 
In the WindowedShell, when it tries to obtain the Windowing Engine to invoke
with WindowingEngine::bridge($engine), the order is
1. config.window-stages.default
2. if null then null will carry over into the windowing engine itself
   which when given null will check config.windowing.default

ToolkitShell extends WindowedShell and overrides getEngine with config.ui-toolkits.default.

Fonts - fonts are loaded by default within the storage_path('fonts') folder of a VenusianPHP application.
Alternative paths can be defined in the fonts config. They will get loaded into memory during the bootstrapper in 
a Windowed Application. If the font(s) requested isn't in the application folders mapped, then ext-fontconfig via 
it's jovian package can be plugged into the FontFinderManager and can be loaded from the OS. 

any library that opens a font, has a limited audience to who can use it. 
For example only Blend2D can use the context the Blend2D provides when opening a font.
Cairo can use a context provided by FreeType.
That list is not exhaustive in the slightest. Keen observation of these patterns is not optional.

An open font is used only by the library that opened it. Who draws the text depends on the painter:
- A CPU painter's library sets the text and draws it.
- Metal, Vulkan and OpenGL have no font engine. The driver config.painting.text names sets the text and hands over the
  shapes of its glyphs, and the graphics card draws them. No library makes a pixel of it.

See [Fonts and text](.okf/fonts/fonts.md).