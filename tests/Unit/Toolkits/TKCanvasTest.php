<?php

declare(strict_types=1);

use Surface\Contracts\Engines\FrameOutcome;
use Surface\Contracts\Targets\Target;
use Surface\Contracts\Toolkits\CanvasException;
use Surface\Contracts\Toolkits\Mail\Views\CanvasResized;
use Surface\Contracts\Toolkits\Mail\Views\ViewResized;
use Surface\Contracts\Toolkits\UI\TKCanvas as CanvasContract;
use Surface\Contracts\Engines\FrameHolds;
use Surface\Engines\FrameRequest;
use Surface\Engines\FrameResponse;
use Surface\Graphics\DrawList;
use Venusian\Topside\Tests\Fakes\Engines\FakeEngine;
use Venusian\Topside\Tests\Fakes\FakeExceptionHandler;
use Voyager\Contracts\Debug\ExceptionHandler;
use Surface\Engines\PixelMemory;
use Surface\Contracts\Gpu\SwapTarget;
use Surface\Contracts\Gpu\Texture;
use Surface\Contracts\Gpu\TextureFormat;
use Venusian\Topside\Tests\Fakes\Gpu\FakeDevice;
use Venusian\Topside\Tests\Fakes\Gpu\FakeTexture;
use Venusian\Topside\Tests\Fakes\Gpu\FakeRecordingSwapTarget;
use Venusian\Topside\Tests\Fakes\Engines\FakeSwapFrame;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Toolkits\ToolkitException;
use Venusian\Topside\Tests\Fakes\UI\FakeCanvas;
use Venusian\Topside\Tests\Fakes\Engines\FakeFrame;

/*
| A canvas on every toolkit: a primitive that is also a target. It keeps its size in the toolkit's units, hands an engine
| its size in pixels, its scale and the one format the toolkit shows, and shows a frame from its memory.
*/
beforeEach(function (): void {
    openViewWindow();
    $this->canvas = screen()->canvas('draw');
});

/** A response whose frame gives $memory, with $changed changed. */
function canvasResponse(PixelMemory $memory, array $changed): FrameResponse
{
    $frame = new FakeFrame([PixelMemory::class], $memory->width, $memory->height, memory: $memory);

    return new FrameResponse($frame, FrameOutcome::DRAWN, $changed, []);
}

/** Memory of $width by $height in the format the fake canvas shows. */
function canvasMemory(int $width = 8, int $height = 4, ?FormatSpec $format = null): PixelMemory
{
    return new PixelMemory(4096, $width, $height, $width * 4, $format ?? FormatSpec::bgra8Premultiplied(), new stdClass);
}

it('is made by canvas() from the class the driver\'s map names, and is a primitive and a target', function (): void {
    expect($this->canvas)->toBeInstanceOf(FakeCanvas::class)
        ->and($this->canvas)->toBeInstanceOf(CanvasContract::class)
        ->and($this->canvas)->toBeInstanceOf(Target::class)
        ->and($this->canvas->name())->toBe('draw')
        ->and(screen()->view('draw'))->toBe($this->canvas);
});

describe('surface()', function (): void {
    it('hands an engine the pixel size, the scale and the one format the toolkit shows, and lends nothing', function (): void {
        $surface = $this->canvas->surface();

        expect($surface->size())->toBe([8, 4])
            ->and($surface->scale())->toBe(1.0)
            ->and($surface->lends())->toBe([])
            ->and($surface->formats())->toEqual([FormatSpec::bgra8Premultiplied()]);
    });

    it('answers again after the toolkit lays the canvas out at another size, and keeps size() in the toolkit\'s units', function (): void {
        $this->canvas->repixeled(16, 8, 2.0);
        $surface = $this->canvas->surface();

        expect($surface->size())->toBe([16, 8])
            ->and($surface->scale())->toBe(2.0)
            ->and($this->canvas->size())->toBe([8, 4]);
    });

    it('answers the format the toolkit shows now', function (): void {
        $this->canvas->format = FormatSpec::named('rgba-straight');

        expect($this->canvas->surface()->formats())->toEqual([FormatSpec::named('rgba-straight')]);
    });
});

