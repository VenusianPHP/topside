<?php

namespace Surface\Painting\Routing;

use Throwable;
use UnitEnum;
use InvalidArgumentException;
use Surface\Fonts\Text;
use Surface\Fonts\Fonts;
use Surface\Fonts\TextSettingManager;
use Voyager\Contracts\Core\FrameworkCore;
use Surface\Contracts\Fonts\SuppliesGlyphShapes;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Contracts\Drawing\Rotation;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\NativeHandle;
use Surface\Contracts\Drawing\NativeHandleKind;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Painting\PaintsMemory;
use Surface\Contracts\Painting\PaintingBridge;
use Surface\Contracts\Painting\Shading\Shader;
use Surface\Contracts\Painting\Shading\ShaderSet;
use Surface\Contracts\Painting\Shading\ShaderRole;
use Surface\Contracts\Painting\Shading\ShaderStage;
use Surface\Contracts\Painting\Shading\ShaderSource;
use Surface\Contracts\Painting\Shading\TakesShaders;
use Surface\Contracts\Drawing\Commands\FontSource;
use Surface\Painting\PaintingServiceProvider;
use Surface\Painting\PaintingLibraryConnectionBridge;
use Surface\Contracts\Painting\TellsDrawers;
use Surface\Contracts\Painting\Shading\PresentSync;
use Surface\Contracts\Painting\Shading\SyncsFrames;
use Surface\Contracts\Painting\Shading\LeavesSurfaces;

/**
 * The painting side of a thread or a worker process: it holds the bridge and its painters and
 * answers one message at a time. Every message is answered, a thrown one included, so the caller is
 * never left waiting on a reply that will not come.
 */
final class PaintingWorkerHost
{
    private CommandBufferPacker $packer;

    /** @var array<string, SharedPixelBuffer|null> each attached painter, with the shared target it paints into */
    private array $attached = [];

    private bool $brought_online = false;

    private RoutedSurfaces $surfaces;

    /**
     * @param list<FontSource> $fonts the fonts the application found, opened as the bridge comes online
     */
    public function __construct(
        private readonly PaintingBridge $bridge,
        private readonly array $fonts = [],
    ) {
        $this->packer = new CommandBufferPacker();
        $this->surfaces = new RoutedSurfaces($bridge);
    }

    /**
     * The fonts this application found, as a thread or worker process is sent them.
     *
     * @return list<array{file: string, face_index: int, variations: array<string, float>, instance: int}>
     */
    public static function sendableFonts(): array
    {
        return array_map(
            fn(FontSource $font) => ['file' => $font->file, 'face_index' => $font->face_index, 'variations' => $font->variations, 'instance' => $font->instance],
            array_values(Fonts::sources()),
        );
    }

    /**
     * The providers the painting side registers for what config.painting.text names: those of the text
     * setting driver, when it supplies the shapes of its glyphs, or else those of the painting library of
     * that name. None when config names nothing, or the library being routed itself.
     *
     * @param class-string<PaintingBridge> $bridge_class the bridge being routed
     * @return list<class-string<\Voyager\NutsAndBolts\ServiceProvider>>
     */
    public static function textProviders(FrameworkCore $app, string $bridge_class): array
    {
        $named = $app->has('config') ? ($app['config']['painting.text'] ?? null) : null;

        if (!is_string($named) || ($named === '')) {
            return [];
        }

        $setter = null;

        if ($app->has(TextSettingManager::class)) {
            try {
                $setter = $app->make(TextSettingManager::class)->driver($named);
            } catch (InvalidArgumentException) {
                // No package added a driver of that name: the painting library of the name is looked for.
            }
        }

        if ($setter instanceof SuppliesGlyphShapes) {
            return $setter::paintingSideProviders();
        }

        $key = "painting-bridge:{$named}";
        $library = isset($app[$key]) ? $app[$key]::class : $bridge_class;

        return (($library !== $bridge_class) && is_a($library, PaintingLibraryConnectionBridge::class, true))
            ? $library::paintingSideProviders()
            : [];
    }

