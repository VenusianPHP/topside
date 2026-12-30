<?php

namespace Surface\Painting\Routing;

use Closure;
use Throwable;
use RuntimeException;
use Surface\Drawing\CommandBuffer;
use Voyager\Contracts\IOPools\Promise;
use Voyager\Contracts\Core\FrameworkCore;
use Voyager\IOPools\Resources\WakeSource;
use Voyager\IOPools\Waiter\Wakes\Readable;
use Voyager\IOPools\WorkerPools\Process\Frame;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\NativeHandle;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Painting\PaintingRoute;
use Surface\Contracts\Painting\PaintingFrameResult;
use Surface\Contracts\Painting\Shading\ShaderSet;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Surface\Contracts\Painting\Exceptions\PaintingException;
use Surface\Contracts\Painting\Shading\PresentSync;

/**
 * Runs a painting library in a child PHP process that paints into POSIX shared memory.
 *
 * Messages go down the child's STDIN and replies come back on its descriptor 3, both as Voyager's
 * process frames. The child's STDOUT and STDERR are this process's own, so whatever a library or PHP
 * prints there never reaches the reply pipe. While a frame is owed, the reply pipe is a loop resource
 * and the loop settles the frame's promise when its reply arrives.
 *
 * The twins that do not wait send their message and are settled the same way. The first of them
 * starts the child without waiting for it to boot: the boot is one more message answered later, and
 * a child that could not boot is a child that died.
 */
class ProcessPaintingWorker extends WakeSource implements PaintingWorker
{
    private static int $workers = 0;

    private readonly string $resource_name;

    /** @var resource|null */
    private $process = null;

    /** @var resource|null */
    private $requests = null;

    /** @var resource|null */
    private $replies = null;

    private int $pid = 0;

    private string $inbox = '';

    private int $seq = 0;

    private bool $dead = false;

    private bool $listening = false;

    /**
     * Each message answered later: its promise, what its reply settles the promise with, and what a
     * child that died settles it with.
     *
     * @var array<int, array{0: Promise, 1: Closure(array<string, mixed>): mixed, 2: Closure(): mixed}>
     */
    private array $owed = [];

    /** @var array<int, array<string, mixed>> replies to blocking requests that arrived */
    private array $answered = [];

    /** @var array<string, SharedPixelBuffer|null> each attached painter's shared target */
    private array $buffers = [];

    private CommandBufferPacker $packer;

    /**
     * @param class-string $bridge_class
     */
    public function __construct(
        private readonly string $bridge_class,
        private readonly string $autoload_path,
        private readonly FrameworkCore $app,
        private readonly LoopInterface $loop,
        private readonly string $php_binary = PHP_BINARY,
    ) {
        $this->packer = new CommandBufferPacker(false);
        $this->resource_name = 'painting-process-worker-'.(++self::$workers);
    }

    public function route(): PaintingRoute
    {
        return PaintingRoute::PROCESS;
    }

    public function painterCount(): int
    {
        return count($this->buffers);
    }

    /**
     * The child's process id, 0 before it starts.
     */
    public function pid(): int
    {
        return $this->pid;
    }

    public function attach(string $name): void
    {
        $this->ensureStarted();

        if (!array_key_exists($name, $this->buffers)) {
            $this->buffers[$name] = null;
            $this->request(['cmd' => 'attach', 'name' => $name]);
        }
    }

    public function prepare(
        string $name,
        SurfaceGeometry $geometry,
        PixelFormat $format = PixelFormat::ARGB8888,
        ?PixelMemory $into = null,
    ): ?PixelMemory {
        $this->attach($name);

        $this->buffers[$name]?->close();
        $this->buffers[$name] = null;

        $shared = SharedPixelBuffer::create($geometry->width, $geometry->height, 4);

        if (is_null($shared)) {
            return null;
        }

        $reply = $this->request([
            'cmd' => 'prepare',
            'name' => $name,
            'width' => $geometry->width,
            'height' => $geometry->height,
            'scale' => $geometry->scale,
            'rotation' => $geometry->rotation->name,
            'format' => $format->name,
            'shared' => ['name' => $shared->name, 'size' => $shared->size, 'pitch' => $shared->pitch],
        ]);

        if (!($reply['ok'] ?? false)) {
            $shared->close();

            return null;
        }

        $this->buffers[$name] = $shared;

        return $shared->memory();
    }

    /**
     * Refused: a native handle's address means nothing in another process.
     */
    public function prepareOn(string $name, SurfaceGeometry $geometry, NativeHandle $handle, ?string $api = null): bool
    {
        if ($this->app->has('log')) {
            $this->app->make('log')->warning("Painter [{$name}] was not prepared on a surface: it runs in a worker process, where the surface's native handle means nothing.");
        }

        return false;
    }

