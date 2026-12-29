<?php

namespace Surface\Core\Kernels;

use Surface\Fonts\Text;
use Surface\Input\Input;
use Surface\Media\Media;
use Surface\Images\Images;
use Surface\Muxing\Muxing;
use Surface\Painting\Painting;
use Surface\Painting\Shading\ShaderCompiling;
use Voyager\Core\ApplicationKernel;
use Surface\Core\Shells\WindowedShell;
use Voyager\Contracts\NutsAndBolts\ApplicationShell;
use Surface\Pacing\Pacing;

/**
 * What every topside kernel does when its loop ends, whatever it put on screen.
 */
abstract class TopsideApplicationKernel extends ApplicationKernel
{
    /**
     * Runs once the loop has ended, however it ended. Input stops being read first, while the windows
     * and their libraries are still up. Then every painter is released and its library taken offline
     * where it runs, the shader compilers let their libraries go, every player is closed and every sound freed, the pixel muxers let their libraries
     * go, every image is released and its library taken offline, every output the shell opened is let
     * go, and the fonts opened at boot are let go. Painters go before players and images, since a
     * painter may still read a picture of either.
     */
    protected function shutdown(): void
    {
        Input::close();
        Painting::close();
        ShaderCompiling::close();
        Media::close();
        Pacing::close();
        Muxing::close();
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
