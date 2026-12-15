<?php

namespace Surface\Core\Shells;

use Surface\Input\Input;
use Surface\Displays\Display;
use Surface\Drawing\PixelSurface;
use Surface\Displays\DisplayKeeper;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Displays\DisplayException;
use Surface\NutsAndBolts\TopsideApplicationShell;

/**
 * The shell of an application that fills a display with no window system: one drawing surface as the
 * whole picture. Nothing closes such a display but the application ending.
 */
abstract class DisplayShell extends TopsideApplicationShell
{
    protected ?Display $display = null;

    /**
     * The display config names, not open yet.
     *
     * @throws DisplayException when config names none, or nothing is installed to reach it
     */
    abstract protected function makeDisplay(): Display;

    /**
     * The surface the display shows, for the application to draw on; null until the shell is opened.
     */
    public function surface(): ?DrawingSurface
    {
        return $this->display?->drawingSurface();
    }

    /**
     * Opens the display config names, keeps the loop running for it, and has Input watch the machine's
     * own keyboard and pointer, since there is no window to watch.
     *
     * @throws DisplayException when there is no display to open, or it did not open
     */
    public function open(): void
    {
        if(!is_null($this->display))
        {
            return;
        }

        $display = $this->makeDisplay()->queueSurface(new PixelSurface());

        if(!$display->open())
        {
            $display->unqueueSurface();

            throw new DisplayException("Display [{$display->name}] could not be opened; the log says why.");
        }

        $this->display = $display;
        $this->app['event-loop']->resource('display', new DisplayKeeper());
        Input::watchMachine();
    }

    /**
     * Gives the display back and lets the loop end.
     */
    public function close(): void
    {
        if(!is_null($this->display))
        {
            $this->app['event-loop']->forget('display');
            $this->display->close();
            $this->display->unqueueSurface();
            $this->display = null;
        }
    }
}
