<?php

declare(strict_types=1);

use Surface\Engines\FrameRequest;
use Surface\Engines\FrameResponse;
use Surface\Graphics\DrawList;
use Surface\NutsAndBolts\Color;
use Surface\Contracts\Graphics\Painter;
use Surface\Contracts\Engines\Capability;
use Surface\Contracts\Engines\FrameOutcome;
use Surface\Contracts\Engines\EngineCapability;
use Surface\Contracts\Engines\GlyphCapability;
use Surface\Contracts\Engines\ImageCapability;
use Voyager\Contracts\Debug\ExceptionHandler;
use Venusian\Topside\Tests\Fakes\Engines\FakeFrame;
use Venusian\Topside\Tests\Fakes\Engines\FakeEngine;
use Venusian\Topside\Tests\Fakes\Images\FakeImage;
use Surface\Contracts\Engines\Mail\CapabilityMissing;
use Venusian\Topside\Tests\Fakes\FakeExceptionHandler;
use Venusian\Topside\Tests\Fakes\Engines\FakeMiddleware;
use Venusian\Topside\Tests\Fakes\Engines\FakeGlyphEngine;
use Venusian\Topside\Tests\Fakes\Engines\FakeImageEngine;
use Venusian\Topside\Tests\Fakes\Typography\FakeTypesetter;

/*
| An engine that is not an ImageEngine is never handed an image, so the pipeline reports the image it left out: IMAGES is
| added to what was missed, and one mail goes out for each engine. Runs and images are reported apart.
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

/** A request of one list of one picture: a triangle, then what is asked for. */
function imageRequest(string $driver, bool $image = true, bool $run = false): FrameRequest
{
    return new FrameRequest(new FakeFrame(), [imageList($driver, $image, $run)]);
}

function imageList(string $driver, bool $image = true, bool $run = false): DrawList
{
    $recorder = recorder($driver);

    return $recorder->list($recorder->group()->add($recorder->record(function (Painter $painter) use ($image, $run): void {
        $painter->fill(triangle($painter), new Color(1.0, 0.0, 0.0));
        if ($image) {
            $painter->image(new FakeImage());
        }
        if ($run) {
            $painter->glyphs((new FakeTypesetter(ink: [0.0, 0.0, 8.0, 8.0]))->run(), new Color(0.0, 0.0, 0.0));
        }
    })));
}

it('puts what an image can lack in ImageCapability', function (): void {
    expect(array_column(ImageCapability::cases(), 'value', 'name'))->toBe([
        'IMAGES' => 'images',
        'TRANSFORMS' => 'image-transforms',
        'SIZE' => 'image-size',
        'SAMPLING' => 'image-sampling',
    ])
        ->and(ImageCapability::IMAGES)->toBeInstanceOf(EngineCapability::class);
});

it('adds IMAGES to what was missed for an engine that is not an ImageEngine, and shows the frame', function (string $driver): void {
    $engine = fakeEngine();

    $response = kernel()->pipeline('fake')->draw(imageRequest($driver));

    expect($engine->executed)->toBe(1)
        ->and($response->outcome)->toBe(FrameOutcome::DRAWN)
        ->and($response->missed)->toBe([ImageCapability::IMAGES])
        ->and($this->mail)->toBe([['engine.capability.missing.fake', ImageCapability::IMAGES]])
        ->and($this->handler->messages())->toBe([]);
})->with(['php', 'c']);

it('adds IMAGES for an engine that draws runs and no images', function (string $driver): void {
    fakeEngine(new FakeGlyphEngine());

    expect(kernel()->pipeline('fake')->draw(imageRequest($driver, run: true))->missed)->toBe([ImageCapability::IMAGES]);
})->with(['php', 'c']);

it('adds RUNS for an engine that draws images and no runs', function (string $driver): void {
    fakeEngine(new FakeImageEngine());

    expect(kernel()->pipeline('fake')->draw(imageRequest($driver, run: true))->missed)->toBe([GlyphCapability::RUNS]);
})->with(['php', 'c']);

it('adds both, each with its mail, for an engine that draws neither', function (string $driver): void {
    fakeEngine();

    expect(kernel()->pipeline('fake')->draw(imageRequest($driver, run: true))->missed)->toBe([GlyphCapability::RUNS, ImageCapability::IMAGES])
        ->and(array_column($this->mail, 1))->toBe([GlyphCapability::RUNS, ImageCapability::IMAGES]);
})->with(['php', 'c']);

it('adds nothing for an ImageEngine, or for a list with no image', function (string $driver): void {
    fakeEngine(new FakeImageEngine());
    $drawn = kernel()->pipeline('fake')->draw(imageRequest($driver));
    fakeEngine();
    $without = kernel()->pipeline('fake')->draw(imageRequest($driver, false));

    expect($drawn->missed)->toBe([])
        ->and($without->missed)->toBe([])
        ->and($this->mail)->toBe([]);
})->with(['php', 'c']);

it('adds IMAGES after what the engine missed itself, and not when it said so', function (string $driver, array $said, array $missed): void {
    fakeEngine(new FakeEngine(execute: fn (FrameRequest $request): FrameResponse => new FrameResponse($request->frame, FrameOutcome::DRAWN, [], $said)));

    expect(kernel()->pipeline('fake')->draw(imageRequest($driver))->missed)->toBe($missed);
})->with(['php', 'c'])->with([
    'another' => [[Capability::STROKE_DASHES], [Capability::STROKE_DASHES, ImageCapability::IMAGES]],
    'the same' => [[ImageCapability::IMAGES], [ImageCapability::IMAGES]],
]);

it('counts a list a middleware added', function (string $driver): void {
    fakeEngine();
    $added = imageList($driver);
    fakeMiddleware(FakeMiddleware::class, handle: fn (FrameRequest $request, Closure $next): FrameResponse => $next($request->withListOver($added)));

    expect(kernel()->pipeline('fake', [FakeMiddleware::class])->draw(imageRequest($driver, false))->missed)->toBe([ImageCapability::IMAGES]);
})->with(['php', 'c']);

it('sends the mail once for an engine over two pipelines, and says what was missed on every frame', function (string $driver): void {
    fakeEngine();
    $first = kernel()->pipeline('fake')->draw(imageRequest($driver));
    $second = kernel()->pipeline('fake')->draw(imageRequest($driver));

    expect([$first->missed, $second->missed])->toBe([[ImageCapability::IMAGES], [ImageCapability::IMAGES]])
        ->and($this->mail)->toBe([['engine.capability.missing.fake', ImageCapability::IMAGES]]);
})->with(['php', 'c']);

it('shows the frame when a CapabilityMissing listener throws, and reports it', function (string $driver): void {
    app('signals')->listen(CapabilityMissing::class, function (): void {
        throw new RuntimeException('the listener broke');
    });
    fakeEngine();

    $response = kernel()->pipeline('fake')->draw(imageRequest($driver));

    expect($response->outcome)->toBe(FrameOutcome::DRAWN)
        ->and($response->missed)->toBe([ImageCapability::IMAGES])
        ->and($this->handler->messages())->toBe(["A listener of CapabilityMissing for engine 'fake' threw: the listener broke"]);
})->with(['php', 'c']);
