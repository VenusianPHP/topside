<?php

namespace Surface\Painting\Routing;

use Closure;
use Throwable;
use parallel\Channel;
use parallel\Runtime;
use RuntimeException;
use Surface\Drawing\CommandBuffer;
use Voyager\Contracts\IOPools\Promise;
use Voyager\Contracts\Core\FrameworkCore;
use Voyager\IOPools\Resources\WakeSource;
use Voyager\IOPools\Waiter\Wakes\Readable;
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
 * Runs a painting library on an ext-parallel thread that paints into memory this process can read
 * at the same address.
 *
 * Messages and replies cross on two buffered channels. A channel has no descriptor to wait on, so
 * the thread rings a unix socket, the bell, once for each reply it sends, as Voyager's ThreadWorker
 * does. While a frame is owed, the bell is a loop resource, and each ring takes one reply off the
 * channel and settles its frame.
 *
 * The twins that do not wait send their message and are settled the same way. Starting the thread
 * is still waited for, once for each worker: ext-parallel runs the autoloader on the new thread
 * before it hands the runtime over, and the thread connects its bell before it boots the library.
 * Booting the library, and everything after it, is not waited for.
 */
class ThreadPaintingWorker extends WakeSource implements PaintingWorker
{
    private static int $workers = 0;

    private readonly string $resource_name;

    private ?Runtime $runtime = null;

    private ?Channel $inbox = null;

    private ?Channel $outbox = null;

    /** @var resource|null */
    private $bell = null;

    private int $seq = 0;

    /** how many replies the thread has rung for, and how many have been taken off the channel */
    private int $rung = 0;

    private int $taken = 0;

    private bool $dead = false;

    private bool $listening = false;

    /**
     * Each message answered later: its promise, what its reply settles the promise with, and what a
     * thread that died settles it with.
     *
     * @var array<int, array{0: Promise, 1: Closure(array<string, mixed>): mixed, 2: Closure(): mixed}>
     */
    private array $owed = [];

    /** @var array<int, array<string, mixed>> replies to blocking requests that arrived */
    private array $answered = [];

    /** @var array<string, ?PixelMemory> */
    private array $memories = [];

    /** @var array<string, PresentSync> how each painter last said it shows its frames */
    private array $shows = [];

    private CommandBufferPacker $packer;

    /**
     * @param class-string $bridge_class
     */
    public function __construct(
        private readonly string $bridge_class,
        private readonly string $autoload_path,
        private readonly FrameworkCore $app,
        private readonly LoopInterface $loop,
    ) {
        $this->packer = new CommandBufferPacker(true);
        $this->resource_name = 'painting-thread-worker-'.(++self::$workers);
    }

    /**
     * Runs on the thread: rings the bell's socket, builds the painting side, then answers each message
     * and rings once per reply until it is told to shut down.
     *
     * $boot is the bridge class, the config and the fonts, serialized. parallel hands a thread the
     * same interned copy of a string that every other thread holds, and a class name looked up
     * through such a copy can resolve to another class on the thread; unserializing here gives the
     * thread strings of its own, as a shader set gets when it crosses.
     */
    public static function serve(
        Channel $inbox,
        Channel $outbox,
        string $bell_path,
        string $autoload,
        string $boot,
    ): void {
        $bell = stream_socket_client('unix://'.$bell_path, $errno, $errstr, 5.0);

        if ($bell === false) {
            return;
        }

        $host = null;
        $boot_error = '';

        try {
            ['bridge_class' => $bridge_class, 'text_bridge_class' => $text_bridge_class, 'config' => $config, 'fonts' => $fonts] = unserialize($boot);
            $host = PaintingWorkerHost::boot($autoload, $bridge_class, $config, $fonts, $text_bridge_class);
        } catch (Throwable $e) {
            $boot_error = $e::class.': '.$e->getMessage();
        }

        while (true) {
            $message = $inbox->recv();
            $outbox->send(is_null($host)
                ? ['ok' => false, 'error' => $boot_error, 'seq' => $message['seq'] ?? 0]
                : $host->handle($message));
            @fwrite($bell, '!');

            if (($message['cmd'] ?? '') === 'shutdown') {
                break;
            }
        }

        fclose($bell);
    }

    public function route(): PaintingRoute
    {
        return PaintingRoute::THREAD;
    }

    public function painterCount(): int
    {
        return count($this->memories);
    }

    public function attach(string $name): void
    {
        $this->ensureStarted();

        if (!array_key_exists($name, $this->memories)) {
            $this->memories[$name] = null;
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

        return $this->prepared($name, $this->request($this->prepareMessage($name, $geometry, $format, $into)));
    }

    /**
     * A thread shares the caller's address space, so the handle crosses as its address.
     */
    public function prepareOn(string $name, SurfaceGeometry $geometry, NativeHandle $handle, ?string $api = null): bool
    {
        $this->attach($name);

        return $this->preparedOn($name, $this->request($this->prepareOnMessage($name, $geometry, $handle, $api)));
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
        if ($this->dead || is_null($this->runtime)) {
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
                $this->memories[$name] ?? null,
                error: $reply['error'] ?? null,
            ),
            fn() => PaintingFrameResult::failed('worker died'),
        );
    }

