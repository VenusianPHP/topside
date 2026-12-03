<?php

namespace Surface\Gpu;

use InvalidArgumentException;

/** A shader's code in one language, with the entry point that language names. */
readonly class ShaderSource
{
    /** @throws InvalidArgumentException When the code or the entry point is empty. */
    public function __construct(
        public string $code,
        public string $entryPoint,
    ) {
        if ($code === '') {
            throw new InvalidArgumentException('A shader source has its code.');
        }
        if ($entryPoint === '') {
            throw new InvalidArgumentException('A shader source names its entry point.');
        }
    }
}
