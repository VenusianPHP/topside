<?php

declare(strict_types=1);

use Surface\Contracts\Engines\EngineException;
use Surface\Contracts\Engines\FrameHolds;
use Surface\Contracts\Engines\FrameOutcome;
use Surface\Contracts\Engines\DrawingSurface;
use Surface\Contracts\Targets\Target;
use Surface\Engines\FrameRequest;
use Surface\Engines\FrameResponse;
use Surface\Engines\PixelMemory;
use Surface\Graphics\DrawList;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Targets\Presenter;
use Voyager\Contracts\Debug\ExceptionHandler;
use Venusian\Topside\Tests\Fakes\FakeExceptionHandler;
use Venusian\Topside\Tests\Fakes\Engines\FakeEngine;
use Venusian\Topside\Tests\Fakes\Engines\FakeFrame;
use Venusian\Topside\Tests\Fakes\Targets\FakeTarget;

beforeEach(function (): void {
    FakeEngine::$installed = true;
    app()->registerInstance(ExceptionHandler::class, new FakeExceptionHandler());

    $this->frames = [];
    $this->requests = [];
    $this->engine = fakeEngine(new FakeEngine(execute: function (FrameRequest $request): FrameResponse {
        $this->frames[] = $request->frame;

        return new FrameResponse($request->frame, FrameOutcome::DRAWN, [[0, 0, 4, 3]], []);
    }));
    $this->target = new FakeTarget();
    $this->presenter = new Presenter($this->target, 'fake');
    $this->list = presenterList();
});

/** An empty draw list of the php recorder; each call is one of a recorder of its own. */
function presenterList(): DrawList
{
    $recorder = recorder('php');

    return $recorder->list($recorder->group());
}

it('draws the first time over nothing and every time after over its last draw', function (): void {
    $this->presenter->shows($this->list);
    $this->presenter->redraw();
    $this->presenter->redraw();

    expect($this->engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::LAST_DRAW, FrameHolds::LAST_DRAW]);
});

it('presents each drawn response', function (): void {
    $this->presenter->shows($this->list);
    $this->presenter->redraw();

    expect($this->target->presented)->toHaveCount(2)
        ->and($this->target->presented[0]->frame)->toBe($this->frames[0])
        ->and($this->target->presented[1]->changed)->toBe([[0, 0, 4, 3]]);
});

it('keeps one frame while the surface stays as it was', function (): void {
    $this->presenter->shows($this->list);
    $this->presenter->redraw();

    expect($this->frames)->toHaveCount(2)
        ->and($this->frames[1])->toBe($this->frames[0])
        ->and($this->frames[0]->released)->toBeFalse();
});

it('makes a new frame and releases the old one when the surface changed', function (Closure $change): void {
    $this->presenter->shows($this->list);
    $change($this->target);
    $this->presenter->redraw();

    expect($this->frames)->toHaveCount(2)
        ->and($this->frames[1])->not->toBe($this->frames[0])
        ->and($this->frames[0]->released)->toBeTrue()
        ->and($this->frames[1]->released)->toBeFalse()
        ->and($this->engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::NOTHING]);
})->with([
    'its width' => [fn (FakeTarget $target) => $target->width = 8],
    'its height' => [fn (FakeTarget $target) => $target->height = 6],
    'its scale' => [fn (FakeTarget $target) => $target->scale = 2.0],
]);

it('makes a new frame when the formats it wants changed', function (): void {
    $this->target->formats = [FormatSpec::bgra8Premultiplied()];
    $this->engine->execute = function (FrameRequest $request): FrameResponse {
        $this->frames[] = $request->frame;

        return new FrameResponse(new FakeFrame([PixelMemory::class], 4, 3, memory: new PixelMemory(0, 4, 3, 16, FormatSpec::bgra8Premultiplied(), new stdClass())), FrameOutcome::DRAWN, [], []);
    };

    $this->presenter->shows($this->list);
    $this->target->formats = [FormatSpec::bgra8Premultiplied(), FormatSpec::rgba8Premultiplied()];
    $this->presenter->redraw();

    expect($this->frames)->toHaveCount(2)
        ->and($this->frames[1])->not->toBe($this->frames[0])
        ->and($this->frames[0]->released)->toBeTrue();
});

