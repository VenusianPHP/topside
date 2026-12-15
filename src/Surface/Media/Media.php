<?php

namespace Surface\Media;

use WeakMap;
use Surface\Contracts\Media\Sound;
use Surface\Contracts\Media\PlaysSounds;
use Surface\Contracts\Media\PlaysMedia;
use Surface\Contracts\Media\MediaPlayer;
use Voyager\Contracts\Core\FrameworkCore;
use Surface\Contracts\Media\DecodesMedia;
use Surface\Media\Decoding\DecodingWorker;
use Surface\Media\Decoding\InlineDecodingWorker;
use Surface\Media\Decoding\ThreadDecodingWorker;
use Voyager\IOPools\WorkerPools\Thread\ThreadSupport;
use Voyager\Contracts\IOPools\Loop as LoopInterface;

/**
 * Sound and video, asked for statically. A player opens a file or an address and plays it; a sound is
 * loaded once and played as often as it is asked for. Both are played by the drivers config.media names,
 * which libraries' packages added.
 */
class Media
{
    private static ?self $instance = null;

    /** @var WeakMap<Player, true> the players the application holds */
    private WeakMap $players;

    /** The sound engine, once it was asked for. */
    private ?PlaysSounds $engine = null;

    /** @var array<string, Sound> by file, and whether it is streamed */
    private array $sounds = [];

    /** What turns them, while it is on the loop. */
    private ?MediaPoller $poller = null;

    /** @var array<string, true> the roles whose missing driver was logged, so it is logged once */
    private array $logged = [];

    // Private constructor prevents direct instantiation via `new`
    private function __construct(
        public readonly FrameworkCore $app
    ) {
        $this->players = new WeakMap();
    }

    public static function make(FrameworkCore $app): Media
    {
        self::$instance = new self($app);

        return self::$instance;
    }

    /**
     * A new player. It plays while the application holds it.
     *
     * @return MediaPlayer|null null, with the reason logged, when config names no driver a package
     *                          added, or the application has no event loop
     */
    public static function player(): ?MediaPlayer
    {
        return self::$instance?->newPlayer();
    }

    /**
     * The sound in a file, loaded the first time it is asked for.
     *
     * @param bool $stream whether the file is read as it plays, as for music
     * @return Sound|null null, with the reason logged, when there is no sound engine or it cannot play
     *                    the file
     */
    public static function sound(string $file, bool $stream = false): ?Sound
    {
        return self::$instance?->loadSound($file, $stream);
    }

    /**
     * The sound engine, for the volume over every sound.
     */
    public static function sounds(): ?PlaysSounds
    {
        return self::$instance?->soundEngine();
    }

    /**
     * Closes every player, frees every sound, and lets the sound engine go.
     */
    public static function close(): void
    {
        self::$instance?->closeAll();
    }

    private function newPlayer(): ?Player
    {
        $results = null;

        if (is_null($this->loop())) {
            $this->logOnce('player', 'Media is not played: the application has no event loop to play it on.');
        } elseif ($driver = $this->playerDriver()) {
            $results = new Player($driver, $this->post(...), $this->keepTurning(...));
            $this->players[$results] = true;
        }

        return $results;
    }

    /**
     * The player config names, or the decoder and the output it names instead, joined.
     */
    private function playerDriver(): ?PlaysMedia
    {
        $config = $this->app['config'];
        [$player, $decoder, $output] = [$config['media.player'], $config['media.decoder'], $config['media.output']];
        $players = $this->app->make(MediaPlayerManager::class);
        $results = null;

        if (!$player && $decoder && $output) {
            $decoders = $this->app->make(MediaDecoderManager::class);
            $outputs = $this->app->make(SoundOutputManager::class);

            if ($this->available('decoder', $decoder, $decoders) && $this->available('output', $output, $outputs)) {
                $results = new JoinedPlayer(
                    $decoders->decoder($decoder),
                    $this->decodingWorker(...),
                    fn() => $outputs->output($output),
                );
            }
        } elseif ($this->available('player', $player, $players)) {
            $results = $players->player($player);
        }

        return $results;
    }

