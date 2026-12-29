<?php

namespace Surface\Pacing;

use Voyager\NutsAndBolts\Manager;
use Surface\Core\Shells\WindowedShell;
use Surface\Windowing\WindowingEngine;
use Surface\Windowing\WindowingLibraryConnectionBridge;
use Surface\Contracts\Windowing\ListsDisplays;
use Voyager\Contracts\NutsAndBolts\ApplicationShell;

/**
 * The frame source drivers by name. None is the default: config.pacing.default names the one the
 * application uses. `timer` ships with Topside; a windowing package whose library calls for each
 * refresh of the display adds its own with extend().
 */
class FrameSourceManager extends Manager
{
    public function getDefaultDriver(): ?string
    {
        $named = $this->config['pacing.default'] ?? null;

        return (is_string($named) && ($named !== '')) ? $named : null;
    }

    /**
     * Whether a driver has this name: Topside's own, or one a package added.
     */
    public function registered(string $name): bool
    {
        return ($name === 'timer') || isset($this->customCreators[$name]);
    }

    protected function createTimerDriver(): TimerFrameSourceDriver
    {
        $loop = $this->vessel->make('event-loop');

        return new TimerFrameSourceDriver(
            fn (float $delay, \Closure $fire) => $loop->at($delay, $fire),
            fn (): float => hrtime(true) / 1_000_000_000,
            fn (?string $window): float => $this->refreshOf($window),
        );
    }

    /**
     * The refresh rate of the display a window is on, as its windowing library reports it; 0 when the
     * application has no such window, or its library lists no displays or does not say.
     */
    private function refreshOf(?string $window): float
    {
        $shell = $this->vessel->has(ApplicationShell::class) ? $this->vessel->make(ApplicationShell::class) : null;
        $library = ($shell instanceof WindowedShell) ? $shell->library() : null;
        $bridge = is_null($library) ? null : WindowingEngine::bridge($library);
        $open = ($bridge instanceof WindowingLibraryConnectionBridge) ? $bridge->opened($window ?? 'main') : null;

        return (!is_null($open) && ($bridge instanceof ListsDisplays)) ? ($bridge->displayOf($open)?->refresh ?? 0.0) : 0.0;
    }
}