    public function release(string $name): void
    {
        if (!is_null($this->runtime) && !$this->dead) {
            $this->request(['cmd' => 'release', 'name' => $name]);
        }

        unset($this->memories[$name]);
    }

    public function attaching(string $name): Promise
    {
        $this->ensureStarted();

        if (array_key_exists($name, $this->memories)) {
            return $this->settled(true);
        }

        $this->memories[$name] = null;

        return $this->later(['cmd' => 'attach', 'name' => $name], fn(array $reply) => (bool) ($reply['ok'] ?? false), fn() => false);
    }

    public function preparing(
        string $name,
        SurfaceGeometry $geometry,
        PixelFormat $format = PixelFormat::ARGB8888,
        ?PixelMemory $into = null,
    ): Promise {
        $this->attaching($name);

        return $this->later(
            $this->prepareMessage($name, $geometry, $format, $into),
            fn(array $reply) => $this->prepared($name, $reply),
            fn() => null,
        );
    }

    public function preparingOn(string $name, SurfaceGeometry $geometry, NativeHandle $handle, ?string $api = null): Promise
    {
        $this->attaching($name);

        return $this->later(
            $this->prepareOnMessage($name, $geometry, $handle, $api),
            fn(array $reply) => $this->preparedOn($name, $reply),
            fn() => false,
        );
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
     * The painter is no longer counted from the moment this is called; its target is let go when the
     * thread answers.
     */
    public function releasing(string $name): Promise
    {
        unset($this->memories[$name]);

        return $this->later(['cmd' => 'release', 'name' => $name], fn(array $reply) => true, fn() => true);
    }

    public function telling(string $name, string $drawer, string $message): Promise
    {
        $this->attaching($name);

        return $this->later(
            ['cmd' => 'drawer', 'name' => $name, 'drawer' => $drawer, 'message' => $message],
            fn(array $reply) => $reply,
            fn() => ['ok' => false, 'error' => "Drawer [{$drawer}] was not told: the painting thread is gone."],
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
            fn(array $reply) => $this->said($name, $reply),
            fn() => false,
        );
    }

    public function leaving(string $name): Promise
    {
        $this->attaching($name);

        return $this->later(
            ['cmd' => 'leave', 'name' => $name],
            fn(array $reply) => (bool) ($reply['ok'] ?? false),
            fn() => false,
        );
    }

    public function shows(string $name): PresentSync
    {
        return $this->shows[$name] ?? PresentSync::SYNCED;
    }

    /**
     * Keeps the way an answer says the painter shows its frames; whether the answer was a yes.
     *
     * @param array<string, mixed> $reply
     */
    private function said(string $name, array $reply): bool
    {
        $way = PresentSync::tryFrom((string) ($reply['sync'] ?? ''));

        if (!is_null($way)) {
            $this->shows[$name] = $way;
        }

        return (bool) ($reply['ok'] ?? false);
    }

    public function heldObjects(): int
    {
        return (int) ($this->request(['cmd' => 'held'])['held'] ?? 0);
    }

    public function shutdown(): void
    {
        foreach (array_keys($this->memories) as $name) {
            $this->release($name);
        }

        if (!is_null($this->runtime) && !$this->dead) {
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
        return ($this->dead || is_null($this->bell)) ? [] : [new Readable($this->bell)];
    }

    public function woke(array $fired): void
    {
        if ($this->dead || is_null($this->bell)) {
            return;
        }

        $this->drainBell();

        if (feof($this->bell)) {
            $this->die('closed its bell');
        }
    }

    /**
     * Reads every ring waiting on the bell and takes the reply each one follows. The thread rings for
     * every reply, a blocking request's too, and a socket holds only so many rings: one left unread
     * would in time stop the thread on its next ring.
     */
    private function drainBell(): void
    {
        while (is_resource($this->bell) && (($rings = fread($this->bell, 4096)) !== false) && ($rings !== '')) {
            $this->rung += substr_count($rings, '!');
        }

        // Each ring follows its reply onto the channel, so a reply is waiting for every ring.
        while ($this->taken < $this->rung) {
            $this->take();
        }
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

    private function ensureStarted(): void
    {
        if (!is_null($this->runtime) && !$this->dead) {
            return;
        }

        $restart = $this->dead;
        $this->close();
        $this->dead = false;

        $bell_path = sys_get_temp_dir().'/painting-bell-'.getmypid().'-'.bin2hex(random_bytes(6)).'.sock';
        $listener = stream_socket_server('unix://'.$bell_path, $errno, $errstr);

        if ($listener === false) {
            throw new RuntimeException("The painting thread's bell could not be opened at {$bell_path}: {$errstr}");
        }

        $this->inbox = new Channel(Channel::Infinite);
        $this->outbox = new Channel(Channel::Infinite);
        $this->runtime = new Runtime($this->autoload_path);
        $this->runtime->run(static function (
            Channel $inbox,
            Channel $outbox,
            string $bell_path,
            string $autoload,
            string $boot,
        ): void {
            ThreadPaintingWorker::serve($inbox, $outbox, $bell_path, $autoload, $boot);
        }, [
            $this->inbox,
            $this->outbox,
            $bell_path,
            $this->autoload_path,
            serialize([
                'bridge_class' => $this->bridge_class,
                'text_bridge_class' => $this->textBridgeClass(),
                'config' => $this->app->has('config') ? $this->app['config']->all() : [],
                'fonts' => PaintingWorkerHost::sendableFonts(),
            ]),
        ]);

        $bell = @stream_socket_accept($listener, 10.0);
        fclose($listener);
        @unlink($bell_path);

        if ($bell === false) {
            $this->close();

            throw new RuntimeException('The painting thread did not ring its bell.');
        }

        stream_set_blocking($bell, false);
        $this->bell = $bell;

        if ($restart) {
            // Sent ahead of whatever started the thread again, and answered in that order: nothing waits here.
            foreach (array_keys($this->memories) as $name) {
                $this->memories[$name] = null;
                $this->later(['cmd' => 'attach', 'name' => $name], fn(array $reply) => (bool) ($reply['ok'] ?? false), fn() => false);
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
        if ($this->dead || is_null($this->runtime)) {
            return ['ok' => false, 'error' => 'worker died'];
        }

        $seq = $this->send($message);

        while (!isset($this->answered[$seq])) {
            $this->take();
        }

        $reply = $this->answered[$seq];
        unset($this->answered[$seq]);

        $this->drainBell();

        return $reply;
    }

    /**
     * Sends a message and returns at once. The promise is settled with what $answer makes of the
     * reply when the bell wakes the loop, or with what $lost answers when the thread is gone.
     *
     * @param array<string, mixed> $message
     * @param Closure(array<string, mixed>): mixed $answer
     * @param Closure(): mixed $lost
     */
    private function later(array $message, Closure $answer, Closure $lost): Promise
    {
        if ($this->dead || is_null($this->runtime)) {
            return $this->settled($lost());
        }

        $promise = $this->loop->promise();
        $this->owed[$this->send($message)] = [$promise, $answer, $lost];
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
     * @return array<string, mixed>
     */
    private function prepareMessage(string $name, SurfaceGeometry $geometry, PixelFormat $format, ?PixelMemory $into): array
    {
        return [
            'cmd' => 'prepare',
            'name' => $name,
            'width' => $geometry->width,
            'height' => $geometry->height,
            'scale' => $geometry->scale,
            'rotation' => $geometry->rotation->name,
            'format' => $format->name,
            'into_address' => is_null($into) ? 0 : $into->address,
            'into_pitch' => is_null($into) ? 0 : $into->pitch,
        ];
    }

    /**
     * @param array<string, mixed> $reply
     */
    private function prepared(string $name, array $reply): ?PixelMemory
    {
        return $this->memories[$name] = ($reply['ok'] ?? false)
            ? new PixelMemory((int) $reply['address'], (int) $reply['pitch'])
            : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function prepareOnMessage(string $name, SurfaceGeometry $geometry, NativeHandle $handle, ?string $api): array
    {
        return [
            'cmd' => 'prepareOn',
            'name' => $name,
            'width' => $geometry->width,
            'height' => $geometry->height,
            'scale' => $geometry->scale,
            'rotation' => $geometry->rotation->name,
            'format' => $geometry->format?->name,
            'kind' => $handle->kind->name,
            'address' => $handle->address,
            'display' => $handle->display,
            'api' => $api,
        ];
    }

    /**
     * @param array<string, mixed> $reply
     */
    private function preparedOn(string $name, array $reply): bool
    {
        $this->memories[$name] = null;
        $this->said($name, $reply);

        return (bool) ($reply['ok'] ?? false);
    }

    /**
     * @param array<string, mixed> $message
     */
    private function send(array $message): int
    {
        $seq = ++$this->seq;
        $message['seq'] = $seq;
        $this->inbox->send($message);

        return $seq;
    }

    /**
     * Takes the next reply off the channel, waiting for it, and hands it to whoever it answers.
     */
    private function take(): void
    {
        $reply = $this->outbox->recv();
        $this->taken++;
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
     * The thread is gone: everything it owes is settled as lost, and the next prepare() starts a new one.
     */
    private function die(string $why): void
    {
        if ($this->dead) {
            return;
        }

        $this->dead = true;

        if ($this->app->has('log')) {
            $this->app->make('log')->warning("Painting thread [{$this->resource_name}] died: it {$why}.");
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

        if (is_resource($this->bell)) {
            fclose($this->bell);
        }

        if (!is_null($this->runtime)) {
            try {
                $this->dead ? $this->runtime->kill() : $this->runtime->close();
            } catch (Throwable) {
                // the runtime has already ended
            }
        }

        $this->inbox?->close();
        $this->outbox?->close();
        $this->runtime = null;
        $this->inbox = null;
        $this->outbox = null;
        $this->bell = null;
        $this->rung = 0;
        $this->taken = 0;
        $this->answered = [];
        $this->packer->reset();
    }
}
