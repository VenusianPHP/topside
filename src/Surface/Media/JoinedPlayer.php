<?php

namespace Surface\Media;

use Closure;
use Surface\Contracts\Media\MediaInfo;
use Surface\Contracts\Media\PlaysMedia;
use Surface\Contracts\Media\VideoFrame;
use Surface\Media\Decoding\FramePool;
use Surface\Contracts\Media\MediaStatus;
use Surface\Contracts\Media\SoundFormat;
use Surface\Contracts\Media\DecodesMedia;
use Surface\Contracts\Media\PlaysSamples;
use Surface\Media\Decoding\DecodingWorker;

/**
 * A decoder and a sound output as one player. A little is decoded ahead of time. The sound that was
 * heard says what time it is, and each picture is shown when its time has come: a gap in the sound is
 * heard, and a late picture is not seen. A source with no sound goes by the clock.
 */
class JoinedPlayer implements PlaysMedia
{
    private MediaStatus $status = MediaStatus::EMPTY;

    private ?string $error = null;

    private ?MediaInfo $info = null;

    private ?DecodingWorker $worker = null;

    private ?PlaysSamples $output = null;

    /** What the output takes; null without a device, or when the source has no sound. */
    private ?SoundFormat $sound = null;

    private ?FramePool $pool = null;

    /** @var list<array{int, float}> the decoded pictures not shown yet: each one's buffer and time */
    private array $pictures = [];

    /** @var list<int> the picture buffers the decoder is filling */
    private array $lent = [];

    /** Whether nothing more of each comes. */
    private bool $pictures_end = false;

    private bool $sound_end = false;

    private float $position = 0.0;

    /** When the position was last moved by the clock, in seconds. */
    private float $moved = 0.0;

    /** The time up to which the output was given sound; null when it was given none. */
    private ?float $given_to = null;

    /** Where the decoder is still to go. */
    private ?float $seek = null;

    /** Whether nothing was decoded yet since it was opened or moved. Time stands still until then. */
    private bool $settling = false;

    /** Whether the next picture is shown whatever its time, as the first one at a new place. */
    private bool $show_next = false;

    private float $volume = 1.0;

    private bool $muted = false;

    private bool $loop = false;

    /**
     * @param Closure(DecodesMedia): DecodingWorker $worker_for makes what runs the decoder, for each source
     * @param Closure(): PlaysSamples $output_for makes the output, for each source: a decoder that is
     *                                            let go while it works still writes to the last one
     */
    public function __construct(
        private readonly DecodesMedia $decoder,
        private readonly Closure $worker_for,
        private readonly Closure $output_for,
    ) {}

    public function open(string $source): bool
    {
        $this->output = ($this->output_for)();
        $this->sound = $this->output->open(48_000, 2);
        $this->applyVolume();

        $this->worker = ($this->worker_for)($this->decoder);
        $this->worker->send([
            'do' => 'open',
            'source' => $source,
            'rate' => $this->sound?->rate,
            'channels' => $this->sound?->channels,
        ]);
        $this->error = null;
        $this->status = MediaStatus::OPENING;

        return true;
    }

    public function close(): void
    {
        if ($this->worker?->busy()) {
            // The decoder may be writing to both. They are let go once it is done.
            $this->output->pause();
            $this->worker->retire([$this->pool, $this->output]);
        } else {
            $this->worker?->retire([]);
            $this->output?->close();
        }

        $this->worker = null;
        $this->output = null;
        $this->info = null;
        $this->sound = null;
        $this->pool = null;
        $this->pictures = $this->lent = [];
        $this->position = 0.0;
        $this->given_to = $this->seek = null;
        $this->pictures_end = $this->sound_end = false;
        $this->settling = $this->show_next = false;
        $this->status = MediaStatus::EMPTY;
    }

    public function play(): void
    {
        $this->status = MediaStatus::PLAYING;
        $this->moved = microtime(true);

        if (!$this->settling) {
            $this->startSound();
        }
    }

