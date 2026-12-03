<?php

namespace Surface\Contracts\Gpu;

/** What a driver package registers with the gpu manager: its one device, and the places it presents into. */
interface GpuDriver
{
    /**
     * The forms of lent place this driver presents into, most wanted first.
     *
     * @return list<class-string>
     */
    public function takes(): array;

    /** The device of a driver with no place, made once. */
    public function device(): Device;

    /**
     * A target over the lent place. The driver knows a place by its native handle, so the same place gives the same
     * target while it lives.
     *
     * @throws GpuException When the place is not one this driver presents into.
     */
    public function target(object $lent): SwapTarget;
}
