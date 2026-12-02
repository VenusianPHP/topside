<?php

namespace Surface\Windows;

use ReflectionException;
use Voyager\NutsAndBolts\Manager;
use Surface\Contracts\Windows\Stager;
use Voyager\Contracts\Core\FrameworkCore;
use Voyager\Contracts\IOPools\Loop;
use Surface\Windows\EventLoop\StagerPoller;
use Surface\Contracts\Windows\WindowException;

/**
 * The stagers a staged window can come from. Topside registers none: each stager's package registers itself with
 * extend() from its own provider. None is the default; windows.default names one.
 *
 * A stager it makes while the application runs joins the event loop at once, as a poller; one made before the loop is
 * there joins it when the loop is made.
 */
class WindowManager extends Manager
{
    /**
     * @throws ReflectionException
     * @throws WindowException When windows.default names no stager.
     */
    public function getDefaultDriver(): string
    {
        return config('windows.default') ?? throw WindowException::noStagerNamed(array_keys($this->customCreators));
    }

    /**
     * Joins every stager made so far to $loop, each as a poller of its own. A stager already joined is joined again
     * under the same name, which replaces it.
     */
    public function joinLoop(Loop $loop): void
    {
        foreach ($this->drivers as $name => $stager) {
            $loop->resource(self::pollerName($name), new StagerPoller($stager));
        }
    }

    /** The loop resource name the stager named $name is polled under. */
    public static function pollerName(string $name): string
    {
        return 'windows.poller.'.$name;
    }

    protected function createDriver(string $driver): Stager
    {
        /** @var Stager $stager */
        $stager = parent::createDriver($driver);

        if ($this->vessel instanceof FrameworkCore && $this->vessel->isApplicationRunning() && $this->vessel->isResolved('event-loop')) {
            /** @var Loop $loop */
            $loop = $this->vessel->make('event-loop');
            $loop->resource(self::pollerName($driver), new StagerPoller($stager));
        }

        return $stager;
    }
}
