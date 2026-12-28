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
use GeneralPurposeIO\Contracts\IntegratedCircuits\TransmitsOffThread;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\SurfaceBacking;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Painting\Routing\SharedPixelBuffer;
use Throwable;
use Voyager\Contracts\IOPools\Promise;

/**
 * A display panel wired to a bus of this machine, which keeps its picture in memory of its own. It has
 * none to lend: what changed is sent to it by address.
 *
 * A panel that can be sent pixels off the calling thread is: output() copies what changed into memory
 * of the display's own and returns, and a worker carries the bytes to the panel. One frame is on its
 * way at a time. What changes meanwhile waits and goes as one frame when that one has arrived, so a
 * bus slower than the frames it is given sends the newest picture and skips the ones between. Any
 * other panel has the bytes when output() returns.
 */
class WiredPanel extends Display
{
    private ?SurfaceGeometry $geometry = null;

    /** Whether the panel is sent its pixels off the calling thread; off for good once a worker refused one. */
    private bool $off_thread = true;

    /** The frame on its way to the panel: a worker reads it, so it is written only while none is. */
    private ?SharedPixelBuffer $staged = null;

    /** @var array<int, Promise> the sends a worker has not finished */
    private array $owed = [];

    /** @var ?array{0: PixelMemory, 1: list<array{int, int, int, int}>} the memory and rectangles waiting to go */
    private ?array $waiting = null;

    /** @var list<array{int, int, int, int}> rectangles a worker did not deliver, still in the staged frame */
    private array $undelivered = [];

    private int $sends = 0;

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

        if($this->off_thread && ($this->panel instanceof TransmitsOffThread) && $this->panel->transmitsOffThread())
        {
            return $this->sendOffThread($pixels, $rectangles);
        }

        return $this->transmit($pixels, $rectangles);
    }

    /**
     * Sends the rectangles to the panel from memory, and has them there when it returns.
     *
     * @param list<array{int, int, int, int}> $rectangles
     */
    private function transmit(PixelMemory $pixels, array $rectangles): bool
    {
        try
        {
            foreach($rectangles as $rectangle)
            {
                [$x, $y, $width, $height] = $rectangle;
                $this->panel->transmitFrom($x, $y, $this->spans($pixels, $rectangle), $width, $height);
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

    /**
     * Copies the rectangles into the staged frame and queues them for the panel, or keeps them
     * waiting while a frame is on its way.
     *
     * @param list<array{int, int, int, int}> $rectangles
     */
    private function sendOffThread(PixelMemory $pixels, array $rectangles): bool
    {
        if($this->owed !== [])
        {
            $before = $this->waiting[1] ?? [];
            // Many small changes are no cheaper to send than all of the display.
            $this->waiting = [$pixels, (count($before) + count($rectangles) > 8) ? $this->onDisplay([]) : [...$before, ...$rectangles]];

            return true;
        }

        $staged = $this->staged($pixels->pitch);

        if(is_null($staged))
        {
            $this->off_thread = false;
            $this->logFailure("Display [{$this->name}] has no memory to stage its frames in, so it sends them on the calling thread.");

            return $this->transmit($pixels, $rectangles);
        }

        try
        {
            foreach($rectangles as $rectangle)
            {
                foreach($this->runs($rectangle, $pixels->pitch) as [$offset, $length])
                {
                    memcpy($staged->address + $offset, $pixels->address + $offset, $length);
                }
            }

            foreach($rectangles as $rectangle)
            {
                [$x, $y, $width, $height] = $rectangle;
                $send = ++$this->sends;
                $this->owed[$send] = $this->panel->transmitFromOffThread($x, $y, $this->spans($staged, $rectangle), $width, $height);
                $this->owed[$send]->then(
                    fn() => $this->arrived($send, $rectangle, null),
                    fn(Throwable $refusal) => $this->arrived($send, $rectangle, $refusal),
                );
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

    /**
     * A worker finished a send, or could not. When the last one of a frame has, what it could not
     * deliver goes on the calling thread, and then whatever waited goes.
     *
     * @param array{int, int, int, int} $rectangle
     */
    private function arrived(int $send, array $rectangle, ?Throwable $refusal): void
    {
        unset($this->owed[$send]);

        if(!is_null($refusal))
        {
            // The panel still wants these pixels, and the staged frame still has them.
            $this->undelivered[] = $rectangle;

            if($this->off_thread)
            {
                $this->off_thread = false;
                $this->logFailure("Display [{$this->name}] could not be sent a frame off the calling thread, so it sends them on it from here on: {$refusal->getMessage()}");
            }
        }

        if(($this->owed !== []) || !$this->opened())
        {
            return;
        }

        if(($this->undelivered !== []) && !is_null($this->staged))
        {
            $undelivered = $this->undelivered;
            $this->undelivered = [];
            $this->transmit($this->staged->memory(), $undelivered);
        }

        if(!is_null($this->waiting))
        {
            [$pixels, $rectangles] = $this->waiting;
            $this->waiting = null;
            $this->off_thread ? $this->sendOffThread($pixels, $rectangles) : $this->transmit($pixels, $rectangles);
        }
    }

    /**
     * The memory a frame is staged in, as large as the display's own picture at this pitch; null
     * when there is none to be had.
     */
    private function staged(int $pitch): ?SharedPixelBuffer
    {
        $size = $this->measure();
        $runs = $this->runs([0, 0, $size->width, $size->height], $pitch);
        [$last, $length] = $runs[count($runs) - 1];
        $needed = $last + $length;

        if(!is_null($this->staged) && ($this->staged->size >= $needed) && ($this->staged->pitch === $pitch))
        {
            return $this->staged;
        }

        $this->staged?->close();
        $this->staged = SharedPixelBuffer::allocate($needed, $pitch);

        return $this->staged;
    }

    /**
     * @param array{int, int, int, int} $rectangle
     * @return list<array{int, int}> the rectangle's bytes in the memory, as addresses and lengths
     */
    private function spans(PixelMemory|SharedPixelBuffer $memory, array $rectangle): array
    {
        return array_map(
            fn(array $run): array => [$memory->address + $run[0], $run[1]],
            $this->runs($rectangle, $memory->pitch),
        );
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
     * Waits for the frame on its way, drops what waited behind it, and turns the panel off, so the
     * last picture does not stay on it.
     */
    protected function disconnect(): void
    {
        $this->waiting = null;
        $owed = $this->owed;
        $this->geometry = null;

        // A worker is reading the staged frame until its send settles.
        foreach($owed as $send)
        {
            try
            {
                $send->wait();
            }
            catch(Throwable)
            {
                // Its failure was logged when it settled.
            }
        }

        $this->owed = [];
        $this->undelivered = [];
        $this->staged?->close();
        $this->staged = null;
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
