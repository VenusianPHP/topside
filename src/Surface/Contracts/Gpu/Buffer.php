<?php

namespace Surface\Contracts\Gpu;

/** A buffer a device made. */
interface Buffer
{
    /** Its length in bytes. */
    public function length(): int;

    public function release(): void;
}