    /**
     * A set crosses as its serialized string, and is unserialized as the five classes a set is made of.
     */
    public function takeShaders(string $name, ShaderSet $set, bool $lazily): bool
    {
        $this->attach($name);

        $reply = $this->request(['cmd' => 'shaders', 'name' => $name, 'set' => serialize($set), 'lazily' => $lazily]);

        return (bool) ($reply['ok'] ?? false);
    }

    public function render(string $name, CommandBuffer $buffer, array $changed = []): Promise
    {
        if ($this->dead || is_null($this->process)) {
            return $this->settled(PaintingFrameResult::failed('worker died'));
        }

        try {
            $payload = $this->packer->pack($buffer);
        } catch (Throwable $e) {
            return $this->settled(PaintingFrameResult::failed($e->getMessage()));
        }

        return $this->later(
            [
                'cmd' => 'render',
                'name' => $name,
                'payload' => $payload,
                'changed' => array_map(fn(Rect $r) => [$r->x, $r->y, $r->width, $r->height], $changed),
            ],
            fn(array $reply) => new PaintingFrameResult(
                (bool) ($reply['ok'] ?? false),
                array_map(fn(array $r) => new Rect($r[0], $r[1], $r[2], $r[3]), $reply['repainted'] ?? []),
                ($this->buffers[$name] ?? null)?->memory(),
                error: $reply['error'] ?? null,
            ),
            fn() => PaintingFrameResult::failed('worker died'),
        );
    }

    public function release(string $name): void
    {
        if (!is_null($this->process) && !$this->dead) {
            $this->request(['cmd' => 'release', 'name' => $name]);
        }

        ($this->buffers[$name] ?? null)?->close();
        unset($this->buffers[$name]);
    }

    public function attaching(string $name): Promise
    {
        $this->ensureStarted(false);

        if (array_key_exists($name, $this->buffers)) {
            return $this->settled(true);
        }

        $this->buffers[$name] = null;

        return $this->later(['cmd' => 'attach', 'name' => $name], fn(array $reply) => (bool) ($reply['ok'] ?? false), fn() => false);
    }

    /**
     * The target the painter had stays mapped until the child answers, so a frame painted before
     * the new one is taken is still read from memory that is there.
     */
    public function preparing(
        string $name,
        SurfaceGeometry $geometry,
        PixelFormat $format = PixelFormat::ARGB8888,
        ?PixelMemory $into = null,
    ): Promise {
        $this->attaching($name);

        $shared = SharedPixelBuffer::create($geometry->width, $geometry->height, 4);

        if (is_null($shared)) {
            return $this->settled(null);
        }

        return $this->later(
            [
                'cmd' => 'prepare',
                'name' => $name,
                'width' => $geometry->width,
                'height' => $geometry->height,
                'scale' => $geometry->scale,
                'rotation' => $geometry->rotation->name,
                'format' => $format->name,
                'shared' => ['name' => $shared->name, 'size' => $shared->size, 'pitch' => $shared->pitch],
            ],
            function (array $reply) use ($name, $shared): ?PixelMemory {
                if (!($reply['ok'] ?? false) || !array_key_exists($name, $this->buffers)) {
                    $shared->close();

                    return null;
                }

                $this->buffers[$name]?->close();
                $this->buffers[$name] = $shared;

                return $shared->memory();
            },
            function () use ($shared): ?PixelMemory {
                $shared->close();

                return null;
            },
        );
    }

    /**
     * Refused, as prepareOn() is: a native handle's address means nothing in another process.
     */
    public function preparingOn(string $name, SurfaceGeometry $geometry, NativeHandle $handle, ?string $api = null): Promise
    {
        return $this->settled($this->prepareOn($name, $geometry, $handle, $api));
    }

    public function takingShaders(string $name, ShaderSet $set, bool $lazily): Promise
    {
        $this->attaching($name);

        return $this->later(
            ['cmd' => 'shaders', 'name' => $name, 'set' => serialize($set), 'lazily' => $lazily],
            fn(array $reply) => (bool) ($reply['ok'] ?? false),
            fn() => false,
        );
    }

    /**
     * The painter is no longer counted from the moment this is called; its shared target is unmapped
     * when the child answers.
     */
    public function releasing(string $name): Promise
    {
        $shared = $this->buffers[$name] ?? null;
        unset($this->buffers[$name]);

        $unmap = function () use ($shared): bool {
            $shared?->close();

            return true;
        };

        return $this->later(['cmd' => 'release', 'name' => $name], fn(array $reply) => $unmap(), $unmap);
    }

