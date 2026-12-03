<?php

namespace Surface\Gpu;

use ReflectionException;
use Voyager\NutsAndBolts\Manager;
use Surface\Contracts\Gpu\Device;
use Surface\Contracts\Gpu\GpuDriver;
use Surface\Contracts\Gpu\SwapTarget;
use Surface\Contracts\Gpu\GpuException;

/**
 * The GPU drivers. Topside registers none: each driver's package registers itself with extend() from its own
 * provider. None is the default; gpu.default names one. A target is the driver's: it answers the same one for the
 * same place.
 */
class GpuManager extends Manager
{
    /**
     * @throws ReflectionException
     * @throws GpuException When gpu.default names no driver.
     */
    public function getDefaultDriver(): string
    {
        return config('gpu.default') ?? throw GpuException::noDriverNamed(array_keys($this->customCreators));
    }

    /**
     * @throws ReflectionException
     * @throws GpuException When gpu.default names no driver.
     */
    public function device(): Device
    {
        /** @var GpuDriver $driver */
        $driver = $this->driver();

        return $driver->device();
    }

    /**
     * @throws ReflectionException
     * @throws GpuException When gpu.default names no driver, or the driver does not present into the place.
     */
    public function target(object $lent): SwapTarget
    {
        /** @var GpuDriver $driver */
        $driver = $this->driver();

        return $driver->target($lent);
    }
}
