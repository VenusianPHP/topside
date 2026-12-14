<?php

namespace Surface\Contracts\Drawing;

/**
 * The shape of the pixels a host shows.
 */
final readonly class SurfaceGeometry
{
    /**
     * @param int $width in pixels
     * @param int $height in pixels
     * @param float $scale pixels per point; 1.0 where the host has no points
     * @param PixelFormat|null $format the format the host shows pixels in, when the host fixes one
     * @param Rotation $rotation how the host is turned
     */
    public function __construct(
        public int $width,
        public int $height,
        public float $scale = 1.0,
        public ?PixelFormat $format = null,
        public Rotation $rotation = Rotation::NONE,
    ) {}
}
