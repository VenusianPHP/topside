<?php

declare(strict_types=1);

use Surface\Windows\Windows;
use Surface\Graphics\DrawList;
use Surface\Engines\PixelMemory;
use Surface\Contracts\Gpu\SwapTarget;
use Surface\Contracts\Gpu\Texture;
use Surface\Contracts\Gpu\TextureFormat;
use Venusian\Topside\Tests\Fakes\Gpu\FakeDevice;
use Venusian\Topside\Tests\Fakes\Gpu\FakeTexture;
use Venusian\Topside\Tests\Fakes\Gpu\FakeRecordingSwapTarget;
use Venusian\Topside\Tests\Fakes\Engines\FakeSwapFrame;
use Surface\Engines\FrameRequest;
use Surface\Engines\FrameResponse;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Contracts\Targets\Target;
use Surface\Contracts\Engines\FrameHolds;
use Surface\Contracts\Engines\FrameOutcome;
use Surface\Contracts\Windows\WindowException;
use Surface\Contracts\Windows\Mail\WindowClosed;
use Surface\Contracts\Windows\StagedWindow as WindowContract;
use Voyager\Contracts\Debug\ExceptionHandler;
use Voyager\Contracts\Signals\NamedSignal;
use Venusian\Topside\Tests\Fakes\FakeLoop;
use Venusian\Topside\Tests\Fakes\FakeExceptionHandler;
use Venusian\Topside\Tests\Fakes\Engines\FakeEngine;
use Venusian\Topside\Tests\Fakes\Engines\FakeFrame;
use Venusian\Topside\Tests\Fakes\Windows\FakeStager;
use Venusian\Topside\Tests\Fakes\Windows\FakeStagedWindow;
use Venusian\Topside\Tests\Fakes\Windows\FakeLendingWindow;
use Surface\Contracts\Engines\EngineException;

/*
| A staged window: a whole window from a windowing library, and a target. It keeps its size in the stager's units, hands
| an engine its size in pixels, its scale and the formats it shows, shows a frame from its memory, and draws a list it is
| shown itself.
*/
beforeEach(function (): void {
    $this->window = new FakeStagedWindow('Orrery', 8, 4);
});

/** A response whose frame gives $memory, with $changed changed. */
function windowResponse(PixelMemory $memory, array $changed): FrameResponse
{
    $frame = new FakeFrame([PixelMemory::class], $memory->width, $memory->height, memory: $memory);

    return new FrameResponse($frame, FrameOutcome::DRAWN, $changed, []);
}

/** Memory of $width by $height, in premultiplied BGRA unless another format is given. */
function windowMemory(int $width = 8, int $height = 4, ?FormatSpec $format = null): PixelMemory
{
    return new PixelMemory(4096, $width, $height, $width * 4, $format ?? FormatSpec::bgra8Premultiplied(), new stdClass);
}

function windowList(): DrawList
{
    $recorder = recorder('php');

    return $recorder->list($recorder->group());
}

it('is a staged window and a target', function (): void {
    expect($this->window)->toBeInstanceOf(WindowContract::class)
        ->and($this->window)->toBeInstanceOf(Target::class)
        ->and($this->window->isOpen())->toBeTrue();
});

it('is opened by the stager config names', function (): void {
    config(['windows.default' => 'first']);
    Windows::extend('first', fn () => new FakeStager(fn (string $title, int $width, int $height) => new FakeStagedWindow($title, $width, $height)));

    $window = Windows::open('Orrery', 1024, 768);

    expect($window)->toBeInstanceOf(FakeStagedWindow::class)
        ->and($window->title())->toBe('Orrery')
        ->and($window->size())->toBe([1024, 768])
        ->and(Windows::stager()->opened)->toBe([$window]);
});

describe('surface()', function (): void {
    it('hands an engine the pixel size, the scale and the formats the window shows, and lends nothing', function (): void {
        $surface = $this->window->surface();

        expect($surface->size())->toBe([8, 4])
            ->and($surface->scale())->toBe(1.0)
            ->and($surface->lends())->toBe([])
            ->and($surface->formats())->toEqual([FormatSpec::bgra8Premultiplied(), FormatSpec::rgba8Premultiplied()]);
    });

    it('answers again after the library resizes the window, and keeps size() in the stager\'s units', function (): void {
        $this->window->repixeled(16, 8, 2.0);
        $surface = $this->window->surface();

        expect($surface->size())->toBe([16, 8])
            ->and($surface->scale())->toBe(2.0)
            ->and($this->window->size())->toBe([8, 4]);
    });
});

