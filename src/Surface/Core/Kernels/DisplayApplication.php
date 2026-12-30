<?php

namespace Surface\Core\Kernels;

use Surface\Core\Bootstrap\LoadFonts;
use Surface\Core\Shells\DisplayShell;
use Surface\Core\Bootstrap\LoadEventLoopBreaker;
use Surface\Core\Bootstrap\ConnectInputDevices;
use Surface\Core\Bootstrap\ConnectPaintingLibraries;
use Surface\Core\Bootstrap\ConnectPaintingShaders;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Displays\DisplayException;
use Voyager\Contracts\NutsAndBolts\ApplicationShell;

/**
 * The kernel of an application that fills a display with no window system: one drawing surface as the whole
 * picture, which the application draws itself. The shell it runs in says what kind of display. It ends
 * when a QuitRequested is dispatched or the process is told to stop.
 */
abstract class DisplayApplication extends TopsideApplicationKernel
{
    protected array $display_bootstrappers = [
        LoadEventLoopBreaker::class,
        \Surface\Core\Bootstrap\CheckPainting::class,
        LoadFonts::class,
        ConnectPaintingLibraries::class,
        ConnectPaintingShaders::class,
        ConnectInputDevices::class,
    ];

    public function bootstrappers(): array
    {
        return [
            ...$this->bootstrappers,
            ...$this->display_bootstrappers,
            ...$this->app_bootstrappers,
        ];
    }

    /**
     * No display is open yet. Override this in a VenusianPHP app's MainApplication for what has to
     * happen first.
     */
    protected function startup(): void {}

    /**
     * Opens the display and hands its surface over. A display knows its size, so there is nothing to
     * wait for.
     */
    protected function activate(): void
    {
        $shell = $this->app->make(ApplicationShell::class);

        if(!($shell instanceof DisplayShell))
        {
            throw new DisplayException('A display application can only run inside a '.DisplayShell::class.'.');
        }

        $shell->open();
        $this->displayed($shell->surface());
    }

    /**
     * The display is open and its surface can be drawn on. Override this in a VenusianPHP app's
     * MainApplication, or in a kernel that extends this one, to start drawing. Called once.
     */
    protected function displayed(DrawingSurface $surface): void {}

    protected function releaseVisualOutputs(): void
    {
        $shell = $this->app->make(ApplicationShell::class);

        if($shell instanceof DisplayShell)
        {
            $shell->close();
        }
    }
}