    public function telling(string $name, string $drawer, string $message): Promise
    {
        $this->attaching($name);

        return $this->later(
            ['cmd' => 'drawer', 'name' => $name, 'drawer' => $drawer, 'message' => $message],
            fn(array $reply) => $reply,
            fn() => ['ok' => false, 'error' => "Drawer [{$drawer}] was not told: the painting process is gone."],
        )->then(function (array $reply) use ($drawer): string {
            if (!($reply['ok'] ?? false)) {
                throw new PaintingException((string) ($reply['error'] ?? "Drawer [{$drawer}] was not told."));
            }

            return (string) ($reply['answer'] ?? '');
        });
    }

    public function syncing(string $name, PresentSync $sync): Promise
    {
        $this->attaching($name);

        return $this->later(
            ['cmd' => 'sync', 'name' => $name, 'sync' => $sync->value],
            fn(array $reply) => (bool) ($reply['ok'] ?? false),
            fn() => false,
        );
    }

    /**
     * A painter in a worker process is never on a surface, so it has none to leave.
     */
    public function leaving(string $name): Promise
    {
        return $this->settled(false);
    }

    /**
     * A painter in a worker process is never on a surface, so it shows nothing and is never asked
     * for another way.
     */
    public function shows(string $name): PresentSync
    {
        return PresentSync::SYNCED;
    }

    public function heldObjects(): int
    {
        return (int) ($this->request(['cmd' => 'held'])['held'] ?? 0);
    }

    public function shutdown(): void
    {
        foreach (array_keys($this->buffers) as $name) {
            $this->release($name);
        }

        if (!is_null($this->process) && !$this->dead) {
            $this->request(['cmd' => 'shutdown']);
        }

        $this->close();
    }

    public function __destruct()
    {
        $this->shutdown();
    }

    public function wakes(): array
    {
        return ($this->dead || is_null($this->replies)) ? [] : [new Readable($this->replies)];
    }

    public function woke(array $fired): void
    {
        if (!$this->dead && !is_null($this->replies)) {
            $this->pump(false);
        }
    }

    /**
     * Starts the child, or a new one in place of one that died. A new child knows nothing, so the
     * sending packer forgets everything and every attached painter is attached again.
     */
    private function ensureStarted(bool $waits = true): void
    {
        if (!is_null($this->process) && !$this->dead) {
            return;
        }

        $restart = $this->dead;
        $this->close();
        $this->dead = false;

        $entry = __DIR__.'/ProcessWorkerEntry.php';
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => STDOUT,
            2 => STDERR,
            3 => ['pipe', 'w'],
        ];

        $process = proc_open([$this->php_binary, $entry, $this->autoload_path], $descriptors, $pipes);

        if (!is_resource($process)) {
            throw new RuntimeException('Failed to start painting worker process.');
        }

        $this->process = $process;
        $this->requests = $pipes[0];
        $this->replies = $pipes[3];
        $this->pid = proc_get_status($process)['pid'];
        stream_set_blocking($this->replies, false);

        $boot = [
            'cmd' => 'boot',
            'bridge_class' => $this->bridge_class,
            'text_bridge_class' => $this->textBridgeClass(),
            'config' => $this->app->has('config') ? $this->app['config']->all() : [],
            'fonts' => PaintingWorkerHost::sendableFonts(),
        ];

        if ($waits) {
            $reply = $this->request($boot);

            if (!($reply['ok'] ?? false)) {
                $this->close();

                throw new RuntimeException('Painting worker process failed to boot: '.($reply['error'] ?? 'unknown error'));
            }
        } else {
            // The boot is answered later, ahead of everything sent after it. A child that could not
            // boot has died: what it owes is settled as lost, and the next start is a new child.
            $this->later($boot, function (array $reply): bool {
                $booted = (bool) ($reply['ok'] ?? false);

                if (!$booted) {
                    $this->die('could not boot: '.($reply['error'] ?? 'unknown error'));
                }

                return $booted;
            }, fn() => false);
        }

