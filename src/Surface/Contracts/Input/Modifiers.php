<?php

namespace Surface\Contracts\Input;

/**
 * The modifier keys held as a key went down or up; for a modifier key itself, its own modifier is on
 * as it goes down and off as it comes up. Meta is Command on macOS and the Super or Windows key
 * elsewhere.
 */
final readonly class Modifiers
{
    public function __construct(
        public bool $shift = false,
        public bool $control = false,
        public bool $alt = false,
        public bool $meta = false,
    ) {}
}
