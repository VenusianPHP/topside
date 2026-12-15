<?php

namespace Surface\Contracts\Input;

/**
 * One game controller's state as its library last read it: each of the fifteen buttons, and each of
 * the six axes in the ranges GamepadAxis gives.
 */
final readonly class GamepadSnapshot
{
    /** @var array<string, bool> by GamepadButton value */
    public array $buttons;

    /** @var array<string, float> by GamepadAxis value */
    public array $axes;

    /**
     * @param string $id the controller's id for as long as it stays connected, prefixed with its driver's name
     * @param array<string, bool> $buttons by GamepadButton value; a button left out is up
     * @param array<string, float> $axes by GamepadAxis value; an axis left out is at rest
     */
    public function __construct(
        public string $id,
        public string $name,
        array $buttons = [],
        array $axes = [],
    ) {
        $whole = [];
        foreach(GamepadButton::cases() as $button)
        {
            $whole[$button->value] = (bool) ($buttons[$button->value] ?? false);
        }

        // Each axis is held to its range: a trigger never reads below rest, a stick never past its edge.
        $rest = [];
        foreach(GamepadAxis::cases() as $axis)
        {
            $low = in_array($axis, [GamepadAxis::LEFT_TRIGGER, GamepadAxis::RIGHT_TRIGGER], true) ? 0.0 : -1.0;
            $rest[$axis->value] = max($low, min(1.0, (float) ($axes[$axis->value] ?? 0.0)));
        }

        $this->buttons = $whole;
        $this->axes = $rest;
    }

    public function pressed(GamepadButton $button): bool
    {
        return $this->buttons[$button->value];
    }

    public function axis(GamepadAxis $axis): float
    {
        return $this->axes[$axis->value];
    }
}