        if ($restart) {
            // Sent ahead of whatever started the child again, and answered in that order: nothing waits here.
            foreach (array_keys($this->buffers) as $name) {
                $this->buffers[$name]?->close();
                $this->buffers[$name] = null;
                $this->later(['cmd' => 'attach', 'name' => $name], fn(array $reply) => (bool) ($reply['ok'] ?? false), fn() => false);
            }
        }
    }

    /**
     * Sends a message and returns at once. The promise is settled with what $answer makes of the
     * reply when the reply pipe wakes the loop, or with what $lost answers when the child is gone.
     *
     * @param array<string, mixed> $message
     * @param Closure(array<string, mixed>): mixed $answer
     * @param Closure(): mixed $lost
     */
    private function later(array $message, Closure $answer, Closure $lost): Promise
    {
        $seq = $this->send($message);

        if ($seq === 0) {
            return $this->settled($lost());
        }

        $promise = $this->loop->promise();
        $this->owed[$seq] = [$promise, $answer, $lost];
        $this->listen();

        return $promise;
    }

    private function settled(mixed $value): Promise
    {
        $promise = $this->loop->promise();
        $promise->resolve($value);

        return $promise;
    }

    /**
     * Sends a message and blocks until its reply arrives, settling any frame answered before it.
     *
     * @param array<string, mixed> $message
     * @return array<string, mixed>
     */
    private function request(array $message): array
    {
        $seq = $this->send($message);

        while ($seq !== 0 && !isset($this->answered[$seq]) && !$this->dead) {
            $this->pump(true);
        }

        if ($seq === 0 || !isset($this->answered[$seq])) {
            return ['ok' => false, 'error' => 'worker died'];
        }

        $reply = $this->answered[$seq];
        unset($this->answered[$seq]);

        return $reply;
    }

    /**
     * @param array<string, mixed> $message
     * @return int the message's sequence number, 0 when it could not be written
     */
    private function send(array $message): int
    {
        if ($this->dead || is_null($this->requests)) {
            return 0;
        }

        $seq = ++$this->seq;
        $message['seq'] = $seq;
        $frame = Frame::encode($message);
        $written = 0;
        $total = strlen($frame);

        while ($written < $total) {
            $n = @fwrite($this->requests, substr($frame, $written));

            if ($n === false || $n === 0) {
                $this->die('could not be written to');

                return 0;
            }

            $written += $n;
        }

        return $seq;
    }

    /**
     * Reads what the reply pipe holds, waiting for something first when $wait is true, and takes
     * every whole frame off it.
     */
    private function pump(bool $wait): void
    {
        if ($wait) {
            $read = [$this->replies];
            $write = null;
            $except = null;

            if (@stream_select($read, $write, $except, null) === false) {
                $this->die('could not be waited on');

                return;
            }
        }

        $chunk = fread($this->replies, 65536);
        $this->inbox .= ($chunk === false) ? '' : $chunk;

        try {
            while (!is_null($frame = Frame::take($this->inbox))) {
                $this->receive($frame);
            }
        } catch (Throwable $e) {
            $this->die('wrote outside a frame: '.$e->getMessage());

            return;
        }

        if (feof($this->replies)) {
            $this->die('exited');
        }
    }

    /**
     * @param array<string, mixed> $reply
     */
    private function receive(array $reply): void
    {
        $seq = (int) ($reply['seq'] ?? 0);

        if (!isset($this->owed[$seq])) {
            $this->answered[$seq] = $reply;

            return;
        }

        [$promise, $answer] = $this->owed[$seq];
        unset($this->owed[$seq]);

        if (empty($this->owed)) {
            $this->unlisten();
        }

        $promise->resolve($answer($reply));
    }

    /**
     * The child is gone: everything it owes is settled as lost, and the next prepare() starts a new one.
     */
    private function die(string $why): void
    {
        if ($this->dead) {
            return;
        }

        $this->dead = true;

        if ($this->app->has('log')) {
            $this->app->make('log')->warning("Painting worker process [{$this->pid}] died: it {$why}.");
        }

        [$owed, $this->owed] = [$this->owed, []];
        $this->unlisten();

        foreach ($owed as [$promise, , $lost]) {
            $promise->resolve($lost());
        }
    }

    private function listen(): void
    {
        if (!$this->listening) {
            $this->listening = true;
            $this->loop->resource($this->resource_name, $this);
        }
    }

    private function unlisten(): void
    {
        if ($this->listening) {
            $this->listening = false;
            $this->loop->forget($this->resource_name);
        }
    }

    private function close(): void
    {
        $this->unlisten();

        foreach ([$this->requests, $this->replies] as $pipe) {
            if (is_resource($pipe)) {
                fclose($pipe);
            }
        }

        if (is_resource($this->process)) {
            if ($this->dead) {
                proc_terminate($this->process, 9);
            }

            proc_close($this->process);
        }

        $this->process = null;
        $this->requests = null;
        $this->replies = null;
        $this->inbox = '';
        $this->answered = [];
        $this->packer->reset();
    }

    /**
     * The class of the bridge of the library config.painting.text names, when the application
     * registered one that is not the bridge being routed; its providers are registered on the
     * painting side too.
     */
    private function textBridgeClass(): ?string
    {
        $named = $this->app->has('config') ? ($this->app['config']['painting.text'] ?? null) : null;
        $key = "painting-bridge:{$named}";
        $class = (is_string($named) && ($named !== '') && isset($this->app[$key])) ? $this->app[$key]::class : null;

        return ($class === $this->bridge_class) ? null : $class;
    }
}
