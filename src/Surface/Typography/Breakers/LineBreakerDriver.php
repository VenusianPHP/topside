<?php

namespace Surface\Typography\Breakers;

use Surface\Contracts\Typography\LineBreaker;

/**
 * A line breaker driver: a name and the breaker it gives. A package that finds break points registers one on the
 * breakers manager, app('typography.breakers')->extend().
 */
abstract class LineBreakerDriver
{
    /** The name it is registered under. */
    abstract public function driver(): string;

    /** Its line breaker: one for each driver, made on first use. */
    abstract public function breaker(): LineBreaker;
}
