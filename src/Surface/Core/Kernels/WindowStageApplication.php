<?php

namespace Surface\Core\Kernels;

use Closure;
use Surface\Core\Bootstrap\LoadFonts;
use Surface\Core\Shells\ActorStageShell;
use Surface\Core\Bootstrap\LoadStageSignals;
use Surface\Core\Bootstrap\LoadEventLoopBreaker;
use Surface\Core\Bootstrap\ConnectWindowingBridge;
use Surface\Core\Bootstrap\ConnectInputDevices;
use Surface\Core\Bootstrap\ConnectPaintingLibraries;
use Surface\Core\Bootstrap\ConnectPaintingShaders;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Windowing\NativeWindow;
use Surface\Windowing\WindowingLibraryConnectionBridge;
use Voyager\Contracts\NutsAndBolts\ApplicationShell;

/**
 * The kernel of an application whose primary window is a stage: one drawing surface as its whole
 * content, which the application draws itself. It has no Kit, no Navigator, no routes and no views.
 */
abstract class WindowStageApplication extends TopsideApplicationKernel
{
    protected array $stage_bootstrappers = [
        LoadEventLoopBreaker::class,
        LoadStageSignals::class,
        \Surface\Core\Bootstrap\CheckPainting::class,
        ConnectWindowingBridge::class,
        LoadFonts::class,
        ConnectPaintingLibraries::class,
        ConnectPaintingShaders::class,
        ConnectInputDevices::class,
    ];

    /**
     * Waits for the surface to become drawable, on each turn of the window's library; null once it
     * has, or when nothing is waiting.
     */
    private ?Closure $awaitingDrawable = null;

    public function bootstrappers(): array
    {
        return [
            ...$this->bootstrappers,
            ...$this->stage_bootstrappers,
            ...$this->app_bootstrappers,
        ];
    }

    /**
     * The windowing library is online here and no window is up yet. Override this in a VenusianPHP
     * app's MainApplication for what has to happen first.
     */
    protected function startup(): void {}

    /**
     * Opens the shell, which stages the primary window with its surface, then hands the surface over
     * the turn it can first be drawn on: at once when the library knew the window's size as it made
     * it, or after the library's turn that reports it.
     */
    protected function activate(): void
    {
        $shell = $this->app->make(ApplicationShell::class);

        if($shell instanceof ActorStageShell)
        {
            $shell->open();

            $surface = $shell->surface();
            $window = $surface?->host();

            if($surface && $surface->drawable())
            {
                $this->staged($surface);
            }
            elseif($surface && ($window instanceof NativeWindow) && ($window->bridge() instanceof WindowingLibraryConnectionBridge))
            {
                $this->handOverWhenDrawable($surface, $window->bridge());
            }
        }
    }

    /**
     * The primary window is staged and its surface can be drawn on. Override this in a VenusianPHP
     * app's MainApplication, or in a kernel that extends this one, to start drawing. Called once. The
     * surface's generation() goes up each time its size, scale or backing changes after this.
     */
    protected function staged(DrawingSurface $surface): void {}

    /**
     * Stops waiting for the surface before the window is let go, so nothing is handed over as the
     * application ends.
     */
    protected function releaseVisualOutputs(): void
    {
        $this->stopAwaiting();

        parent::releaseVisualOutputs();
    }

    /**
     * Hands the surface over after the first turn of the window's library at which it is drawable.
     */
    private function handOverWhenDrawable(DrawingSurface $surface, WindowingLibraryConnectionBridge $bridge): void
    {
        $this->awaitingDrawable = function () use ($surface, $bridge): void {
            if($surface->drawable())
            {
                $this->stopAwaiting($bridge);
                $this->staged($surface);
            }
        };

        $bridge->afterCommit($this->awaitingDrawable);
    }

    private function stopAwaiting(?WindowingLibraryConnectionBridge $bridge = null): void
    {
        if($this->awaitingDrawable)
        {
            $shell = $this->app->make(ApplicationShell::class);
            $bridge ??= ($shell instanceof ActorStageShell) ? $shell->surface()?->host()?->bridge() : null;

            if($bridge instanceof WindowingLibraryConnectionBridge)
            {
                $bridge->forgetAfterCommit($this->awaitingDrawable);
            }

            $this->awaitingDrawable = null;
        }
    }
}
