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

/** A surface that lends its forms, each time the object a test puts there, and states the formats it wants. */
class PresenterLendingSurface implements DrawingSurface
{
    /** @var list<class-string> every form it was asked to lend, in order */
    public array $asked = [];

    /**
     * @param array<class-string, Closure(): object> $lent
     * @param list<FormatSpec> $formats
     */
    public function __construct(public array $lent, public int $width = 4, public array $formats = []) {}

    public function size(): array
    {
        return [$this->width, 3];
    }

    public function scale(): float
    {
        return 1.0;
    }

    public function lends(): array
    {
        return array_keys($this->lent);
    }

    public function lend(string $form): object
    {
        $this->asked[] = $form;

        return ($this->lent[$form])();
    }

    public function formats(): array
    {
        return $this->formats;
    }
}

/** A target that hands out one lending surface and records what it is told to present in a FakeTarget. */
function lendingTarget(PresenterLendingSurface $surface, FakeTarget $record): Target
{
    return new class($surface, $record) implements Target {
        public function __construct(public PresenterLendingSurface $lending, public FakeTarget $record) {}

        public function surface(): DrawingSurface
        {
            return $this->lending;
        }

        public function present(FrameResponse $response): void
        {
            $this->record->present($response);
        }
    };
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

it('keeps its frame on a surface that lends the same object in the form the engine takes', function (): void {
    $this->engine->takes = [ArrayObject::class];
    $place = new ArrayObject();
    $surface = new PresenterLendingSurface([ArrayObject::class => fn (): object => $place]);
    $presenter = new Presenter(lendingTarget($surface, $this->target), 'fake');

    $presenter->shows($this->list);
    $presenter->redraw();

    expect($this->frames)->toHaveCount(2)
        ->and($this->frames[1])->toBe($this->frames[0])
        ->and($this->frames[0]->released)->toBeFalse()
        ->and($this->engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::LAST_DRAW])
        ->and($surface->asked)->toBe([ArrayObject::class, ArrayObject::class]);
});

it('takes a new frame for every draw on a surface that lends another object each time, the old one released and drawn over nothing', function (): void {
    $this->engine->takes = [PixelMemory::class];
    $surface = new PresenterLendingSurface([PixelMemory::class => fn (): object => new PixelMemory(4096, 4, 3, 16, FormatSpec::bgra8Premultiplied(), new stdClass())]);
    $presenter = new Presenter(lendingTarget($surface, $this->target), 'fake');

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

it('keeps its own frame on a surface that lends only forms the engine does not take, and asks for none of them', function (): void {
    $surface = new PresenterLendingSurface([ArrayObject::class => fn (): object => new ArrayObject()]);
    $presenter = new Presenter(lendingTarget($surface, $this->target), 'fake');

    $presenter->shows($this->list);
    $presenter->redraw();

    expect($this->frames)->toHaveCount(2)
        ->and($this->frames[1])->toBe($this->frames[0])
        ->and($this->engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::LAST_DRAW])
        ->and($surface->asked)->toBe([]);
});

it('asks for the first form the surface lends that the engine takes', function (): void {
    $this->engine->takes = [SplStack::class, SplQueue::class];
    $queue = new SplQueue();
    $surface = new PresenterLendingSurface([
        ArrayObject::class => fn (): object => new ArrayObject(),
        SplQueue::class => fn (): object => $queue,
        SplStack::class => fn (): object => new SplStack(),
    ]);

    (new Presenter(lendingTarget($surface, $this->target), 'fake'))->shows($this->list);

    expect($surface->asked)->toBe([SplQueue::class]);
});

it('asks for no format and presents the frame on a surface that lends a form the engine takes and states formats', function (): void {
    $this->engine->takes = [ArrayObject::class];
    $place = new ArrayObject();
    $surface = new PresenterLendingSurface([ArrayObject::class => fn (): object => $place], formats: [FormatSpec::bgra8Premultiplied()]);
    $this->engine->execute = function (FrameRequest $request): FrameResponse {
        $this->requests[] = $request;

        return new FrameResponse($request->frame, FrameOutcome::DRAWN, [], []);
    };

    (new Presenter(lendingTarget($surface, $this->target), 'fake'))->shows($this->list);

    expect($this->requests[0]->accepts)->toBe([])
        ->and($this->requests[0]->formats)->toBe([])
        ->and($this->target->presented)->toHaveCount(1);
});

it('keeps its frame on a lent place when the formats the surface states change', function (): void {
    $this->engine->takes = [ArrayObject::class];
    $place = new ArrayObject();
    $surface = new PresenterLendingSurface([ArrayObject::class => fn (): object => $place], formats: [FormatSpec::bgra8Premultiplied()]);
    $presenter = new Presenter(lendingTarget($surface, $this->target), 'fake');

    $presenter->shows($this->list);
    $surface->formats = [FormatSpec::rgba8Premultiplied()];
    $presenter->redraw();

    expect($this->frames)->toHaveCount(2)
        ->and($this->frames[1])->toBe($this->frames[0])
        ->and($this->engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::LAST_DRAW]);
});

it('asks for pixel memory in the formats on a surface that lends only forms the engine does not take', function (): void {
    $surface = new PresenterLendingSurface([ArrayObject::class => fn (): object => new ArrayObject()], formats: [FormatSpec::bgra8Premultiplied()]);
    $this->engine->execute = function (FrameRequest $request): FrameResponse {
        $this->requests[] = $request;

        return new FrameResponse(new FakeFrame([PixelMemory::class], 4, 3, memory: new PixelMemory(0, 4, 3, 16, FormatSpec::bgra8Premultiplied(), new stdClass())), FrameOutcome::DRAWN, [], []);
    };

    (new Presenter(lendingTarget($surface, $this->target), 'fake'))->shows($this->list);

    expect($this->requests[0]->accepts)->toBe([PixelMemory::class])
        ->and($this->requests[0]->formats)->toHaveCount(1)
        ->and($this->requests[0]->formats[0]->equals(FormatSpec::bgra8Premultiplied()))->toBeTrue()
        ->and($this->target->presented)->toHaveCount(1)
        ->and($surface->asked)->toBe([]);
});

it('releases its frame and makes a new one when what it was made for over a lent object changes', function (Closure $change): void {
    $this->engine->takes = [ArrayObject::class];
    $place = new stdClass();
    $place->object = new ArrayObject();
    $surface = new PresenterLendingSurface([ArrayObject::class => fn (): object => $place->object]);
    $presenter = new Presenter(lendingTarget($surface, $this->target), 'fake');

    $presenter->shows($this->list);
    $change($surface, $place, $this->engine);
    $presenter->redraw();

    expect($this->frames)->toHaveCount(2)
        ->and($this->frames[1])->not->toBe($this->frames[0])
        ->and($this->frames[0]->released)->toBeTrue()
        ->and($this->engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::NOTHING]);
})->with([
    'the size' => [fn (PresenterLendingSurface $surface) => $surface->width = 8],
    'the object lent' => [fn (PresenterLendingSurface $surface, stdClass $place) => $place->object = new ArrayObject()],
    'the engine\'s answer' => [fn (PresenterLendingSurface $surface, stdClass $place, FakeEngine $engine) => $engine->takes = []],
]);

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