    /**
     * A thread for the decoder where this PHP has them and the library may run on one; the loop if not.
     */
    private function decodingWorker(DecodesMedia $decoder): DecodingWorker
    {
        $threads = extension_loaded('parallel') && $decoder->leavesThread() && ThreadSupport::probe()->supported;

        return $threads
            ? new ThreadDecodingWorker($decoder::class, $this->app->basePath('vendor/autoload.php'))
            : new InlineDecodingWorker($decoder);
    }

    private function loadSound(string $file, bool $stream): ?Sound
    {
        $key = ($stream ? 'stream:' : 'whole:').$file;

        if (!isset($this->sounds[$key]) && ($engine = $this->soundEngine())) {
            if ($sound = $engine->load($file, $stream)) {
                $this->sounds[$key] = $sound;
            } else {
                $this->logFailure("A sound was not loaded: the sound engine cannot play [{$file}].");
            }
        }

        if (isset($this->sounds[$key])) {
            $this->keepTurning();
        }

        return $this->sounds[$key] ?? null;
    }

    private function soundEngine(): ?PlaysSounds
    {
        if (is_null($this->engine)) {
            $name = $this->app['config']['media.sounds'];
            $drivers = $this->app->make(SoundEngineManager::class);

            if ($this->available('sounds', $name, $drivers)) {
                $this->engine = $drivers->driver($name);
            }
        }

        return $this->engine;
    }

    /**
     * Whether config names a driver for the role and a package added it. What is missing is logged.
     */
    private function available(
        string $role,
        ?string $name,
        MediaPlayerManager|SoundEngineManager|MediaDecoderManager|SoundOutputManager $drivers,
    ): bool {
        $joined = ($role === 'player') ? ', nor both a [media.decoder] and a [media.output] to play it with' : '';
        $refusal = match (true) {
            is_null($name) || ($name === '') => "config names no driver in [media.{$role}]{$joined}",
            !$drivers->registered($name) => "no package registered a driver named [{$name}] for [media.{$role}]",
            default => null,
        };

        if ($refusal) {
            $this->logOnce($role, "Media is not played: {$refusal}.");
        }

        return is_null($refusal);
    }

    /**
     * Turns every open player and the sound engine, then keeps the poller that suits what is left.
     */
    private function turn(): void
    {
        foreach ($this->openPlayers() as $player) {
            $player->turn();
        }

        $this->engine?->turn();

        $open = $this->openPlayers();

        $this->poll(match (true) {
            ($this->engine?->playing() ?? false) || array_any($open, fn (Player $player) => $player->status()->busy()) => MediaPoller::class,
            ($open !== []) || $this->engine => IdleMediaPoller::class,
            default => null,
        });
    }

    /**
     * Something was asked for, so the loop runs at least until the next turn has looked at it.
     */
    private function keepTurning(): void
    {
        $this->poll(MediaPoller::class);
    }

    /**
     * @param class-string<MediaPoller>|null $kind null to take the poller off the loop
     */
    private function poll(?string $kind): void
    {
        $current = $this->poller ? $this->poller::class : null;

        if ($kind !== $current) {
            $this->poller = is_null($kind) ? null : new $kind($this->turn(...));

            if ($this->poller) {
                $this->loop()?->resource('media:poll', $this->poller);
            } else {
                $this->loop()?->forget('media:poll');
            }
        }
    }

    /**
     * @return list<Player>
     */
    private function openPlayers(): array
    {
        $results = [];

        foreach ($this->players as $player => $held) {
            if ($player->turns()) {
                $results[] = $player;
            }
        }

        return $results;
    }

    private function closeAll(): void
    {
        foreach ($this->players as $player => $held) {
            $player->close();
        }

        ThreadDecodingWorker::sweep(true);

        foreach ($this->sounds as $sound) {
            $sound->release();
        }

        $this->engine?->release();
        $this->app->make(SoundEngineManager::class)->forgetDrivers();
        $this->sounds = [];
        $this->engine = null;
        $this->poll(null);
    }

    private function post(object $mail): void
    {
        $this->loop()?->post($mail);
    }

    private function loop(): ?LoopInterface
    {
        return $this->app->has('event-loop') ? $this->app->make('event-loop') : null;
    }

    private function logOnce(string $role, string $message): void
    {
        if (!isset($this->logged[$role])) {
            $this->logged[$role] = true;
            $this->logFailure($message);
        }
    }

    private function logFailure(string $message): void
    {
        if ($this->app->has('log')) {
            $this->app->make('log')->warning($message);
        }
    }
}