describe('lending its place', function (): void {
    it('lends nothing unless its stager answers a place, and refuses a lend by name', function (): void {
        expect(fn () => $this->window->surface()->lend(stdClass::class))
            ->toThrow(EngineException::class, 'This surface does not lend its place as stdClass. It lends: nothing.');
    });

    it('states the forms its stager lends the place in, beside the formats it shows', function (): void {
        $surface = (new FakeLendingWindow('Orrery', 8, 4))->surface();

        expect($surface->lends())->toBe([stdClass::class, ArrayObject::class])
            ->and($surface->formats())->toEqual([FormatSpec::bgra8Premultiplied(), FormatSpec::rgba8Premultiplied()]);
    });

    it('lends the same place from every surface, asking its stager each time', function (): void {
        $window = new FakeLendingWindow('Orrery', 8, 4);
        $first = $window->surface()->lend(stdClass::class);
        $window->repixeled(16, 8, 2.0);

        expect($window->surface()->lend(stdClass::class))->toBe($first)
            ->and($window->surface()->lend(ArrayObject::class))->toBeInstanceOf(ArrayObject::class)
            ->and($window->asked)->toBe([stdClass::class, stdClass::class, ArrayObject::class]);
    });

    it('refuses a form its stager does not lend, by name, without asking', function (): void {
        $window = new FakeLendingWindow('Orrery', 8, 4);

        expect(fn () => $window->surface()->lend(SplStack::class))
            ->toThrow(EngineException::class, 'This surface does not lend its place as SplStack. It lends: stdClass, ArrayObject.')
            ->and($window->asked)->toBe([]);
    });

    it('lends nothing once closed, from a surface asked for before, by name', function (): void {
        $window = new FakeLendingWindow('Orrery', 8, 4);
        $surface = $window->surface();
        $window->close();

        expect(fn () => $surface->lend(stdClass::class))->toThrow(WindowException::class, "The window 'Orrery' is closed.")
            ->and($window->asked)->toBe([]);
    });

    it('says it shows no pixel memory when its stager answers no format', function (): void {
        $this->window->formats = [];

        expect(fn () => $this->window->present(windowResponse(windowMemory(), [[0, 0, 8, 4]])))
            ->toThrow(WindowException::class, "The frame is in '".FormatSpec::bgra8Premultiplied()->describe()."' and the window shows no pixel memory.");
    });
});

describe('present()', function (): void {
    it('presents a frame that gives a swap target on it from its texture, asking no memory, and takes a place with no image for no error', function (): void {
        $target = new FakeRecordingSwapTarget();
        // Another size than the pixels shown, and no format: neither is asked of a frame presented on the card.
        $frame = new FakeSwapFrame($target, new FakeTexture(new FakeDevice(), 2, 2, TextureFormat::RGBA8));
        $this->window->present(new FrameResponse($frame, FrameOutcome::DRAWN, [[0, 0, 2, 2]], []));

        expect($target->presented)->toBe([$frame->texture])
            ->and($frame->given)->toBe([SwapTarget::class, Texture::class])
            ->and($this->window->shown_memories)->toBe([]);

        $target->hasImage = false;
        $this->window->present(new FrameResponse($frame, FrameOutcome::DRAWN, [], []));

        expect($target->presented)->toHaveCount(2)
            ->and($this->window->shown_memories)->toBe([]);
    });

    it('hands the library the memory and the rects that changed, and keeps the memory', function (): void {
        $memory = windowMemory();
        $this->window->present(windowResponse($memory, [[0, 0, 4, 2]]));

        expect($this->window->shown_memories)->toHaveCount(1)
            ->and($this->window->shown_memories[0][0]->get())->toBe($memory)
            ->and($this->window->shown_memories[0][1])->toBe([[0, 0, 4, 2]]);

        unset($memory);

        expect($this->window->shown_memories[0][0]->get())->not->toBeNull();
    });

    it('shows memory in any of its formats', function (): void {
        $this->window->present(windowResponse(windowMemory(format: FormatSpec::rgba8Premultiplied()), [[0, 0, 8, 4]]));

        expect($this->window->shown_memories)->toHaveCount(1);
    });

    it('asks nothing of the library for the memory it shows with nothing changed', function (): void {
        $memory = windowMemory();
        $this->window->present(windowResponse($memory, [[0, 0, 8, 4]]));
        $this->window->present(windowResponse($memory, []));

        expect($this->window->shown_memories)->toHaveCount(1);
    });

    it('refuses memory in a format it does not show, by name', function (): void {
        expect(fn () => $this->window->present(windowResponse(windowMemory(format: FormatSpec::rgba8Straight()), [[0, 0, 8, 4]])))
            ->toThrow(WindowException::class, "The frame is in '".FormatSpec::rgba8Straight()->describe()."' and the window shows: '".FormatSpec::bgra8Premultiplied()->describe()."'; '".FormatSpec::rgba8Premultiplied()->describe()."'.");
    });

    it('refuses memory of another size than its pixels now, by name', function (): void {
        expect(fn () => $this->window->present(windowResponse(windowMemory(16, 8), [[0, 0, 16, 8]])))
            ->toThrow(WindowException::class, 'The window is 8 by 4 pixels and the frame is 16 by 8.');
    });

    it('refuses to present once closed, by name', function (): void {
        $this->window->close();

        expect(fn () => $this->window->present(windowResponse(windowMemory(), [[0, 0, 8, 4]])))
            ->toThrow(WindowException::class, "The window 'Orrery' is closed.");
    });
});