it('keeps its frame when the formats are the same ones spelled again', function (): void {
    $this->target->formats = [FormatSpec::bgra8Premultiplied()];
    $this->engine->execute = function (FrameRequest $request): FrameResponse {
        $this->frames[] = $request->frame;

        return new FrameResponse(new FakeFrame([PixelMemory::class], 4, 3, memory: new PixelMemory(0, 4, 3, 16, FormatSpec::bgra8Premultiplied(), new stdClass())), FrameOutcome::DRAWN, [], []);
    };

    $this->presenter->shows($this->list);
    $this->target->formats = [FormatSpec::named('bgra-premultiplied')];
    $this->presenter->redraw();

    expect($this->frames)->toHaveCount(2)
        ->and($this->frames[1])->toBe($this->frames[0]);
});

it('draws another list into the same frame over nothing', function (): void {
    $this->presenter->shows($this->list);
    $this->presenter->shows($other = presenterList());

    expect($this->presenter->list())->toBe($other)
        ->and($this->frames)->toHaveCount(2)
        ->and($this->frames[1])->toBe($this->frames[0])
        ->and($this->frames[0]->released)->toBeFalse()
        ->and($this->engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::NOTHING]);
});

it('keeps its frame when it is shown the list it shows', function (): void {
    $this->presenter->shows($this->list);
    $this->presenter->shows($this->list);

    expect($this->frames)->toHaveCount(2)
        ->and($this->frames[1])->toBe($this->frames[0])
        ->and($this->engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::LAST_DRAW]);
});

it('draws nothing with no list', function (): void {
    $this->presenter->redraw();
    $this->presenter->shows(null);

    expect($this->engine->executed)->toBe(0)
        ->and($this->target->presented)->toBe([])
        ->and($this->presenter->list())->toBeNull();
});

it('releases its frame and draws nothing when it is shown null', function (): void {
    $this->presenter->shows($this->list);
    $this->presenter->shows(null);
    $this->presenter->redraw();

    expect($this->frames[0]->released)->toBeTrue()
        ->and($this->engine->executed)->toBe(1)
        ->and($this->target->presented)->toHaveCount(1);
});

it('draws nothing while the surface has no width or no height', function (int $width, int $height): void {
    $this->target->width = $width;
    $this->target->height = $height;

    $this->presenter->shows($this->list);
    $this->presenter->redraw();

    expect($this->engine->executed)->toBe(0)
        ->and($this->target->presented)->toBe([]);
})->with([
    'no width' => [0, 3],
    'no height' => [4, 0],
    'neither' => [0, 0],
]);

it('draws again once the surface has a size', function (): void {
    $this->target->width = 0;
    $this->presenter->shows($this->list);
    $this->target->width = 4;
    $this->presenter->redraw();

    expect($this->engine->executed)->toBe(1)
        ->and($this->engine->holds)->toBe([FrameHolds::NOTHING])
        ->and($this->target->presented)->toHaveCount(1);
});

it('presents nothing for a response that is not drawn', function (): void {
    $this->engine->execute = fn (FrameRequest $request): FrameResponse => new FrameResponse($request->frame, FrameOutcome::DROPPED, [], []);

    $this->presenter->shows($this->list);
    $this->presenter->redraw();

    expect($this->engine->executed)->toBe(2)
        ->and($this->target->presented)->toBe([]);
});

it('asks for the next draw over nothing after one that was not drawn', function (): void {
    $this->engine->execute = fn (FrameRequest $request): FrameResponse => new FrameResponse($request->frame, FrameOutcome::DROPPED, [], []);

    $this->presenter->shows($this->list);
    $this->presenter->redraw();

    expect($this->engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::NOTHING]);
});

it('presents pixel memory in the surface\'s format and nothing in another', function (FormatSpec $made, bool $presented): void {
    $this->target->formats = [FormatSpec::bgra8Premultiplied()];
    $this->engine->execute = function (FrameRequest $request) use ($made): FrameResponse {
        $this->requests[] = $request;

        return new FrameResponse(new FakeFrame([PixelMemory::class], 4, 3, memory: new PixelMemory(0, 4, 3, 16, $made, new stdClass())), FrameOutcome::DRAWN, [], []);
    };

    $this->presenter->shows($this->list);

    expect($this->requests[0]->accepts)->toBe([PixelMemory::class])
        ->and($this->requests[0]->formats)->toHaveCount(1)
        ->and($this->requests[0]->formats[0]->equals(FormatSpec::bgra8Premultiplied()))->toBeTrue()
        ->and($this->target->presented)->toHaveCount($presented ? 1 : 0);
})->with([
    'the one it asked for' => [fn () => FormatSpec::bgra8Premultiplied(), true],
    'another' => [fn () => FormatSpec::rgba8Premultiplied(), false],
]);

