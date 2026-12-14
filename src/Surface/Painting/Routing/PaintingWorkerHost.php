<?php

namespace Surface\Painting\Routing;

use Throwable;
use UnitEnum;
use Surface\Fonts\Text;
use Surface\Fonts\Fonts;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Contracts\Drawing\Rotation;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Painting\PaintsMemory;
use Surface\Contracts\Painting\PaintingBridge;
use Surface\Contracts\Drawing\Commands\FontSource;
use Surface\Painting\PaintingLibraryConnectionBridge;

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

    /**
     * @param list<FontSource> $fonts the fonts the application found, opened as the bridge comes online
     */
    public function __construct(
        private readonly PaintingBridge $bridge,
        private readonly array $fonts = [],
    ) {
        $this->packer = new CommandBufferPacker();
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
     * Builds the application a painting library expects to find, with the providers its bridge
     * names, and the bridge on it. $fonts are the fonts the sending application found, as
     * sendableFonts() gives them.
     *
     * @param class-string<PaintingBridge> $bridge_class
     * @param array<string, mixed> $config
     * @param list<array{file: string, face_index: int, variations: array<string, float>, instance: int}> $fonts
     */
    public static function boot(string $autoload, string $bridge_class, array $config, array $fonts = []): self
    {
        $app = new RenderedInstance(dirname($autoload, 2));
        $app->registerInstance('config', new Repository($config));

        if (is_a($bridge_class, PaintingLibraryConnectionBridge::class, true)) {
            foreach ($bridge_class::paintingSideProviders() as $provider) {
                $app->register($provider);
            }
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
                'render' => $this->render($message),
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
     * @return array<string, mixed>
     */
    private function release(string $name): array
    {
        $this->bridge->painter($name)?->release();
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
