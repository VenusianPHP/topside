<?php

namespace Surface\Contracts\Input;

use Voyager\Contracts\IOPools\Wake;

/**
 * A driver that reads devices through descriptors: the loop wakes it when one turns readable, and
 * nothing polls it.
 */
interface WakesOnDescriptors
{
    /**
     * @return list<Wake> what the driver waits on now; read again every turn, so devices can come and go
     */
    public function wakes(): array;

    /**
     * Reads the devices whose wakes fired, and hands what they report to the sinks watching them.
     *
     * @param list<Wake> $fired
     */
    public function woke(array $fired): void;

    /**
     * Looks for devices plugged in or taken away since the last look. Input calls it every two seconds.
     */
    public function rescan(): void;
}
