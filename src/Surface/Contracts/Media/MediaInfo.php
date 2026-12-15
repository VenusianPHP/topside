<?php

namespace Surface\Contracts\Media;

/**
 * What a decoder found in a source.
 */
final readonly class MediaInfo
{
    /**
     * @param float|null $duration seconds; null for a live source, or while unknown
     * @param int|null $width null when the source has no pictures
     * @param int|null $height null when the source has no pictures
     * @param bool $sound whether it has sound to play
     */
    public function __construct(
        public ?float $duration,
        public ?int $width,
        public ?int $height,
        public bool $sound,
    ) {}
}
