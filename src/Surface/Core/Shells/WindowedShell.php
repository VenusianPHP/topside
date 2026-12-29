<?php

namespace Surface\Core\Shells;

use Surface\Contracts\Windowing\Display;
use Surface\Contracts\Windowing\WindowMode;
use Surface\Contracts\Windowing\NativeWindow;
use Surface\Contracts\Windowing\ListsDisplays;
use Surface\Contracts\Windowing\ChangesWindowMode;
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

    /**
     * The name of the library this shell's output is on, as its bridge gives it; null when no bridge
     * answers to the shell's engine.
     */
    public function library(): ?string
    {
        $bridge = WindowingEngine::bridge($this->getEngine());

        return $bridge ? $bridge->getEngine() : null;
    }

    public function open(): void
    {
        $engine = $this->getEngine();

        /** @var WindowingLibraryConnectionBridge $bridge */
        $bridge = WindowingEngine::bridge($engine);

        $this->putBridgeOnEventLoop($bridge->getEngine());

        $window = $bridge->window('main');

        if(is_null($window))
        {
            throw new WindowingException("The [{$bridge->getEngine()}] bridge made no primary window.");
        }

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

    /**
     * Brings the primary window up. Any library's window is a NativeWindow; a shell that needs more of
     * it asks for that itself.
     */
    protected function primaryWindowProvisioned(NativeWindow $window): void {}

    /**
     * Asks the open window for the mode its config names, on the display its config names. A window is
     * never created in a mode, since not every library can create one so: it is opened as it always
     * was, then asked. With no mode configured, or `windowed`, nothing is asked.
     *
     * @param array<string, mixed> $configured the window's config: `mode` and `display`
     */
    protected function askConfiguredMode(NativeWindow $window, array $configured): void
    {
        $named = (string) ($configured['mode'] ?? WindowMode::WINDOWED->value);
        $mode = WindowMode::tryFrom($named);

        if (is_null($mode)) {
            $this->logWindowing($window, "Window [{$window->name()}] was opened windowed: [{$named}] is not a window mode. The modes are ".implode(', ', array_column(WindowMode::cases(), 'value')).'.');

            return;
        }

        if ($mode === WindowMode::WINDOWED) {
            return;
        }

        if (!($window instanceof ChangesWindowMode)) {
            $this->logWindowing($window, "Window [{$window->name()}] stays windowed: its library cannot take a window to [{$mode->value}].");

            return;
        }

        $window->setMode($mode, $this->configuredDisplay($window, $configured['display'] ?? null));
    }

    /**
     * The display config names, by its id or its name; null, for the display the window is on, when
     * config names none, the library lists none, or none has that id or name, which is logged.
     */
    protected function configuredDisplay(NativeWindow $window, mixed $named): ?Display
    {
        $bridge = $window->bridge();

        if (is_null($named) || ($named === '') || !($bridge instanceof ListsDisplays)) {
            return null;
        }

        foreach ($bridge->displays() as $display) {
            if (($display->id === (string) $named) || ($display->name === (string) $named)) {
                return $display;
            }
        }

        $this->logWindowing($window, "Window [{$window->name()}] is on the display it opened on: no display has the id or the name [{$named}].");

        return null;
    }

    private function logWindowing(NativeWindow $window, string $message): void
    {
        $bridge = $window->bridge();

        if ($bridge instanceof WindowingLibraryConnectionBridge) {
            $bridge->logFailure($message);
        }
    }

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