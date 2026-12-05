<?php

namespace Surface\NutsAndBolts;

use Surface\Contracts\Typography\TypographyException;

/**
 * What a line breaker wrote into a BreakMemory: the byte value that says a line may end after that byte, and the
 * byte value that says a line must end after it; any other value says it may not.
 */
readonly class BreakValues
{
    /** @throws TypographyException When either is not a byte value, or both are the same byte. */
    public function __construct(
        public int $may,
        public int $must,
    ) {
        if ($may < 0 || $may > 255) {
            throw new TypographyException("A break byte value is 0 to 255, got {$may}.");
        }
        if ($must < 0 || $must > 255) {
            throw new TypographyException("A break byte value is 0 to 255, got {$must}.");
        }
        if ($may === $must) {
            throw new TypographyException("A line breaker's may and must values differ, both got {$may}.");
        }
    }
}
