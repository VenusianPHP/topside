<?php

namespace Surface\Core\Shells;

use Closure;
use Surface\Input\Input;
use Surface\Drawing\PixelSurface;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Windowing\NativeWindow;
use Surface\Contracts\Windowing\WindowMode;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Windowing\ChangesWindowMode;
use Surface\Contracts\Toolkits\Mail\WindowClosed;
use Surface\Contracts\Toolkits\Mail\Windows\WindowModeChanged;
use Surface\Contracts\Windowing\Exceptions\WindowingException;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Surface\Windowing\Window;
use Surface\Windowing\WindowingLibraryConnectionBridge;

/**
 * The shell of an application whose primary window is a stage: one drawing surface as its whole
 * content, drawn by the application itself.
 */
class ActorStageShell extends WindowedShell
{
    /**
     * The surface the primary window hosts; null until the shell is opened.
     */
    protected ?DrawingSurface $surface = null;

    /**
     * The surface the primary window hosts, for the application to draw on.
     */
    public function surface(): ?DrawingSurface
    {
        return $this->surface;
    }

    /** Takes the surface off the library's turns; null when nothing waits for it. */
    private ?Closure $stop_awaiting = null;

    /**
     * Hands the surface over the turn it can first be drawn on: at once when it can be already, or after
     * the turn of the window's library at which it is. Called once, and not at all when the shell closes
     * first. One wait stands at a time: a later one takes the place of the one before.
     *
     * @param Closure(DrawingSurface): void $then
     */
    public function whenDrawable(Closure $then): void
    {
        $this->stopAwaiting();
        $surface = $this->surface;
        $window = $surface?->host();

        if($surface && $surface->drawable())
        {
            $then($surface);
        }
        elseif($surface && ($window instanceof NativeWindow) && (($bridge = $window->bridge()) instanceof WindowingLibraryConnectionBridge))
        {
            $awaiting = function () use ($surface, $then): void {
                if($surface->drawable())
                {
                    $this->stopAwaiting();
                    $then($surface);
                }
            };

            $this->stop_awaiting = fn () => $bridge->forgetAfterCommit($awaiting);
            $bridge->afterCommit($awaiting);
        }
    }

    public function close(): void
    {
        $this->stopAwaiting();

        parent::close();
    }

    private function stopAwaiting(): void
    {
        [$stop, $this->stop_awaiting] = [$this->stop_awaiting, null];
        $stop && $stop();
    }

    protected function getEngine(): ?string
    {
        return $this->app['config']['window-stages.default'];
    }

    /**
     * The surface the primary window is staged for: pixels, which any painter that paints memory is
     * shown through. A shell for another kind of surface overrides this alone.
     */
    protected function makeSurface(): DrawingSurface
    {
        return new PixelSurface();
    }

    /**
     * Hands the window its surface before it exists, since a library can fix at creation what depends
     * on what will draw, then stages it and has Input watch it. A close request closes the window and
     * says so, as a toolkit window's does.
     */
    protected function primaryWindowProvisioned(NativeWindow $window): void
    {
        $config = $this->app['config'];
        $configured = $config['window-stages.window'] ?? [];
        $resolution = $config['main.presentation.starting_resolution'] ?? [];
        $surface = $this->makeSurface();

        $window->queueSurface($surface);
        $window->stage(new WindowOptions(
            title: (string) ($config['main.title'] ?? ''),
            width: (int) ($resolution[0] ?? 1024),
            height: (int) ($resolution[1] ?? 768),
            bordered: (bool) ($configured['bordered'] ?? true),
            resizable: (bool) ($configured['resizable'] ?? true),
        ));

        if($window->status() != ProvisioningStatus::STAGED)
        {
            $window->unqueueSurface();

            throw new WindowingException("Window [{$window->name()}] could not be staged.");
        }

        $this->surface = $surface;
        Input::watch($window);

        // A change of mode is said as mail once the library reports it, then the configured mode is asked for.
        if ($window instanceof ChangesWindowMode) {
            $window->onModeChanged(function (WindowMode $mode) use ($window): void {
                if ($this->app->has('signals')) {
                    $this->app['signals']->dispatch(new WindowModeChanged($window->name(), $mode));
                }
            });
        }

        $this->askConfiguredMode($window, $configured);

        $window->onCloseRequested(function () use ($window): void {
            $closed = function () use ($window): void {
                if($this->app->has('signals'))
                {
                    $this->app['signals']->dispatch(new WindowClosed($window->name()));
                }
            };

            // A window a painter draws on closes once the painter has let its surface go; any other, at once.
            if ($window instanceof Window) {
                $window->closeWhenLeft($closed);

                return;
            }

            $window->close();
            $closed();
        });
    }

    protected function primaryWindowReleased(NativeWindow $window): void
    {
        $window->unqueueSurface();
        $this->surface = null;
    }
}
