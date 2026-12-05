<?php

declare(strict_types=1);

use Surface\Engines\FrameRequest;
use Surface\Engines\FrameResponse;
use Surface\Graphics\DrawList;
use Surface\NutsAndBolts\Color;
use Surface\Contracts\Graphics\Painter;
use Surface\Contracts\Engines\Capability;
use Surface\Contracts\Engines\FrameOutcome;
use Surface\Contracts\Engines\GlyphCapability;
use Surface\Contracts\Engines\EngineCapability;
use Voyager\Contracts\Debug\ExceptionHandler;
use Venusian\Topside\Tests\Fakes\Engines\FakeFrame;
use Venusian\Topside\Tests\Fakes\Engines\FakeEngine;
use Surface\Contracts\Engines\Mail\CapabilityMissing;
use Venusian\Topside\Tests\Fakes\FakeExceptionHandler;
use Venusian\Topside\Tests\Fakes\Engines\FakeMiddleware;
use Venusian\Topside\Tests\Fakes\Typography\FakeTypesetter;
use Venusian\Topside\Tests\Fakes\Engines\FakeGlyphEngine;

/*
| An engine that is not a GlyphEngine is never handed a run, so the pipeline reports the run it left out: RUNS is
| added to what was missed, and one mail goes out for each engine. Nothing throws and the frame is shown.
*/

beforeEach(function (): void {
    FakeMiddleware::$trace = [];
    FakeEngine::$installed = true;

    $this->handler = new FakeExceptionHandler();
    app()->registerInstance(ExceptionHandler::class, $this->handler);

    $this->mail = [];
    app('signals')->listen(CapabilityMissing::class, function (CapabilityMissing $missing): void {
        $this->mail[] = [$missing->name(), $missing->capability];
    });
});

/** A list of one picture: a triangle, and a run when $runs says so. */
function listOfRuns(string $driver, bool $runs = true): DrawList
{
    $recorder = recorder($driver);
    $root = $recorder->group();
    $root->add($recorder->record(function (Painter $painter) use ($runs): void {
        $painter->fill(triangle($painter), new Color(1.0, 0.0, 0.0));
        if ($runs) {
            $painter->glyphs((new FakeTypesetter(ink: [0.0, 0.0, 8.0, 8.0]))->run(), new Color(0.0, 0.0, 0.0));
        }
    }));

    return $recorder->list($root);
}

/** @param list<DrawList> $lists */
function requestOf(array $lists): FrameRequest
{
    return new FrameRequest(new FakeFrame(), $lists);
}

it('keeps Capability\'s eight cases, and puts what a run can lack in GlyphCapability', function (): void {
    expect(array_map(static fn (Capability $case): string => $case->name, Capability::cases()))->toBe([
        'QUADRATIC_SEGMENTS', 'CLIP_TO_PATH', 'GROUP_OPACITY', 'GRADIENT_SPREAD',
        'STROKE_DASHES', 'STROKE_MITER_LIMIT', 'GRADIENT_HARD_STOPS', 'GRADIENT_UNLIMITED_STOPS',
    ])
        ->and(GlyphCapability::cases())->toBe([GlyphCapability::RUNS, GlyphCapability::MASKS])
        ->and(GlyphCapability::MASKS->value)->toBe('glyph-masks')
        ->and(Capability::STROKE_DASHES)->toBeInstanceOf(EngineCapability::class)
        ->and(GlyphCapability::RUNS)->toBeInstanceOf(EngineCapability::class);
});

it('adds RUNS to what was missed for an engine that is not a GlyphEngine, and shows the frame', function (string $driver): void {
    $engine = fakeEngine();

    $response = kernel()->pipeline('fake')->draw(requestOf([listOfRuns($driver, false), listOfRuns($driver)]));

    expect($engine->executed)->toBe(1)
        ->and($response->outcome)->toBe(FrameOutcome::DRAWN)
        ->and($response->missed)->toBe([GlyphCapability::RUNS])
        ->and($this->mail)->toBe([['engine.capability.missing.fake', GlyphCapability::RUNS]])
        ->and($this->handler->messages())->toBe([]);
})->with(['php', 'c']);

it('adds RUNS after what the engine missed itself, once', function (string $driver): void {
    fakeEngine(new FakeEngine(execute: fn (FrameRequest $request): FrameResponse => new FrameResponse(
        $request->frame,
        FrameOutcome::DRAWN,
        [],
        [Capability::STROKE_DASHES],
    )));

    $response = kernel()->pipeline('fake')->draw(requestOf([listOfRuns($driver), listOfRuns($driver)]));

    expect($response->missed)->toBe([Capability::STROKE_DASHES, GlyphCapability::RUNS]);
})->with(['php', 'c']);

it('adds nothing for lists that hold no run', function (string $driver): void {
    fakeEngine();

    $response = kernel()->pipeline('fake')->draw(requestOf([listOfRuns($driver, false)]));

    expect($response->missed)->toBe([])
        ->and($this->mail)->toBe([]);
})->with(['php', 'c']);

it('asks a GlyphEngine nothing and adds nothing', function (string $driver): void {
    fakeEngine(new FakeGlyphEngine());

    $response = kernel()->pipeline('fake')->draw(requestOf([listOfRuns($driver)]));

    expect($response->missed)->toBe([])
        ->and($this->mail)->toBe([]);
})->with(['php', 'c']);

it('counts a list a middleware added, since it asks the request the engine was handed', function (string $driver): void {
    fakeEngine();
    $added = listOfRuns($driver);
    fakeMiddleware(FakeMiddleware::class, handle: fn (FrameRequest $request, Closure $next): FrameResponse => $next($request->withListOver($added)));

    $response = kernel()->pipeline('fake', [FakeMiddleware::class])->draw(requestOf([listOfRuns($driver, false)]));

    expect($response->missed)->toBe([GlyphCapability::RUNS]);
})->with(['php', 'c']);

it('sends the mail once for an engine over two pipelines, and says what was missed on every frame', function (string $driver): void {
    fakeEngine();
    $first = kernel()->pipeline('fake');
    $second = kernel()->pipeline('fake');

    $responses = [
        $first->draw(requestOf([listOfRuns($driver)])),
        $second->draw(requestOf([listOfRuns($driver)])),
        $first->draw(requestOf([listOfRuns($driver)])),
    ];

    expect(array_map(static fn (FrameResponse $response): array => $response->missed, $responses))
        ->toBe([[GlyphCapability::RUNS], [GlyphCapability::RUNS], [GlyphCapability::RUNS]])
        ->and($this->mail)->toBe([['engine.capability.missing.fake', GlyphCapability::RUNS]]);
})->with(['php', 'c']);

it('shows the frame when a CapabilityMissing listener throws, and reports it', function (string $driver): void {
    app('signals')->listen(CapabilityMissing::class, function (): void {
        throw new RuntimeException('the listener broke');
    });
    fakeEngine();

    $response = kernel()->pipeline('fake')->draw(requestOf([listOfRuns($driver)]));

    expect($response->outcome)->toBe(FrameOutcome::DRAWN)
        ->and($response->missed)->toBe([GlyphCapability::RUNS])
        ->and($this->handler->messages())->toBe(["A listener of CapabilityMissing for engine 'fake' threw: the listener broke"]);
})->with(['php', 'c']);
