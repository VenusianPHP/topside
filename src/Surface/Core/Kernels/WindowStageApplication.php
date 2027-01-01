<?php

namespace Surface\Core\Kernels;

use Surface\Core\Bootstrap\LoadFonts;
use Surface\Core\Shells\ActorStageShell;
use Surface\Core\Bootstrap\LoadStageSignals;
use Surface\Core\Bootstrap\LoadEventLoopBreaker;
use Surface\Core\Bootstrap\ConnectWindowingBridge;
use Surface\Core\Bootstrap\ConnectInputDevices;
use Surface\Core\Bootstrap\ConnectPaintingLibraries;
use Surface\Core\Bootstrap\ConnectPaintingShaders;
use Surface\Contracts\Drawing\DrawingSurface;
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

            $shell->whenDrawable($this->staged(...));
        }
    }

    /**
     * The primary window is staged and its surface can be drawn on. Override this in a VenusianPHP
     * app's MainApplication, or in a kernel that extends this one, to start drawing. Called once. The
     * surface's generation() goes up each time its size, scale or backing changes after this.
     */
    protected function staged(DrawingSurface $surface): void {}
}