    /**
     * Builds the application a painting library expects to find, with the providers its bridge
     * names, and the bridge on it. When the application compiles shaders, the painting side also gets
     * the Painting component's provider and the provider each compiler config.painting.compilers names
     * gives as config.painting.shader-compilers.<name>.provider, so a painter compiles where it runs.
     * $fonts are the fonts the sending application found, as sendableFonts() gives them.
     *
     * @param class-string<PaintingBridge> $bridge_class
     * @param list<class-string<\Voyager\NutsAndBolts\ServiceProvider>> $text_providers as textProviders() gives them
     * @param array<string, mixed> $config
     * @param list<array{file: string, face_index: int, variations: array<string, float>, instance: int}> $fonts
     */
    public static function boot(string $autoload, string $bridge_class, array $config, array $fonts = [], array $text_providers = []): self
    {
        $app = new RenderedInstance(dirname($autoload, 2));
        $app->registerInstance('config', new Repository($config));
        $compilers = $config['painting']['compilers'] ?? [];

        // The Painting component's provider also registers the provider of each drawer config.painting.drawers names.
        if (!empty($compilers) || !empty($config['painting']['drawers'] ?? [])) {
            $app->register(PaintingServiceProvider::class);

            foreach ($compilers as $compiler) {
                $provider = $config['painting']['shader-compilers'][$compiler]['provider'] ?? null;

                if (is_string($provider) && class_exists($provider)) {
                    $app->register($provider);
                }
            }
        }

        // What sets text for a painting library that sets none is here too, since a painter asks it for
        // what a run is drawn from.
        $bridge_providers = is_a($bridge_class, PaintingLibraryConnectionBridge::class, true) ? $bridge_class::paintingSideProviders() : [];

        foreach ([...$text_providers, ...$bridge_providers] as $provider) {
            $app->register($provider);
        }

        return new self(new $bridge_class($app), array_map(
            fn(array $font) => new FontSource($font['file'], $font['face_index'], $font['variations'], $font['instance']),
            $fonts,
        ));
    }

    /**
     * @param array<string, mixed> $message
     * @return array<string, mixed> the reply, carrying the message's sequence number
     */
    public function handle(array $message): array
    {
        try {
            $reply = match ($message['cmd'] ?? '') {
                'attach' => $this->attach($message['name']),
                'prepare' => $this->prepare($message),
                'prepareOn' => $this->prepareOn($message),
                'shaders' => $this->shaders($message),
                'render' => $this->render($message),
                'drawer' => $this->tell($message),
                'sync' => $this->sync($message),
                'leave' => $this->leave($message),
                'release' => $this->release($message['name']),
                'held' => ['ok' => true, 'held' => $this->packer->receivedCount()],
                'shutdown' => $this->shutdown(),
                default => ['ok' => false, 'error' => 'Unknown painting message ['.($message['cmd'] ?? '').'].'],
            };
        } catch (Throwable $e) {
            $reply = ['ok' => false, 'error' => $e::class.': '.$e->getMessage()];
        }

        $reply['seq'] = $message['seq'] ?? 0;

        return $reply;
    }

    /**
     * @return array<string, mixed>
     */
    private function attach(string $name): array
    {
        if (empty($this->attached) && !$this->bridge->online()) {
            $this->brought_online = $this->bridge->bringOnline();

            // The fonts are opened here as the application opened them, in the library that paints.
            if ($this->brought_online) {
                Text::open($this->fonts);
            }
        }

        $this->attached[$name] ??= null;

        return ['ok' => true];
    }

    /**
     * @param array<string, mixed> $message
     * @return array<string, mixed>
     */
    private function prepare(array $message): array
    {
        $name = $message['name'];
        $this->attach($name);
        $this->attached[$name]?->close();
        $this->attached[$name] = null;

        $shared = null;
        $into = null;

        if (!is_null($message['shared'] ?? null)) {
            $shared = SharedPixelBuffer::attach(
                $message['shared']['name'],
                (int) $message['shared']['size'],
                (int) $message['shared']['pitch'],
            );

            if (is_null($shared)) {
                return ['ok' => false, 'error' => "The target's shared memory [{$message['shared']['name']}] could not be mapped."];
            }

            $into = $shared->memory();
        } elseif (($message['into_address'] ?? 0) !== 0) {
            $into = new PixelMemory((int) $message['into_address'], (int) $message['into_pitch']);
        }

        $format = self::named(PixelFormat::cases(), $message['format'], PixelFormat::ARGB8888);
        $geometry = new SurfaceGeometry(
            (int) $message['width'],
            (int) $message['height'],
            (float) $message['scale'],
            $format,
            self::named(Rotation::cases(), $message['rotation'], Rotation::NONE),
        );

        $painter = $this->bridge->painter($name);
        $ok = !is_null($painter) && $painter->prepare($geometry, $format, $into);
        $memory = ($ok && $painter instanceof PaintsMemory) ? $painter->memory() : null;

        if (!$ok || is_null($memory)) {
            $shared?->close();

            return ['ok' => false, 'error' => "Painter [{$name}] did not prepare."];
        }

        $this->attached[$name] = $shared;

        return ['ok' => true, 'address' => $memory->address, 'pitch' => $memory->pitch];
    }

