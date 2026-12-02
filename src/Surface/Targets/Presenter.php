<?php

namespace Surface\Targets;

use ReflectionException;
use Surface\Engines\Gfx;
use Surface\Graphics\DrawList;
use Surface\Engines\PixelMemory;
use Surface\Engines\FrameRequest;
use Surface\Engines\FramePipeline;
use Surface\Contracts\Engines\Frame;
use Surface\Contracts\Engines\EngineException;
use Surface\Contracts\Targets\Target;
use Surface\Contracts\Engines\FrameHolds;
use Surface\Contracts\Engines\FrameOutcome;
use Surface\Contracts\Engines\DrawingSurface;

/**
 * Draws a list on a target and shows what was drawn. It holds one frame and one pipeline for the target: a draw asks the
 * engine for a frame on the target's surface when it has none, or when the surface is no longer the one the frame was
 * made for, and draws into it with what the frame holds said (nothing for a new frame, the last draw after). A drawn
 * response is presented; any other is not. There is no retry, no timer and no skipping: the caller says when.
 *
 * A surface that lends memory gets a frame on every draw, the old one released first and drawn over nothing: an engine
 * makes a lent frame over the memory it was handed when it makes the frame, and does not ask the surface again. A
 * surface that lends nothing keeps its frame while its size, scale and formats stay as they were.
 *
 * The engine is resolved once, at the first draw: the name it was given, else the one configured then. The pipeline and
 * every frame after use that one, whatever the configuration says later.
 */
class Presenter
{
    private ?DrawList $list = null;

    private ?Frame $frame = null;

    private ?FramePipeline $pipeline = null;

    /** @var array{int, int, float, list<\Surface\NutsAndBolts\FormatSpec>}|null the size, scale and formats of the surface the frame was made for */
    private ?array $made = null;

    /** Whether a draw has gone into the frame since it was made. */
    private bool $drawn = false;

    /** The engine every draw uses, once the first has named it. */
    private ?string $resolved = null;

    /** @param string|null $engine the engine to draw with; null is the one Gfx is configured with */
    public function __construct(private readonly Target $target, private readonly ?string $engine = null) {}

    /** The draw list it shows; null when it shows nothing. */
    public function list(): ?DrawList
    {
        return $this->list;
    }

    /**
     * Shows $list and draws it. Another list than the one shown is drawn into the same frame over nothing, which leaves
     * nothing of the old one in it; null shows nothing, releases the frame and draws nothing.
     *
     * @throws ReflectionException
     */
    public function shows(?DrawList $list): void
    {
        if (is_null($list)) {
            $this->discard();
        } elseif ($list !== $this->list) {
            $this->drawn = false;
        }

        $this->list = $list;
        $this->redraw();
    }

    /**
     * Draws the list again and presents the response, when it is drawn. Nothing is drawn with no list, or while the
     * target's surface has no width or no height.
     *
     * @throws ReflectionException
     */
    public function redraw(): void
    {
        if (is_null($this->list)) {
            return;
        }

        $surface = $this->target->surface();
        [$width, $height] = $surface->size();
        if ($width < 1 || $height < 1) {
            return;
        }

        $frame = $this->frameFor($surface);
        $formats = $surface->formats();
        $this->pipeline ??= Gfx::pipeline($this->name());

        $response = $this->pipeline->draw(new FrameRequest(
            $frame,
            [$this->list],
            $formats === [] ? [] : [PixelMemory::class],
            $formats,
            $this->drawn ? FrameHolds::LAST_DRAW : FrameHolds::NOTHING,
        ));
        $this->drawn = true;

        if ($response->outcome === FrameOutcome::DRAWN) {
            $this->target->present($response);
        }
    }

    /** Lets go of the frame and the list. Nothing is drawn after this until a list is shown again. */
    public function release(): void
    {
        $this->discard();
        $this->list = null;
        $this->pipeline = null;
        $this->resolved = null;
    }

    /**
     * The engine every draw uses: named at the first draw.
     *
     * @throws ReflectionException
     * @throws EngineException When no engine is given and none is configured.
     */
    private function name(): string
    {
        return $this->resolved ??= $this->engine ?? app('engines')->getDefaultDriver();
    }

    /**
     * The frame for $surface: the one held while the surface lends nothing and is the one it was made for, else a new
     * one from the engine, the old one released.
     *
     * @throws ReflectionException
     */
    private function frameFor(DrawingSurface $surface): Frame
    {
        $now = [...$surface->size(), $surface->scale(), $surface->formats()];
        if (! is_null($this->frame) && $surface->lends() === [] && self::alike($now, $this->made)) {
            return $this->frame;
        }

        $this->discard();
        $this->made = $now;
        $this->frame = Gfx::engine($this->name())->frame($surface);

        return $this->frame;
    }

    private function discard(): void
    {
        $this->frame?->release();
        $this->frame = null;
        $this->made = null;
        $this->drawn = false;
    }

    /**
     * @param array{int, int, float, list<\Surface\NutsAndBolts\FormatSpec>} $a
     * @param array{int, int, float, list<\Surface\NutsAndBolts\FormatSpec>}|null $b
     */
    private static function alike(array $a, ?array $b): bool
    {
        if (is_null($b) || array_slice($a, 0, 3) !== array_slice($b, 0, 3) || count($a[3]) !== count($b[3])) {
            return false;
        }

        foreach ($a[3] as $i => $format) {
            if (! $format->equals($b[3][$i])) {
                return false;
            }
        }

        return true;
    }
}