describe('present()', function (): void {
    it('presents a frame that gives a swap target on it from its texture, asking no memory, and takes a place with no image for no error', function (): void {
        $target = new FakeRecordingSwapTarget();
        // Another size than the pixels shown, and no format: neither is asked of a frame presented on the card.
        $frame = new FakeSwapFrame($target, new FakeTexture(new FakeDevice(), 2, 2, TextureFormat::RGBA8));
        $this->canvas->present(new FrameResponse($frame, FrameOutcome::DRAWN, [[0, 0, 2, 2]], []));

        expect($target->presented)->toBe([$frame->texture])
            ->and($frame->given)->toBe([SwapTarget::class, Texture::class])
            ->and($this->canvas->shown_memories)->toBe([]);

        $target->hasImage = false;
        $this->canvas->present(new FrameResponse($frame, FrameOutcome::DRAWN, [], []));

        expect($target->presented)->toHaveCount(2)
            ->and($this->canvas->shown_memories)->toBe([]);
    });

    it('hands the toolkit the frame\'s memory and the rects that changed, and nothing else', function (): void {
        $memory = canvasMemory();

        $this->canvas->present(canvasResponse($memory, [[0, 0, 4, 2], [4, 2, 4, 2]]));

        expect($this->canvas->shown_memories)->toHaveCount(1)
            ->and($this->canvas->shown_memories[0][0]->get())->toBe($memory)
            ->and($this->canvas->shown_memories[0][1])->toBe([[0, 0, 4, 2], [4, 2, 4, 2]])
            ->and(array_filter($this->canvas->hooks(), static fn (string $hook): bool => $hook === 'applyMemory'))->toHaveCount(1);
    });

    it('keeps the memory it was handed until the next one, so it stays alive while the toolkit shows it', function (): void {
        $first = WeakReference::create($memory = canvasMemory());
        $this->canvas->present($response = canvasResponse($memory, [[0, 0, 8, 4]]));
        unset($memory, $response);

        $alive = $first->get();
        unset($alive);
        $this->canvas->present(canvasResponse(canvasMemory(), [[0, 0, 8, 4]]));

        expect($first->get())->toBeNull();
    });

    it('holds the memory while the toolkit shows it', function (): void {
        $first = WeakReference::create($memory = canvasMemory());
        $this->canvas->present($response = canvasResponse($memory, [[0, 0, 8, 4]]));
        unset($memory, $response);

        expect($first->get())->not->toBeNull();
    });

    it('refuses a frame in another format than the toolkit shows, and shows nothing', function (): void {
        $other = FormatSpec::named('rgba-straight');

        expect(fn () => $this->canvas->present(canvasResponse(canvasMemory(8, 4, $other), [[0, 0, 8, 4]])))
            ->toThrow(CanvasException::class, "The canvas shows '32-bit rows, BGRA, premultiplied alpha' and the frame is in '32-bit rows, RGBA, straight alpha'.")
            ->and($this->canvas->shown_memories)->toBe([]);
    });

    it('does not show the very memory it already shows again when nothing changed in it', function (): void {
        $memory = canvasMemory();
        $this->canvas->present(canvasResponse($memory, [[0, 0, 8, 4]]));
        $this->canvas->present(canvasResponse($memory, []));

        expect($this->canvas->shown_memories)->toHaveCount(1);
    });

    it('shows it again when rects changed in it, or when it is another memory', function (): void {
        $memory = canvasMemory();
        $this->canvas->present(canvasResponse($memory, [[0, 0, 8, 4]]));
        $this->canvas->present(canvasResponse($memory, [[0, 0, 2, 2]]));
        $this->canvas->present(canvasResponse(canvasMemory(), []));

        expect($this->canvas->shown_memories)->toHaveCount(3)
            ->and($this->canvas->shown_memories[1][1])->toBe([[0, 0, 2, 2]]);
    });

    it('still refuses a memory of the wrong size when nothing changed in it', function (): void {
        $memory = canvasMemory();
        $this->canvas->present(canvasResponse($memory, [[0, 0, 8, 4]]));
        $this->canvas->repixeled(16, 8);

        expect(fn () => $this->canvas->present(canvasResponse($memory, [])))->toThrow(CanvasException::class);
    });

    it('refuses a frame of another size than the canvas, and a frame the canvas has since been resized away from', function (): void {
        $old = canvasMemory(8, 4);
        $this->canvas->repixeled(16, 8);

        expect(fn () => $this->canvas->present(canvasResponse($old, [[0, 0, 8, 4]])))
            ->toThrow(CanvasException::class, 'The canvas is 16 by 8 pixels and the frame is 8 by 4.')
            ->and($this->canvas->shown_memories)->toBe([]);
    });

    it('refuses once the canvas is removed', function (): void {
        $this->canvas->remove();

        expect(fn () => $this->canvas->present(canvasResponse(canvasMemory(), [[0, 0, 8, 4]])))
            ->toThrow(ToolkitException::class, "'root.draw' is removed.");
    });
});

