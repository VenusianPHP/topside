<?php

namespace Surface\Displays;

use Voyager\Contracts\Core\FrameworkCore;
use GeneralPurposeIO\Contracts\Core\GPIOLevelException;
use GeneralPurposeIO\Contracts\IntegratedCircuits\PanelLayout;
use GeneralPurposeIO\Contracts\IntegratedCircuits\StatesLayout;
use GeneralPurposeIO\Contracts\IntegratedCircuits\Switchable;
use GeneralPurposeIO\Contracts\IntegratedCircuits\DisplayPanel;
use GeneralPurposeIO\Contracts\IntegratedCircuits\WindowAddressable;
use GeneralPurposeIO\Contracts\IntegratedCircuits\TransmitsFromMemory;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\SurfaceBacking;
use Surface\Contracts\Drawing\SurfaceGeometry;

/**
 * A display panel wired to a bus of this machine, which keeps its picture in memory of its own. It has
 * none to lend: what changed is sent to it by address, and the panel has it when output() returns.
 */
class WiredPanel extends Display
{
    private ?SurfaceGeometry $geometry = null;

    /**
     * @param DisplayPanel $panel booted and ready to draw on
     * @param float $scale pixels per point
     */
    public function __construct(
        FrameworkCore $app,
        public readonly DisplayPanel $panel,
        string|int $name,
        private readonly float $scale = 1.0,
    ) {
        parent::__construct($app, $name);
    }

    public function opened(): bool
    {
        return !is_null($this->geometry);
    }

    public function output(PixelMemory $pixels, Rect ...$changed): bool
    {
        if(!$this->opened())
        {
            return false;
        }

        // A panel that cannot be sent a part of its picture is sent all of it.
        $rectangles = $this->onDisplay($this->panel instanceof WindowAddressable ? $changed : []);

        try
        {
            foreach($rectangles as $rectangle)
            {
                [$x, $y, $width, $height] = $rectangle;
                $spans = array_map(
                    fn(array $run): array => [$pixels->address + $run[0], $run[1]],
                    $this->runs($rectangle, $pixels->pitch),
                );

                $this->panel->transmitFrom($x, $y, $spans, $width, $height);
            }

            $results = true;
        }
        catch(GPIOLevelException $refusal)
        {
            $this->logFailure("Display [{$this->name}] showed nothing: {$refusal->getMessage()}");
            $results = false;
        }

        return $results;
    }

    protected function connect(): ?string
    {
        $layout = $this->panel instanceof StatesLayout ? $this->panel->layout() : null;
        $format = match($layout) {
            PanelLayout::RGB565_HIGH_BYTE_FIRST => PixelFormat::RGB565_BE,
            PanelLayout::MONO_PAGES => PixelFormat::R1_PAGES,
            PanelLayout::BGR888 => PixelFormat::RGB888,
            default => null,
        };

        $results = match(true) {
            !($this->panel instanceof TransmitsFromMemory) => 'it cannot be sent pixels from memory',
            is_null($layout) => 'it does not say how its pixels are laid out',
            is_null($format) => "its pixel layout, {$layout->value}, is not one a surface can have",
            default => $this->turn(true),
        };

        if(is_null($results))
        {
            $this->geometry = new SurfaceGeometry($this->panel->width(), $this->panel->height(), $this->scale, $format);
        }

        return $results;
    }

    /**
     * Turns the panel off, so the last picture does not stay on it.
     */
    protected function disconnect(): void
    {
        $this->geometry = null;
        $refusal = $this->turn(false);

        if(!is_null($refusal))
        {
            $this->logFailure("Display [{$this->name}] was not turned off: {$refusal}.");
        }
    }

    protected function measure(): SurfaceGeometry
    {
        return $this->geometry;
    }

    protected function back(): SurfaceBacking
    {
        return new SurfaceBacking();
    }

    /**
     * @return string|null why the panel refused, or null
     */
    private function turn(bool $on): ?string
    {
        $results = null;

        if($this->panel instanceof Switchable)
        {
            try
            {
                $this->panel->setDisplay($on);
            }
            catch(GPIOLevelException $refusal)
            {
                $results = rtrim($refusal->getMessage(), '.');
            }
        }

        return $results;
    }
}