    /**
     * Prepares a painter on a native handle sent as its address, which holds only on a thread of the
     * process that owns the handle. A shared target the painter had is let go: it paints no memory now.
     *
     * @param array<string, mixed> $message
     * @return array<string, mixed>
     */
    private function prepareOn(array $message): array
    {
        $name = $message['name'];
        $this->attach($name);
        $this->attached[$name]?->close();
        $this->attached[$name] = null;

        $kind = self::named(NativeHandleKind::cases(), (string) $message['kind'], NativeHandleKind::COCOA_LAYER);
        $format = is_null($message['format'] ?? null)
            ? null
            : self::named(PixelFormat::cases(), $message['format'], PixelFormat::ARGB8888);
        $geometry = new SurfaceGeometry(
            (int) $message['width'],
            (int) $message['height'],
            (float) $message['scale'],
            $format,
            self::named(Rotation::cases(), $message['rotation'], Rotation::NONE),
        );
        $handle = new NativeHandle($kind, (int) $message['address'], (int) $message['display']);
        $ok = $this->surfaces->prepare($name, $geometry, $handle, $message['api'] ?? null);

        return ['ok' => $ok, 'sync' => $this->shows($name), 'error' => $ok ? null : "Painter [{$name}] did not prepare on the surface."];
    }

    /**
     * Hands a painter that takes shaders the set the message carries.
     *
     * @param array<string, mixed> $message
     * @return array<string, mixed>
     */
    private function shaders(array $message): array
    {
        $name = $message['name'];
        $this->attach($name);
        $painter = $this->bridge->painter($name);
        $set = unserialize((string) $message['set'], [
            'allowed_classes' => [ShaderSet::class, Shader::class, ShaderSource::class, ShaderRole::class, ShaderStage::class],
        ]);
        $ok = ($painter instanceof TakesShaders) && ($set instanceof ShaderSet)
            && ($message['lazily'] ? $painter->lazily($set) : $painter->load($set));

        return ['ok' => $ok];
    }

    /**
     * @param array<string, mixed> $message
     * @return array<string, mixed>
     */
    private function render(array $message): array
    {
        $name = $message['name'];
        $painter = $this->bridge->painter($name);

        if (is_null($painter)) {
            return ['ok' => false, 'error' => "There is no painter [{$name}]."];
        }

        $buffer = $this->packer->unpack($message['payload']);
        $changed = array_map(fn(array $r) => new Rect($r[0], $r[1], $r[2], $r[3]), $message['changed'] ?? []);
        $ok = $painter->render($buffer, ...$changed);
        $repainted = $painter instanceof PaintsMemory
            ? array_map(fn(Rect $r) => [$r->x, $r->y, $r->width, $r->height], $painter->repainted())
            : [];

        return ['ok' => $ok, 'repainted' => $repainted, 'error' => $ok ? null : "Painter [{$name}] did not paint the frame."];
    }

    /**
     * @param array<string, mixed> $message
     * @return array<string, mixed>
     */
    private function sync(array $message): array
    {
        $painter = $this->bridge->painter($message['name']);
        $sync = PresentSync::tryFrom((string) $message['sync']);

        return [
            'ok' => ($painter instanceof SyncsFrames) && !is_null($sync) && $painter->setSync($sync),
            'sync' => $this->shows($message['name']),
        ];
    }

    /**
     * @param array<string, mixed> $message
     * @return array<string, mixed>
     */
    private function leave(array $message): array
    {
        $painter = $this->bridge->painter($message['name']);

        return ['ok' => ($painter instanceof LeavesSurfaces) && !is_null($painter->surface()) && $painter->leaveSurface()];
    }

    /**
     * How a painter shows its frames now, by its way's name; null for a painter that has no sync.
     */
    private function shows(string $name): ?string
    {
        $painter = $this->bridge->painter($name);

        return ($painter instanceof SyncsFrames) ? $painter->sync()->value : null;
    }

    /**
     * A throw from the drawer is answered as a refusal by handle(), with what was thrown.
     *
     * @param array<string, mixed> $message
     * @return array<string, mixed>
     */
    private function tell(array $message): array
    {
        $name = $message['name'];
        $painter = $this->bridge->painter($name);

        if (!($painter instanceof TellsDrawers)) {
            return ['ok' => false, 'error' => is_null($painter) ? "There is no painter [{$name}]." : "Painter [{$name}] tells no drawers."];
        }

        return ['ok' => true, 'answer' => $painter->tell($message['drawer'], $message['message'])];
    }

    /**
     * @return array<string, mixed>
     */
    private function release(string $name): array
    {
        $this->bridge->painter($name)?->release();
        $this->surfaces->forget($name);
        ($this->attached[$name] ?? null)?->close();
        unset($this->attached[$name]);

        if (empty($this->attached) && $this->brought_online) {
            Text::close();
            $this->bridge->takeOffline();
            $this->brought_online = false;
        }

        return ['ok' => true];
    }

    /**
     * @return array<string, mixed>
     */
    private function shutdown(): array
    {
        foreach (array_keys($this->attached) as $name) {
            $this->release($name);
        }

        $this->packer->reset();

        return ['ok' => true];
    }

    /**
     * @template T of UnitEnum
     * @param list<T> $cases
     * @param T $fallback
     * @return T
     */
    private static function named(array $cases, string $name, UnitEnum $fallback): UnitEnum
    {
        $results = $fallback;

        foreach ($cases as $case) {
            if ($case->name === $name) {
                $results = $case;
                break;
            }
        }

        return $results;
    }
}
