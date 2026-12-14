<?php

namespace Surface\Core\Kernels;

use Surface\Fonts\Text;
use Surface\Core\Bootstrap\LoadFonts;
use Surface\Core\Shells\ToolkitShell;
use Surface\Core\Shells\WindowedShell;
use Voyager\Core\ApplicationKernel;
use Surface\Core\Bootstrap\LoadSignals;
use Surface\Core\Bootstrap\LoadEventLoopBreaker;
use Surface\Core\Bootstrap\ConnectWindowingBridge;
use Surface\Core\Bootstrap\LoadNavigationService;
use Surface\Toolkits\Navigation\Navigator;
use Voyager\Contracts\NutsAndBolts\ApplicationShell;

abstract class WindowedMVCApplication extends ApplicationKernel
{
    protected array $toolkit_bootstrappers = [
        LoadEventLoopBreaker::class,
        LoadSignals::class,
        ConnectWindowingBridge::class,
        LoadNavigationService::class,
        LoadFonts::class,
    ];

    public function bootstrappers(): array
    {
        return [
            ...$this->bootstrappers,
            ...$this->toolkit_bootstrappers,
            ...$this->app_bootstrappers,
        ];
    }

    /**
     * The bridge should be available at this point with WindowingEngines
     * Which could be used to conjure a borderless splash window, while
     * running something provisional, like compiling shaders, or validating
     * an API key, migrating DB tables, or calling an API server for data.
     * Since none of that is implemented here, override this method in a
     * VenusianPHP app's MainApplication that's been extended with this Kernel.
     *
     */
    protected function startup(): void {}

    protected function activate(): void
    {
        $shell = $this->app->make(ApplicationShell::class);

        if($shell instanceof ToolkitShell)
        {
            // We now call open() and it will put the bridge on the loop
            // and open the window.
            $shell->open();

            // At this point, we
            // bootstrapped so we can go ahead and call the first route defined
            // at config.ui-toolkits.starting_route
            /** @var Navigator $navigator */
            $navigator = $this->app->make(Navigator::class);
            $navigator->go($this->app['config']['ui-toolkits.starting_route'], window: 'main');
        }
    }

    /**
     * Runs once the loop has ended, however it ended: every window is closed, the windowing
     * library is taken off the loop and taken offline, then the fonts opened at boot are let go.
     */
    protected function shutdown(): void
    {
        $this->releaseVisualOutputs();
        Text::close();
    }

    protected function releaseVisualOutputs(): void
    {
        $shell = $this->app->make(ApplicationShell::class);

        if($shell instanceof WindowedShell)
        {
            $shell->close();
        }
    }
}