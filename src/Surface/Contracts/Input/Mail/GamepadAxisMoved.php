<?php

namespace Surface\Contracts\Input\Mail;

use Surface\Contracts\Input\GamepadAxis;

/**
 * An axis changed since the last turn: a stick -1 to 1 with +y down, a trigger 0 to 1.
 */
final readonly class GamepadAxisMoved implements InputMail
{
    public function __construct(
        public string $id,
        public GamepadAxis $axis,
        public float $value,
    ) {}
}
