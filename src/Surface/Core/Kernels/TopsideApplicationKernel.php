<?php

namespace Surface\Core\Kernels;

use Surface\Fonts\Text;
use Surface\Input\Input;
use Surface\Images\Images;
use Surface\Painting\Painting;
use Voyager\Core\ApplicationKernel;
use Surface\Core\Shells\WindowedShell;
use Voyager\Contracts\NutsAndBolts\ApplicationShell;

/**
 * What every topside kernel does when its loop ends, whatever it put on screen.
 */
abstract class TopsideApplicationKernel extends ApplicationKernel
{
    /**
     * Runs once the loop has ended, however it ended. Input stops being read first, while the windows
     * and their libraries are still up. Then every painter is released and its library taken offline
     * where it runs, every image is released and its library taken offline, every output the shell
     * opened is let go, and the fonts opened at boot are let go. Painters go before images, since a
     * painter may still read an image.
     */
    protected function shutdown(): void
    {
        Input::close();
        Painting::close();
        Images::close();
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
