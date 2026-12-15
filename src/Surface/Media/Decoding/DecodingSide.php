<?php

namespace Surface\Media\Decoding;

use Throwable;
use Surface\Contracts\Media\SoundFormat;
use Surface\Contracts\Media\DecodesMedia;
use Surface\Contracts\Drawing\PixelMemory;

/**
 * A decoder and the commands it answers, wherever it runs.
 */
class DecodingSide
{
    private ?SoundFormat $sound = null;

    /** Whether the decoder holds a piece of sound that is not all written. */
    private bool $sounding = false;

    public function __construct(
        private readonly DecodesMedia $decoder,
    ) {}

    /**
     * - open: {source, rate, channels}, answered with {duration, width, height, sound}
     * - fill: {seek, pictures, sound, silent}, as fill() takes it
     * - close
     *
     * @param array<string, mixed> $command
     * @return array<string, mixed> with the key error when it could not be done
     */
    public function handle(array $command): array
    {
        try {
            $results = match ($command['do']) {
                'open' => $this->open($command),
                'fill' => $this->fill($command),
                'close' => $this->close(),
            };
        } catch (Throwable $e) {
            $results = ['error' => $e::class.': '.$e->getMessage()];
        }

        return $results;
    }

    private function open(array $command): array
    {
        $this->sound = $command['rate'] ? new SoundFormat($command['rate'], $command['channels']) : null;
        $info = $this->decoder->open($command['source'], $this->sound);

        return $info
            ? ['duration' => $info->duration, 'width' => $info->width, 'height' => $info->height, 'sound' => $info->sound]
            : ['error' => $this->decoder->error() ?? "[{$command['source']}] cannot be read."];
    }

    /**
     * Fills the memory it is given: first the sound, which is cheap and must not run out, then the
     * pictures. After a seek, what comes before the time asked for is decoded and left out.
     *
     * @param array{seek: ?float, pictures: list<array{int, int, int}>, sound: ?array{int, int}, silent: bool} $command
     *        each picture's buffer, address and pitch; the sound's address and room in frames,
     *        and whether silence is written in its place
     */
    private function fill(array $command): array
    {
        $from = $command['seek'];

        if (!is_null($from)) {
            $this->sounding = false;
            $this->decoder->seek($from);
        }

        $results = ['pictures' => [], 'pictures_end' => false, 'frames' => 0, 'time' => null, 'sound_end' => false];

        if ($command['sound']) {
            $results = [...$results, ...$this->fillSound($command['sound'][0], $command['sound'][1], $command['silent'], $from)];
        }

        foreach ($command['pictures'] as [$buffer, $address, $pitch]) {
            do {
                $more = $this->decoder->nextPicture();
                // Half a millisecond forgives a time that was rounded.
            } while ($more && !is_null($from) && ($this->decoder->pictureTime() < $from - 0.0005));

            if (!$more) {
                $results['pictures_end'] = true;
                break;
            }

            $from = null;

            if ($this->decoder->writePicture(new PixelMemory($address, $pitch))) {
                $results['pictures'][] = [$buffer, $this->decoder->pictureTime()];
            }
        }

        if ($error = $this->decoder->error()) {
            $results['error'] = $error;
        }

        return $results;
    }

    private function fillSound(int $address, int $room, bool $silent, ?float $from): array
    {
        $results = ['frames' => 0, 'time' => null, 'sound_end' => false];

        while ($results['frames'] < $room) {
            if (!$this->sounding && !$this->decoder->nextSound()) {
                $results['sound_end'] = true;
                break;
            }

            $this->sounding = true;
            $time = $this->decoder->soundTime();
            $left = $room - $results['frames'];
            $wrote = $this->decoder->writeSound($address + $this->sound->bytes($results['frames']), $left, $silent);
            $this->sounding = $wrote === $left;

            // A piece that ends before the time asked for is written over by the next one.
            if (is_null($from) || ($time + $wrote / $this->sound->rate > $from)) {
                $from = null;
                $results['time'] ??= $time;
                $results['frames'] += $wrote;
            }
        }

        return $results;
    }

    private function close(): array
    {
        $this->decoder->close();

        return [];
    }
}
