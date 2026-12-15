<?php

namespace Surface\Input;

use Closure;
use Voyager\Contracts\IOPools\Wake;
use Voyager\IOPools\Resources\WakeSource;
use Surface\Contracts\Input\WakesOnDescriptors;

/**
 * Wakes the loop for every driver in use that reads devices through descriptors, and hands each
 * driver the wakes that are its own.
 */
class InputWaker extends WakeSource
{
    /** @var array<int, WakesOnDescriptors> by object id */
    private array $drivers = [];

    /**
     * @param Closure(): void $woken called after the drivers read what woke them
     */
    public function __construct(
        private readonly Closure $woken,
    ) {}

    public function add(WakesOnDescriptors $driver): void
    {
        $this->drivers[spl_object_id($driver)] = $driver;
    }

    /**
     * Keeps only the drivers still in use.
     *
     * @param list<object> $used
     */
    public function keep(array $used): void
    {
        $ids = array_map(spl_object_id(...), $used);
        $this->drivers = array_filter($this->drivers, fn(int $id): bool => in_array($id, $ids, true), ARRAY_FILTER_USE_KEY);
    }

    /**
     * @return list<WakesOnDescriptors>
     */
    public function drivers(): array
    {
        return array_values($this->drivers);
    }

    public function wakes(): array
    {
        $wakes = [];
        foreach($this->drivers as $driver)
        {
            array_push($wakes, ...$driver->wakes());
        }

        return $wakes;
    }

    public function woke(array $fired): void
    {
        foreach($this->drivers() as $driver)
        {
            $own = array_map(fn(Wake $wake): string => $wake->key(), $driver->wakes());
            $mine = array_values(array_filter($fired, fn(Wake $wake): bool => in_array($wake->key(), $own, true)));

            if($mine !== [])
            {
                $driver->woke($mine);
            }
        }

        ($this->woken)();
    }
}
