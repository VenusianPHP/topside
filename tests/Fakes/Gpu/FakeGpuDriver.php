<?php

namespace Venusian\Topside\Tests\Fakes\Gpu;

use WeakMap;
use Surface\Contracts\Gpu\Device;
use Surface\Contracts\Gpu\GpuDriver;
use Surface\Contracts\Gpu\SwapTarget;

/**
 * A GPU driver of the suite's own: one device, and one target for each lent object, kept weakly by that object as a
 * driver keeps one by its place's handle. Each lent object it is asked about is counted in $asked.
 */
class FakeGpuDriver implements GpuDriver
{
    public readonly FakeDevice $device;

    public int $asked = 0;

    /** @var WeakMap<object, SwapTarget> */
    protected WeakMap $targets;

    public function __construct()
    {
        $this->device = new FakeDevice();
        $this->targets = new WeakMap();
    }

    public function takes(): array
    {
        return [FakePlace::class];
    }

    public function device(): Device
    {
        return $this->device;
    }

    public function target(object $lent): SwapTarget
    {
        $this->asked++;

        return $this->targets[$lent] ??= new FakeSwapTarget($this->device);
    }
}
