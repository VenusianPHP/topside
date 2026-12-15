<?php

namespace Surface\Input;

use Closure;
use Surface\Contracts\Input\GamepadAxis;
use Surface\Contracts\Input\GamepadButton;
use Surface\Contracts\Input\ReadsGamepads;
use Surface\Contracts\Input\GamepadSnapshot;
use Surface\Contracts\Input\Mail\GamepadAxisMoved;
use Surface\Contracts\Input\Mail\GamepadConnected;
use Surface\Contracts\Input\Mail\GamepadDisconnected;
use Surface\Contracts\Input\Mail\GamepadButtonPressed;
use Surface\Contracts\Input\Mail\GamepadButtonReleased;

/**
 * The game controllers a driver reads. Each turn their state is compared with the last turn's, and
 * what changed is posted: a controller that came, each button and axis that moved, one that went.
 */
class Gamepads
{
    /** @var array<string, GamepadSnapshot> by id */
    private array $last = [];

    /**
     * @param Closure(object): void $post
     */
    public function __construct(
        private readonly ReadsGamepads $driver,
        private readonly Closure $post,
    ) {}

    public function driver(): ReadsGamepads
    {
        return $this->driver;
    }

    /**
     * @return array<string, GamepadSnapshot> the connected controllers as last read, by id
     */
    public function all(): array
    {
        return $this->last;
    }

    /**
     * Reads every controller and posts what changed since the last read. A controller that came is
     * compared with one at rest; one that went has its held buttons let go first.
     */
    public function read(): void
    {
        $now = [];
        foreach($this->driver->snapshots() as $pad)
        {
            $now[$pad->id] = $pad;
        }

        foreach($this->last as $id => $was)
        {
            if(!isset($now[$id]))
            {
                $this->changes($was, new GamepadSnapshot($id, $was->name));
                ($this->post)(new GamepadDisconnected($id, $was->name));
            }
        }

        foreach($now as $id => $pad)
        {
            if(!isset($this->last[$id]))
            {
                ($this->post)(new GamepadConnected($id, $pad->name));
            }

            $this->changes($this->last[$id] ?? new GamepadSnapshot($id, $pad->name), $pad);
        }

        $this->last = $now;
    }

    private function changes(GamepadSnapshot $was, GamepadSnapshot $now): void
    {
        foreach(GamepadButton::cases() as $button)
        {
            if($now->pressed($button) !== $was->pressed($button))
            {
                ($this->post)($now->pressed($button)
                    ? new GamepadButtonPressed($now->id, $button)
                    : new GamepadButtonReleased($now->id, $button));
            }
        }

        foreach(GamepadAxis::cases() as $axis)
        {
            if($now->axis($axis) != $was->axis($axis))
            {
                ($this->post)(new GamepadAxisMoved($now->id, $axis, $now->axis($axis)));
            }
        }
    }
}
