<?php

namespace Surface\Graphics\Drivers\C;

use DrawListException;
use Surface\Contracts\Graphics\GraphicsException;

/** A refusal of the native store's, as the refusal every recorder gives for the same thing. */
final class CRefusals
{
    public static function of(DrawListException $refusal): GraphicsException
    {
        return $refusal->what === 'matrix'
            ? GraphicsException::transformsNotFinite($refusal)
            : new GraphicsException($refusal->getMessage(), previous: $refusal);
    }
}
