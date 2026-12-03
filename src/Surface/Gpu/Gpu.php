<?php

namespace Surface\Gpu;

use Closure;
use ReflectionException;
use Surface\Contracts\Gpu\Device;
use Surface\Contracts\Gpu\GpuDriver;
use Surface\Contracts\Gpu\SwapTarget;
use Surface\Contracts\Gpu\GpuException;

class Gpu
{
    /**
     * Registers the driver named $name: how a driver's package makes itself one of the GPU drivers.
     *
     * @throws ReflectionException
     */
    public static function extend(string $name, Closure $creator): void
    {
        /** @var GpuManager $mgr */
        $mgr = app('gpu');
        $mgr->extend($name, $creator);
    }

    /**
     * The driver named $name; null is the one gpu.default names.
     *
     * @throws ReflectionException
     * @throws GpuException When $name is null and gpu.default names no driver.
     */
    public static function driver(?string $name = null): GpuDriver
    {
        /** @var GpuManager $mgr */
        $mgr = app('gpu');
        return $mgr->driver($name);
    }

    /**
     * The device of the driver gpu.default names.
     *
     * @throws ReflectionException
     * @throws GpuException When gpu.default names no driver.
     */
    public static function device(): Device
    {
        /** @var GpuManager $mgr */
        $mgr = app('gpu');
        return $mgr->device();
    }

    /**
     * The target over a lent place, from the driver gpu.default names, which answers the same one for the same place.
     *
     * @throws ReflectionException
     * @throws GpuException When gpu.default names no driver, or the driver does not present into the place.
     */
    public static function target(object $lent): SwapTarget
    {
        /** @var GpuManager $mgr */
        $mgr = app('gpu');
        return $mgr->target($lent);
    }
}