describe('showing a draw list', function (): void {
    beforeEach(function (): void {
        FakeEngine::$installed = true;
        app()->registerInstance(ExceptionHandler::class, new FakeExceptionHandler());
        $this->frames = [];
        $window = $this->window;
        $frames = &$this->frames;
        $this->engine = fakeEngine(new FakeEngine(execute: function (FrameRequest $request) use ($window, &$frames): FrameResponse {
            $frames[] = $request->frame;
            [$width, $height] = $window->pixel_size;

            return windowResponse(windowMemory($width, $height), [[0, 0, $width, $height]]);
        }));
        $this->window->setEngine('fake');
        $this->list = windowList();
    });

    it('says what it shows and which engine it draws with', function (): void {
        expect($this->window->shown())->toBeNull()
            ->and($this->window->engine())->toBe('fake')
            ->and($this->window->setShown($this->list))->toBe($this->window)
            ->and($this->window->shown())->toBe($this->list);
    });

    it('presents once it is shown a list', function (): void {
        $this->window->setShown($this->list);

        expect($this->window->shown_memories)->toHaveCount(1)
            ->and($this->window->shown_memories[0][1])->toBe([[0, 0, 8, 4]]);
    });

    it('presents when it gets its first size after it was shown a list', function (): void {
        $this->window->pixel_size = [0, 0];
        $this->window->setShown($this->list);

        expect($this->window->shown_memories)->toBe([]);

        $this->window->repixeled(8, 4);

        expect($this->window->shown_memories)->toHaveCount(1);
    });

    it('presents again from a new frame when its pixels change', function (): void {
        $this->window->setShown($this->list);
        $this->window->repixeled(16, 8);

        expect($this->window->shown_memories)->toHaveCount(2)
            ->and($this->frames[1])->not->toBe($this->frames[0])
            ->and($this->frames[0]->released)->toBeTrue()
            ->and($this->engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::NOTHING]);
    });

    it('presents again for a change of scale alone', function (): void {
        $this->window->setShown($this->list);
        $this->window->repixeled(16, 8, 2.0);

        expect($this->window->size())->toBe([8, 4])
            ->and($this->window->shown_memories)->toHaveCount(2);
    });

    it('draws nothing again when the library says it is still at the pixels it was drawn at', function (): void {
        $this->window->setShown($this->list);
        $this->window->repixeled(8, 4);

        expect($this->window->shown_memories)->toHaveCount(1);
    });

    it('presents again over its last draw when told to redraw', function (): void {
        $this->window->setShown($this->list);
        $this->window->redraw();

        expect($this->window->shown_memories)->toHaveCount(2)
            ->and($this->engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::LAST_DRAW]);
    });

    it('draws nothing with no list', function (): void {
        $this->window->redraw();
        $this->window->repixeled(16, 8);

        expect($this->window->shown_memories)->toBe([])
            ->and($this->frames)->toBe([]);
    });

    it('releases its frame when it is shown no list', function (): void {
        $this->window->setShown($this->list);
        $this->window->setShown(null);

        expect($this->window->shown())->toBeNull()
            ->and($this->frames[0]->released)->toBeTrue();
    });

    it('releases its frame and draws nothing more once closed', function (): void {
        $this->window->setShown($this->list);
        $this->window->libraryClosed();
        $this->window->repixeled(16, 8);

        expect($this->window->isOpen())->toBeFalse()
            ->and($this->frames[0]->released)->toBeTrue()
            ->and($this->window->shown_memories)->toHaveCount(1);
    });

    it('refuses a list, an engine and a redraw once closed, by name', function (): void {
        $this->window->close();

        expect(fn () => $this->window->setShown($this->list))->toThrow(WindowException::class, "The window 'Orrery' is closed.")
            ->and(fn () => $this->window->setEngine('other'))->toThrow(WindowException::class, "The window 'Orrery' is closed.")
            ->and(fn () => $this->window->redraw())->toThrow(WindowException::class, "The window 'Orrery' is closed.");
    });
});

describe('closing', function (): void {
    it('posts one WindowClosed with its title on the event loop, and none the second time', function (): void {
        app()->registerInstance('event-loop', $loop = new FakeLoop());

        $this->window->close();
        $this->window->libraryClosed();

        expect($loop->posted)->toHaveCount(1)
            ->and($loop->posted[0])->toBeInstanceOf(WindowClosed::class)
            ->and($loop->posted[0])->toBeInstanceOf(NamedSignal::class)
            ->and($loop->posted[0]->title)->toBe('Orrery')
            ->and($loop->posted[0]->name())->toBe('windows.closed.Orrery')
            ->and($this->window->isOpen())->toBeFalse();
    });

    it('closes with no event loop, posting nothing', function (): void {
        $this->window->close();

        expect($this->window->isOpen())->toBeFalse();
    });
});
