<?php

namespace Surface\Painting;

use Surface\Contracts\Fonts\SuppliesGlyphShapes;
use Surface\Contracts\Painting\Mail\PaintingFellBack;
use Voyager\Contracts\Core\FrameworkCore;
use Surface\Painting\Routing\RoutedPainter;
use Surface\Painting\Routing\PaintingRouter;
use Surface\Contracts\Painting\PaintingRoute;
use Surface\Contracts\Painting\OffersCompute;
use Surface\Contracts\Painting\PaintingBridge;
use Surface\Painting\Shading\ShaderSetRepository;

/**
 * The application's painters, asked for statically by name: each is a painter of the library
 * config.painting.default names, routed onto a thread, a worker process or the calling process by
 * the application's PaintingRouter, which answers frames on the application's event loop. close()
 * lets every painter go before the application ends, so each library goes offline where it runs.
 *
 * A painter that takes shaders is handed the font shader of the driver config.painting.text names, and
 * each set config.painting.shaders names, whole or lazily, as it is made; a painter that takes none is
 * handed nothing.
 */
class Painting
{
    private ?PaintingFellBack $fallback = null;

    public static function fellBack(): ?PaintingFellBack
    {
        return self::$instance?->fallback;
    }

    public static function recordFallback(PaintingFellBack $mail): void
    {
        if (self::$instance) {
            self::$instance->fallback = $mail;
        }
    }

    private static ?self $instance = null;

    /** @var array<string, RoutedPainter> the painters handed out, by name */
    private array $painters = [];

    private ?PaintingRouter $router = null;

    // Private constructor prevents direct instantiation via `new`
    private function __construct(
        public readonly FrameworkCore $app
    ) {}

    /**
     * Readies the application's router, and answers whether painters can be had. With no painting
     * library configured, nothing is readied and nothing is logged: the application paints nothing
     * of its own. A library no package registered, or an application with no event loop, is logged.
     */
    public static function open(): bool
    {
        $instance = self::$instance;

        return !is_null($instance) && !is_null($instance->bridge()) && !is_null($instance->router());
    }

    /**
     * The painter named $name, made once and kept until close(). $route chooses where it runs; null
     * lets the router choose the best route the library and this PHP allow. Null when no painting
     * library is configured or registered, the application has no event loop, or Painting was not
     * initialized with $app.
     */
    public static function painter(string $name, ?PaintingRoute $route = null): ?RoutedPainter
    {
        $results = null;
        $instance = self::$instance;

        if (isset($instance?->painters[$name])) {
            $results = $instance->painters[$name];
        } elseif (!is_null($instance)) {
            $bridge = $instance->bridge();
            $router = is_null($bridge) ? null : $instance->router();

            if (!is_null($router)) {
                $results = $instance->painters[$name] = $router->painter($name, $bridge, $route);
                $instance->handShaders($results);
            }
        }

        return $results;
    }

    /**
     * Whether the painters of the library config.painting.default names run shaders for their
     * numbers. False when it names none that is registered.
     */
    public static function computes(): bool
    {
        return self::$instance?->bridge() instanceof OffersCompute;
    }

    /**
     * Releases every painter handed out and shuts the router's workers down, so each painting library
     * goes offline on the thread or process it was started on.
     */
    public static function close(): void
    {
        $instance = self::$instance;

        if (!is_null($instance)) {
            foreach ($instance->painters as $painter) {
                $painter->release();
            }

            $instance->router?->shutdown();
            $instance->painters = [];
            $instance->router = null;
        }
    }

    public static function make(FrameworkCore $app): Painting
    {
        self::$instance = new self($app);

        return self::$instance;
    }

    /**
     * The bridge of the library config.painting.default names; null when it names none, and null with
     * the reason logged when no package registered a library of that name.
     */
    private function bridge(): ?PaintingBridge
    {
        $library = $this->app['config']['painting.default'] ?? null;
        $results = is_null($library) ? null : $this->app->make(PaintingBridgeRepository::class)->bridge($library);

        if (!is_null($library) && is_null($results)) {
            $this->logFailure("No painter was made: painting library [{$library}] is named in config.painting.default, and no package registered it.");
        }

        return $results;
    }

    /**
     * The application's router, made once on its event loop; null, with the reason logged, when the
     * application has none.
     */
    private function router(): ?PaintingRouter
    {
        if (is_null($this->router) && $this->app->has('event-loop')) {
            $this->router = new PaintingRouter($this->app, $this->app['event-loop'], $this->app->basePath('vendor/autoload.php'));
        } elseif (is_null($this->router)) {
            $this->logFailure('No painter was made: the application has no event loop to answer its frames on.');
        }

        return $this->router;
    }

    /**
     * Hands the painter the shaders of the driver that sets its text, when that is another package's, and
     * then each set config.painting.shaders names, in its order: the last that has a shader is used.
     */
    private function handShaders(RoutedPainter $painter): void
    {
        $sets = $this->app->make(ShaderSetRepository::class);
        $named = $this->app['config']['painting.text'] ?? null;
        $bridge = $this->bridge();
        $setter = (is_string($named) && ($bridge instanceof PaintingLibraryConnectionBridge)) ? $bridge->textSetter($named) : null;

        if ($setter instanceof SuppliesGlyphShapes) {
            $painter->takeShaders($setter->glyphShaders());
        }

        foreach ($this->app['config']['painting.shaders'] ?? [] as $set => $mode) {
            $registered = $sets->set($set);

            if (!is_null($registered)) {
                $painter->takeShaders($registered, $mode === 'lazily');
            }
        }
    }

    private function logFailure(string $message): void
    {
        if ($this->app->has('log')) {
            $this->app->make('log')->warning($message);
        }
    }
}