/** The ViewResized and CanvasResized mail the session holds, after the pump's flush, as [kind, width, height, scale]. */
function canvasMailPosted(): array
{
    flushDrags();
    [$posted, test()->loop->posted] = [test()->loop->posted, []];

    $mail = [];
    foreach ($posted as $one) {
        if ($one instanceof ViewResized) {
            $mail[] = ['view', $one->width, $one->height];
        } elseif ($one instanceof CanvasResized) {
            $mail[] = ['canvas', $one->width, $one->height, $one->scale];
        }
    }

    return $mail;
}

describe('watching its size', function (): void {
    it('posts ViewResized and CanvasResized for a resize in the toolkit\'s units', function (): void {
        $this->canvas->watchSize();
        $this->canvas->repixeled(12, 6);

        expect(canvasMailPosted())->toBe([['view', 12, 6], ['canvas', 12, 6, 1.0]]);
    });

    it('posts CanvasResized and no ViewResized for a change of scale alone', function (): void {
        $this->canvas->watchSize();
        $this->canvas->repixeled(8, 4);
        canvasMailPosted();
        $this->canvas->repixeled(16, 8, 2.0);

        expect($this->canvas->size())->toBe([8, 4])
            ->and(canvasMailPosted())->toBe([['canvas', 16, 8, 2.0]]);
    });

    it('posts neither when nothing changed', function (): void {
        $this->canvas->watchSize();
        $this->canvas->repixeled(8, 4);
        canvasMailPosted();
        $this->canvas->repixeled(8, 4);

        expect(canvasMailPosted())->toBe([]);
    });

    it('posts neither while not watching', function (): void {
        $this->canvas->repixeled(12, 6);
        $this->canvas->repixeled(24, 12, 2.0);

        expect(canvasMailPosted())->toBe([]);
    });

    it('posts the latest of each kind per pump', function (): void {
        $this->canvas->watchSize();
        $this->canvas->repixeled(12, 6);
        $this->canvas->repixeled(16, 8, 2.0);
        $this->canvas->repixeled(18, 9, 3.0);

        expect(canvasMailPosted())->toBe([['view', 6, 3], ['canvas', 18, 9, 3.0]]);
    });

    it('posts CanvasResized again after watching is turned off and on', function (): void {
        $this->canvas->watchSize();
        $this->canvas->repixeled(8, 4);
        canvasMailPosted();
        $this->canvas->watchSize(false)->watchSize();
        $this->canvas->repixeled(8, 4);

        expect(canvasMailPosted())->toBe([['view', 8, 4], ['canvas', 8, 4, 1.0]]);
    });

    it('posts no CanvasResized for a pixel size with no width or no height', function (): void {
        $this->canvas->watchSize();
        $this->canvas->repixeled(8, 4);
        canvasMailPosted();
        $this->canvas->repixeled(0, 4);
        $this->canvas->repixeled(8, 0);

        expect(canvasMailPosted())->toBe([]);
    });

    it('posts no CanvasResized for a pixel width of 0 while the size in units changes', function (): void {
        $this->canvas->watchSize();
        $this->canvas->repixeled(8, 4);
        canvasMailPosted();
        $this->canvas->pixel_size = [0, 4];
        $this->canvas->nativeResized(9, 4);

        expect(canvasMailPosted())->toBe([['view', 9, 4]]);
    });
});