    public function pause(): void
    {
        $this->status = MediaStatus::PAUSED;
        $this->output->pause();
    }

    public function seek(float $seconds): void
    {
        if ($this->status === MediaStatus::ENDED) {
            $this->status = MediaStatus::PAUSED;
        }

        $this->moveTo(min($seconds, $this->info->duration ?? $seconds));
    }

    public function setVolume(float $volume): void
    {
        $this->volume = $volume;
        $this->applyVolume();
    }

    public function setMuted(bool $muted): void
    {
        $this->muted = $muted;
        $this->applyVolume();
    }

    public function setLoop(bool $loop): void
    {
        $this->loop = $loop;
    }

    public function turn(): void
    {
        $this->takeAnswer();

        if ($this->info && !$this->settling) {
            if ($this->status === MediaStatus::PLAYING) {
                $this->movePosition();
            }

            $this->dropLatePictures();

            if (($this->status === MediaStatus::PLAYING) && $this->finished()) {
                $this->finish();
            }
        }

        $this->askForMore();
    }

    public function status(): MediaStatus
    {
        return $this->status;
    }

    public function error(): ?string
    {
        return $this->error;
    }

    public function position(): float
    {
        return $this->position;
    }

    public function duration(): ?float
    {
        return $this->info?->duration;
    }

    public function size(): ?array
    {
        return is_null($this->info?->width) ? null : [$this->info->width, $this->info->height];
    }

    public function frame(): ?VideoFrame
    {
        $results = null;

        if (($this->pictures !== []) && ($this->show_next || $this->isDue($this->pictures[0]))) {
            [$buffer, $time] = array_shift($this->pictures);
            $this->show_next = false;
            $results = $this->pool->frame($buffer, $time);
        }

        return $results;
    }

    private function takeAnswer(): void
    {
        if ($answer = $this->worker?->answer()) {
            match (true) {
                is_null($this->info) => $this->opened($answer),
                !is_null($this->seek) => $this->takeBack(),
                default => $this->filled($answer),
            };
        }
    }

    /**
     * @param array<string, mixed> $answer
     */
    private function opened(array $answer): void
    {
        if (isset($answer['error'])) {
            $this->fail($answer['error']);
        } elseif (is_null($answer['width']) && !$answer['sound']) {
            $this->fail('It has no picture, and no sound that can be played.');
        } else {
            $this->info = new MediaInfo($answer['duration'], $answer['width'], $answer['height'], $answer['sound']);

            if (is_null($this->info->width)) {
                $this->pictures_end = true;
            } else {
                // Four are decoded ahead. The others are for whoever draws them: one shown, one recorded.
                $this->pool = new FramePool($this->info->width, $this->info->height, 6);
            }

            if ($this->pool && !$this->pool->ready()) {
                $this->fail('There is no memory for its pictures. They need ext-posi.');
            } else {
                $this->sound_end = !$this->info->sound;
                $this->settling = $this->show_next = true;
            }
        }
    }

    /**
     * @param array<string, mixed> $answer
     */
    private function filled(array $answer): void
    {
        $pictures = $answer['pictures'] ?? [];

        foreach (array_diff($this->lent, array_column($pictures, 0)) as $unused) {
            $this->pool->give($unused);
        }

        array_push($this->pictures, ...$pictures);

        if ($frames = $answer['frames'] ?? 0) {
            $this->output->wrote($frames);
            $this->given_to = $answer['time'] + $frames / $this->sound->rate;
        }

        $this->lent = [];
        $this->pictures_end = $this->pictures_end || ($answer['pictures_end'] ?? false);
        $this->sound_end = $this->sound_end || ($answer['sound_end'] ?? false);

        if (isset($answer['error'])) {
            $this->fail($answer['error']);
        } elseif ($this->settling) {
            $this->settle();
        }
    }

