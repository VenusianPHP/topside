<?php

namespace Surface\Core\Shells;

use Surface\Contracts\Windowing\MixedFunctionWindow;
use Surface\Contracts\Windowing\NativeWindow;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Toolkits\ToolkitLibraryConnectionBridge;
use Surface\Windowing\WindowingEngine;
use Surface\Windowing\WindowingLibraryConnectionBridge;
use Voyager\Contracts\Core\FrameworkCore;
use Surface\Contracts\Windowing\WindowBridge;
use Surface\NutsAndBolts\TopsideApplicationShell;
use Surface\Contracts\Windowing\Exceptions\WindowingException;

abstract class WindowedShell extends TopsideApplicationShell
{
    public function __construct(
        FrameworkCore $app
    ) {
        parent::__construct($app);
        $this->bringWindowingEngineOnline();
    }

    abstract protected function getEngine(): ?string;

    public function open(): void
    {
        $engine = $this->getEngine();

        /** @var WindowingLibraryConnectionBridge $bridge */
        $bridge = WindowingEngine::bridge($engine);

        $this->putBridgeOnEventLoop($bridge->getEngine());

        /** @var MixedFunctionWindow $window */
        $window = $bridge->window('main');
        $this->primaryWindowProvisioned($window);
    }

    /**
     * Closes every window the bridge made, takes its library off the event loop and takes it offline.
     */
    public function close(): void
    {
        $bridge = WindowingEngine::bridge($this->getEngine());

        if($bridge)
        {
            $primary = $bridge->window('main');

            if($bridge instanceof WindowingLibraryConnectionBridge)
            {
                $bridge->closeWindows();
            }
            else
            {
                $primary?->close();
            }

            if($primary)
            {
                $this->primaryWindowReleased($primary);
            }

            WindowingEngine::removeFromEventLoop($bridge->getEngine());

            // A bridge that stays online logs why. Nothing is thrown here: this runs as the
            // application ends, and an exception would hide the one that ended it.
            $bridge->takeOffline();
        }
    }

    protected function bridgeOnline(WindowBridge $bridge): void {}

    protected function primaryWindowReleased(NativeWindow $window): void {}

    protected function primaryWindowProvisioned(MixedFunctionWindow $window): void {}

    protected function putBridgeOnEventLoop(string $engine): void
    {
        WindowingEngine::addToEventLoop($engine);
    }

    protected function bringWindowingEngineOnline(): void
    {
        $engine = $this->getEngine();
        $bridge = WindowingEngine::bridge($engine);
        if($bridge?->bringOnline())
        {
            $this->bridgeOnline($bridge);
        }
        else
        {
            throw new WindowingException("Could not bring the [$engine] bridge online.");
        }
    }


}