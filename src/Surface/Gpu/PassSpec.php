<?php

namespace Surface\Gpu;

use InvalidArgumentException;
use Surface\NutsAndBolts\Color;
use Surface\Contracts\Gpu\Texture;
use Surface\Contracts\Gpu\LoadAction;
use Surface\Contracts\Gpu\TextureFormat;

/**
 * A render pass wanted: the color target, what happens to it when the pass begins and the color it is cleared to; the
 * texture a multisampled color target is resolved into, or none; the stencil target or none, what happens to it and
 * the value it is cleared to.
 */
readonly class PassSpec
{
    /**
     * @throws InvalidArgumentException When the color or the resolve texture is DEPTH_STENCIL, the stencil texture is
     *                                  not, or the stencil clear value is outside 0 to 255.
     */
    public function __construct(
        public Texture $color,
        public LoadAction $load = LoadAction::CLEAR,
        public Color $clear = new Color(0.0, 0.0, 0.0, 0.0),
        public ?Texture $resolve = null,
        public ?Texture $stencil = null,
        public LoadAction $stencilLoad = LoadAction::CLEAR,
        public int $stencilClear = 0,
    ) {
        if ($color->format() === TextureFormat::DEPTH_STENCIL || $resolve?->format() === TextureFormat::DEPTH_STENCIL) {
            throw new InvalidArgumentException('A pass draws color into a color format, not DEPTH_STENCIL.');
        }
        if (! is_null($stencil) && $stencil->format() !== TextureFormat::DEPTH_STENCIL) {
            throw new InvalidArgumentException("A pass's stencil target is DEPTH_STENCIL, got {$stencil->format()->name}.");
        }
        if ($stencilClear < 0 || $stencilClear > 0xFF) {
            throw new InvalidArgumentException("A stencil is cleared to 0 to 255, got {$stencilClear}.");
        }
    }
}