    /**
     * The first of a new place is decoded, so time goes on from there.
     */
    private function settle(): void
    {
        $this->settling = false;

        if ($this->status === MediaStatus::OPENING) {
            $this->status = MediaStatus::READY;
        } elseif ($this->status === MediaStatus::PLAYING) {
            $this->moved = microtime(true);
            $this->startSound();
        }
    }

    /**
     * What was decoded for a place that was left is not used.
     */
    private function takeBack(): void
    {
        foreach ($this->lent as $buffer) {
            $this->pool->give($buffer);
        }

        $this->lent = [];
    }

    private function askForMore(): void
    {
        if ($this->info && $this->worker && !$this->worker->busy()) {
            $pictures = [];
            $most = min($this->worker->pictures(), 4 - count($this->pictures));

            while (!$this->pictures_end && (count($pictures) < $most) && !is_null($buffer = $this->pool->take())) {
                $memory = $this->pool->memory($buffer);
                $pictures[] = [$buffer, $memory->address, $memory->pitch];
            }

            // The decoder writes where the output takes it from. Less than a fiftieth of a second is not
            // worth asking for.
            $room = $this->sound_end ? 0 : $this->output->room();
            $room = ($room < intdiv($this->sound->rate ?? 0, 50)) ? 0 : $room;

            if (($pictures !== []) || $room || !is_null($this->seek)) {
                $this->lent = array_column($pictures, 0);
                $this->worker->send([
                    'do' => 'fill',
                    'seek' => $this->seek,
                    'pictures' => $pictures,
                    'sound' => $room ? [$this->output->address(), $room] : null,
                    'silent' => $this->loudness() === 0.0,
                ]);
                $this->seek = null;
            }
        }
    }

    private function moveTo(float $seconds): void
    {
        $this->output->pause();
        $this->output->clear();

        foreach ($this->pictures as [$buffer]) {
            $this->pool->give($buffer);
        }

        $this->pictures = [];
        $this->pictures_end = is_null($this->info->width);
        $this->sound_end = !$this->info->sound;
        $this->position = $this->seek = $seconds;
        $this->given_to = null;
        $this->settling = $this->show_next = true;
        $this->askForMore();
    }

    private function movePosition(): void
    {
        $now = microtime(true);

        $heard = is_null($this->given_to) ? 0.0 : $this->given_to - $this->output->queued();

        if ($heard > $this->position) {
            $this->position = $heard;
        } elseif (!$this->soundGoesOn()) {
            $this->position += $now - $this->moved;
        }

        $this->moved = $now;
    }

    /**
     * Whether there is sound still to be heard.
     */
    private function soundGoesOn(): bool
    {
        return $this->info->sound && (!$this->sound_end || ($this->output->queued() > 0.0));
    }

    private function startSound(): void
    {
        if ($this->info->sound) {
            $this->output->start();
        }
    }

    /**
     * A picture whose time is over before anybody asked for it gives way to the next.
     */
    private function dropLatePictures(): void
    {
        while ((count($this->pictures) > 1) && $this->isDue($this->pictures[1])) {
            [$buffer] = array_shift($this->pictures);
            $this->pool->give($buffer);
        }
    }

    /**
     * @param array{int, float} $picture
     */
    private function isDue(array $picture): bool
    {
        return $picture[1] <= $this->position;
    }

    private function finished(): bool
    {
        return $this->pictures_end
            && !$this->worker->busy()
            && !$this->soundGoesOn()
            && (($this->pictures === []) || $this->isDue($this->pictures[array_key_last($this->pictures)]));
    }

    private function finish(): void
    {
        if ($this->loop) {
            $this->moveTo(0.0);
        } else {
            $this->output->pause();
            $this->status = MediaStatus::ENDED;
        }
    }

    private function fail(string $error): void
    {
        $this->close();
        $this->error = $error;
        $this->status = MediaStatus::FAILED;
    }

    private function applyVolume(): void
    {
        $this->output?->setVolume($this->loudness());
    }

    private function loudness(): float
    {
        return $this->muted ? 0.0 : $this->volume;
    }
}