it('asks for any form when the surface wants no format', function (): void {
    $this->engine->execute = function (FrameRequest $request): FrameResponse {
        $this->requests[] = $request;

        return new FrameResponse($request->frame, FrameOutcome::DRAWN, [], []);
    };

    $this->presenter->shows($this->list);

    expect($this->requests[0]->accepts)->toBe([])
        ->and($this->requests[0]->formats)->toBe([]);
});

it('releases its frame and draws nothing more when it is released', function (): void {
    $this->presenter->shows($this->list);
    $this->presenter->release();
    $this->presenter->redraw();

    expect($this->frames[0]->released)->toBeTrue()
        ->and($this->presenter->list())->toBeNull()
        ->and($this->engine->executed)->toBe(1);
});

it('draws with the engine it was given, whatever the default is', function (): void {
    $other = new FakeEngine();
    app('engines')->extend('other', fn () => $other);
    config(['engines.default' => 'fake']);

    (new Presenter($this->target, 'other'))->shows($this->list);

    expect($other->executed)->toBe(1)
        ->and($this->engine->executed)->toBe(0);
});

it('draws with the engine Gfx is configured with when it is given none', function (): void {
    config(['engines.default' => 'fake']);

    (new Presenter($this->target))->shows($this->list);

    expect($this->engine->executed)->toBe(1);
});

it('refuses to draw when it is given no engine and none is configured', function (): void {
    expect(fn () => (new Presenter($this->target))->shows($this->list))->toThrow(EngineException::class);
});

/** A surface that lends: an engine makes its frame over what is lent, once. */
class PresenterLendingSurface implements DrawingSurface
{
    public function size(): array
    {
        return [4, 3];
    }

    public function scale(): float
    {
        return 1.0;
    }

    public function lends(): array
    {
        return [PixelMemory::class];
    }

    public function lend(string $form): object
    {
        return new PixelMemory(4096, 4, 3, 16, FormatSpec::bgra8Premultiplied(), new stdClass());
    }

    public function formats(): array
    {
        return [];
    }
}

/** An engine that counts the frames it makes. */
class PresenterCountingEngine extends FakeEngine
{
    public int $made = 0;

    public function frame(DrawingSurface $surface): \Surface\Contracts\Engines\Frame
    {
        $this->made++;

        return parent::frame($surface);
    }
}

it('takes a new frame for every draw on a surface that lends, the old one released and drawn over nothing', function (): void {
    $target = new class($this->target) implements Target {
        public function __construct(public FakeTarget $inner) {}

        public function surface(): DrawingSurface
        {
            return new PresenterLendingSurface();
        }

        public function present(FrameResponse $response): void
        {
            $this->inner->present($response);
        }
    };
    $presenter = new Presenter($target, 'fake');

    $presenter->shows($this->list);
    $presenter->redraw();
    $presenter->redraw();

    expect($this->frames)->toHaveCount(3)
        ->and($this->frames[0]->released)->toBeTrue()
        ->and($this->frames[1]->released)->toBeTrue()
        ->and($this->frames[2]->released)->toBeFalse()
        ->and($this->engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::NOTHING, FrameHolds::NOTHING])
        ->and($this->target->presented)->toHaveCount(3);
});

it('resolves the engine once, at its first draw, and keeps it when the configured one changes', function (): void {
    $first = new PresenterCountingEngine();
    $second = new PresenterCountingEngine();
    app('engines')->extend('first', fn () => $first);
    app('engines')->extend('second', fn () => $second);
    config(['engines.default' => 'first']);
    $presenter = new Presenter($this->target);

    $presenter->shows($this->list);
    config(['engines.default' => 'second']);
    $this->target->width = 8;
    $presenter->redraw();

    expect($first->made)->toBe(2)
        ->and($first->executed)->toBe(2)
        ->and($second->made)->toBe(0)
        ->and($second->executed)->toBe(0);
});
