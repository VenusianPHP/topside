<?php

namespace Venusian\Topside\Tests\Fakes\Engines;

use Surface\Contracts\Gpu\Texture;
use Surface\Contracts\Gpu\SwapTarget;
use Surface\Contracts\Engines\EngineException;

/** A frame over a lent place on a card: it gives its swap target and its texture, and no pixel memory. */
class FakeSwapFrame extends FakeFrame
{
    public function __construct(
        public readonly SwapTarget $target,
        public readonly Texture $texture,
    ) {
        [$width, $height] = $texture->size();
        parent::__construct([Texture::class, SwapTarget::class], $width, $height);
    }

    public function give(string $form): object
    {
        $this->given[] = $form;

        return match ($form) {
            SwapTarget::class => $this->target,
            Texture::class => $this->texture,
            default => throw EngineException::formNotGiven($form, $this->gives),
        };
    }
}
