<?php

namespace Surface\Painting\Routing;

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

/**
 * Runs a painting library in a child PHP process that paints into POSIX shared memory.
 *
 * Messages go down the child's STDIN and replies come back on its descriptor 3, both as Voyager's
 * process frames. The child's STDOUT and STDERR are this process's own, so whatever a library or PHP
 * prints there never reaches the reply pipe. While a frame is owed, the reply pipe is a loop resource
 * and the loop settles the frame's promise when its reply arrives.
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

    /** @var array<int, array{0: Promise, 1: string}> the promise and painter name of each frame owed */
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
        $promise = $this->loop->promise();

        if ($this->dead || is_null($this->process)) {
            $promise->resolve(PaintingFrameResult::failed('worker died'));

            return $promise;
        }

        try {
            $payload = $this->packer->pack($buffer);
        } catch (Throwable $e) {
            $promise->resolve(PaintingFrameResult::failed($e->getMessage()));

            return $promise;
        }

        $seq = $this->send([
            'cmd' => 'render',
            'name' => $name,
            'payload' => $payload,
            'changed' => array_map(fn(Rect $r) => [$r->x, $r->y, $r->width, $r->height], $changed),
        ]);

        if ($seq === 0) {
            $promise->resolve(PaintingFrameResult::failed('worker died'));

            return $promise;
        }

        $this->owed[$seq] = [$promise, $name];
        $this->listen();

        return $promise;
    }

    public function release(string $name): void
    {
        if (!is_null($this->process) && !$this->dead) {
            $this->request(['cmd' => 'release', 'name' => $name]);
        }

        ($this->buffers[$name] ?? null)?->close();
        unset($this->buffers[$name]);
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
    private function ensureStarted(): void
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

        $reply = $this->request([
            'cmd' => 'boot',
            'bridge_class' => $this->bridge_class,
            'text_bridge_class' => $this->textBridgeClass(),
            'config' => $this->app->has('config') ? $this->app['config']->all() : [],
            'fonts' => PaintingWorkerHost::sendableFonts(),
        ]);

        if (!($reply['ok'] ?? false)) {
            $this->close();

            throw new RuntimeException('Painting worker process failed to boot: '.($reply['error'] ?? 'unknown error'));
        }

        if ($restart) {
            foreach (array_keys($this->buffers) as $name) {
                $this->buffers[$name]?->close();
                $this->buffers[$name] = null;
                $this->request(['cmd' => 'attach', 'name' => $name]);
            }
        }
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

        [$promise, $name] = $this->owed[$seq];
        unset($this->owed[$seq]);

        if (empty($this->owed)) {
            $this->unlisten();
        }

        $promise->resolve(new PaintingFrameResult(
            (bool) ($reply['ok'] ?? false),
            array_map(fn(array $r) => new Rect($r[0], $r[1], $r[2], $r[3]), $reply['repainted'] ?? []),
            ($this->buffers[$name] ?? null)?->memory(),
            error: $reply['error'] ?? null,
        ));
    }

    /**
     * The child is gone: every frame it owes fails, and the next prepare() starts a new one.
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

        foreach ($owed as [$promise]) {
            $promise->resolve(PaintingFrameResult::failed('worker died'));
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
