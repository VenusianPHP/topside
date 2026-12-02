<?php

namespace Surface\Windows;

use Closure;
use ReflectionException;
use Surface\Contracts\Windows\Stager;
use Surface\Contracts\Windows\StagedWindow;
use Surface\Contracts\Windows\WindowException;

class Windows
{
    /**
     * Registers the stager named $name: how a stager's package makes itself one of the windows' stagers.
     *
     * @throws ReflectionException
     */
    public static function extend(string $name, Closure $creator): void
    {
        /** @var WindowManager $mgr */
        $mgr = app('windows');
        $mgr->extend($name, $creator);
    }

    /**
     * The stager named $name; null is the one windows.default names.
     *
     * @throws ReflectionException
     * @throws WindowException When $name is null and windows.default names no stager.
     */
    public static function stager(?string $name = null): Stager
    {
        /** @var WindowManager $mgr */
        $mgr = app('windows');
        return $mgr->driver($name);
    }

    /**
     * Opens a window of $width by $height, in the stager's own units, from the stager windows.default names.
     *
     * @throws ReflectionException
     * @throws WindowException When windows.default names no stager, or the stager cannot open it.
     */
    public static function open(string $title, int $width, int $height): StagedWindow
    {
        return self::stager()->open($title, $width, $height);
    }
}