/** An empty draw list of the php recorder; each call is one of a recorder of its own. */
function canvasList(): DrawList
{
    $recorder = recorder('php');

    return $recorder->list($recorder->group());
}

/** The fake engine, named 'fake', that answers each request with memory of the canvas's pixel size now. */
function canvasEngine(FakeCanvas $canvas, array &$frames): FakeEngine
{
    return fakeEngine(new FakeEngine(execute: function (FrameRequest $request) use ($canvas, &$frames): FrameResponse {
        $frames[] = $request->frame;
        [$width, $height] = $canvas->pixel_size;

        return canvasResponse(canvasMemory($width, $height), [[0, 0, $width, $height]]);
    }));
}

/** The last hook call that turned the native's resizes on or off, or null when none did. */
function canvasHook(FakeCanvas $canvas): ?bool
{
    $calls = array_values(array_filter($canvas->calls, static fn (array $call): bool => $call[0] === 'applyWatchSize'));

    return $calls === [] ? null : end($calls)[1][0];
}

describe('showing a draw list', function (): void {
    beforeEach(function (): void {
        app()->registerInstance(ExceptionHandler::class, new FakeExceptionHandler());
        $this->frames = [];
        $this->engine = canvasEngine($this->canvas, $this->frames);
        $this->canvas->setEngine('fake');
        $this->list = canvasList();
    });

    it('says what it shows and which engine it draws with', function (): void {
        expect($this->canvas->shown())->toBeNull()
            ->and($this->canvas->engine())->toBe('fake')
            ->and($this->canvas->setShown($this->list))->toBe($this->canvas)
            ->and($this->canvas->shown())->toBe($this->list);
    });

    it('presents once it is shown a list and has a size', function (): void {
        $this->canvas->setShown($this->list);

        expect($this->canvas->shown_memories)->toHaveCount(1)
            ->and($this->canvas->shown_memories[0][1])->toBe([[0, 0, 8, 4]]);
    });

    it('presents when it gets its first size after it was shown a list', function (): void {
        $this->canvas->pixel_size = [0, 0];
        $this->canvas->setShown($this->list);

        expect($this->canvas->shown_memories)->toBe([]);

        $this->canvas->repixeled(8, 4);

        expect($this->canvas->shown_memories)->toHaveCount(1);
    });

    it('presents again from a new frame when its pixels change', function (): void {
        $this->canvas->setShown($this->list);
        $this->canvas->repixeled(16, 8, 2.0);

        expect($this->canvas->shown_memories)->toHaveCount(2)
            ->and($this->frames[1])->not->toBe($this->frames[0])
            ->and($this->frames[0]->released)->toBeTrue()
            ->and($this->engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::NOTHING]);
    });

    it('presents again from a new frame for a change of scale alone', function (): void {
        $this->canvas->setShown($this->list);
        $this->canvas->scale = 2.0;
        $this->canvas->pixel_size = [16, 8];
        $this->canvas->nativeResized(8, 4);

        expect($this->canvas->shown_memories)->toHaveCount(2);
    });

    it('draws nothing again when it is laid out at the pixels it was drawn at', function (): void {
        $this->canvas->setShown($this->list);
        $this->canvas->repixeled(8, 4);

        expect($this->canvas->shown_memories)->toHaveCount(1);
    });

    it('presents again over its last draw when told to redraw', function (): void {
        $this->canvas->setShown($this->list);

        expect($this->canvas->redraw())->toBe($this->canvas)
            ->and($this->canvas->shown_memories)->toHaveCount(2)
            ->and($this->frames[1])->toBe($this->frames[0])
            ->and($this->engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::LAST_DRAW]);
    });

    it('draws a list swapped for another into the same frame over nothing', function (): void {
        $this->canvas->setShown($this->list);
        $this->canvas->setShown($other = canvasList());

        expect($this->canvas->shown())->toBe($other)
            ->and($this->frames[1])->toBe($this->frames[0])
            ->and($this->frames[0]->released)->toBeFalse()
            ->and($this->engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::NOTHING]);
    });

    it('draws with another engine once it is given one, and with the same engine given again, not twice', function (): void {
        $other = new FakeEngine();
        app('engines')->extend('other', fn () => $other);
        $this->canvas->setShown($this->list);
        $this->canvas->setEngine('fake');
        $this->canvas->setEngine('other');

        expect($this->canvas->engine())->toBe('other')
            ->and($this->engine->executed)->toBe(1)
            ->and($other->executed)->toBe(1)
            ->and($this->frames[0]->released)->toBeTrue();
    });

    it('draws nothing with no list', function (): void {
        $this->canvas->redraw();
        $this->canvas->repixeled(16, 8, 2.0);
        $this->canvas->setShown(null);

        expect($this->engine->executed)->toBe(0)
            ->and($this->canvas->shown_memories)->toBe([])
            ->and($this->canvas->shown())->toBeNull();
    });

    it('draws nothing more once the list is taken away', function (): void {
        $this->canvas->setShown($this->list);
        $this->canvas->setShown(null);
        $this->canvas->repixeled(16, 8, 2.0);

        expect($this->engine->executed)->toBe(1)
            ->and($this->frames[0]->released)->toBeTrue();
    });

    it('releases its frame when it is removed', function (): void {
        $this->canvas->setShown($this->list);
        $this->canvas->remove();

        expect($this->frames[0]->released)->toBeTrue()
            ->and($this->canvas->shown())->toBeNull();
    });

    it('refuses to show a list, to draw again or to change its engine once it is removed', function (Closure $call): void {
        $this->canvas->remove();

        expect(fn () => $call($this->canvas, $this->list))->toThrow(ToolkitException::class, "'root.draw' is removed.");
    })->with([
        'setShown' => [fn (FakeCanvas $canvas, DrawList $list) => $canvas->setShown($list)],
        'setEngine' => [fn (FakeCanvas $canvas) => $canvas->setEngine('other')],
        'redraw' => [fn (FakeCanvas $canvas) => $canvas->redraw()],
    ]);

    describe('hearing the native', function (): void {
        it('turns the native\'s resizes on while it shows a list and nobody watches, and off when the list goes', function (): void {
            $this->canvas->setShown($this->list);

            expect(canvasHook($this->canvas))->toBeTrue();

            $this->canvas->setShown(null);

            expect(canvasHook($this->canvas))->toBeFalse();
        });

        it('keeps the native\'s resizes on after the application stops watching while it shows a list', function (): void {
            $this->canvas->watchSize();
            $this->canvas->setShown($this->list);
            $this->canvas->watchSize(false);
            $this->canvas->repixeled(16, 8, 2.0);

            expect(canvasHook($this->canvas))->toBeTrue()
                ->and($this->canvas->isWatchingSize())->toBeFalse()
                ->and($this->canvas->shown_memories)->toHaveCount(2);
        });

        it('keeps the native\'s resizes on after its list goes while the application watches', function (): void {
            $this->canvas->watchSize();
            $this->canvas->setShown($this->list);
            $this->canvas->setShown(null);

            expect(canvasHook($this->canvas))->toBeTrue();
        });

        it('posts no mail while the application does not watch, though it follows its size', function (): void {
            $this->canvas->setShown($this->list);
            canvasMailPosted();
            $this->canvas->repixeled(16, 8, 2.0);

            expect(canvasMailPosted())->toBe([])
                ->and($this->canvas->shown_memories)->toHaveCount(2);
        });

        it('posts the mail of a watching application as it did, and draws first', function (): void {
            $this->canvas->watchSize();
            $this->canvas->setShown($this->list);
            canvasMailPosted();
            $this->canvas->repixeled(16, 8, 2.0);

            expect(canvasMailPosted())->toBe([['view', 8, 4], ['canvas', 16, 8, 2.0]])
                ->and($this->canvas->shown_memories)->toHaveCount(2);
        });
    });
});
