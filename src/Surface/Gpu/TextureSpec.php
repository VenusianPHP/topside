<?php

namespace Surface\Gpu;

use InvalidArgumentException;
use Surface\Contracts\Gpu\TextureUse;
use Surface\Contracts\Gpu\TextureFormat;

/** A texture wanted: its size in pixels, its format, every use it will have, and its sample count. */
readonly class TextureSpec
{
    /** @var list<TextureUse> */
    public array $uses;

    /**
     * @param list<TextureUse> $uses
     *
     * @throws InvalidArgumentException When a side or the sample count is below 1, the uses are empty or hold anything
     *                                  but a TextureUse, or a stencil or multisampled texture is to be sampled.
     */
    public function __construct(
        public int $width,
        public int $height,
        public TextureFormat $format,
        array $uses,
        public int $samples = 1,
    ) {
        if ($width < 1 || $height < 1) {
            throw new InvalidArgumentException("A texture is at least 1 by 1 pixel, got {$width} by {$height}.");
        }
        if ($samples < 1) {
            throw new InvalidArgumentException("A texture has 1 sample or more, got {$samples}.");
        }
        if ($uses === []) {
            throw new InvalidArgumentException('A texture lists at least one use.');
        }
        $listed = [];
        foreach ($uses as $use) {
            if (! $use instanceof TextureUse) {
                throw new InvalidArgumentException('A texture\'s uses are TextureUse cases, got '.get_debug_type($use).'.');
            }
            $listed[$use->name] = $use;
        }
        $this->uses = array_values($listed);
        if ($this->uses(TextureUse::SAMPLED) && $format === TextureFormat::DEPTH_STENCIL) {
            throw new InvalidArgumentException('A DEPTH_STENCIL texture is never sampled.');
        }
        if ($this->uses(TextureUse::SAMPLED) && $samples > 1) {
            throw new InvalidArgumentException("A texture of {$samples} samples is never sampled; resolve it into one that is.");
        }
    }

    public function uses(TextureUse $use): bool
    {
        return in_array($use, $this->uses, true);
    }
}
