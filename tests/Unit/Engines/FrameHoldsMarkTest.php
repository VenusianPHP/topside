<?php

declare(strict_types=1);

use Surface\Engines\PixelMemory;
use Surface\Engines\FrameRequest;
use Surface\Engines\FrameResponse;
use Surface\Contracts\Engines\Frame;
use Surface\Contracts\Engines\FrameHolds;
use Surface\Contracts\Engines\Capability;
use Surface\Contracts\Engines\FrameOutcome;
use Voyager\Contracts\Debug\ExceptionHandler;
use Venusian\Topside\Tests\Fakes\Engines\FakeFrame;
use Venusian\Topside\Tests\Fakes\Engines\FakeEngine;
use Surface\Contracts\Engines\Mail\CapabilityMissing;
use Venusian\Topside\Tests\Fakes\FakeExceptionHandler;
use Venusian\Topside\Tests\Fakes\Engines\FakeMiddleware;
use Venusian\Topside\Tests\Fakes\Engines\FakeFrameRequest;
use Venusian\Topside\Tests\Fakes\Engines\FirstFakeMiddleware;
use Venusian\Topside\Tests\Fakes\Engines\SecondFakeMiddleware;

beforeEach(function (): void {
    FakeMiddleware::$trace = [];
    FakeEngine::$installed = true;

    $this->handler = new FakeExceptionHandler();
    app()->registerInstance(ExceptionHandler::class, $this->handler);
});

/** A request for $frame that says the frame holds $holds. */
function holding(Frame $frame, FrameHolds $holds = FrameHolds::LAST_DRAW): FrameRequest
{
    return new FrameRequest($frame, [], [], [], $holds);
}

it('keeps what the frame holds in every copy of a request', function (): void {
    $request = holding(new FakeFrame());

    expect($request->withListUnder(drawList())->holds)->toBe(FrameHolds::LAST_DRAW)
        ->and($request->withListOver(drawList())->holds)->toBe(FrameHolds::LAST_DRAW);
});

/*
|--------------------------------------------------------------------------
| Rule: a driver is told a frame holds its last draw only when the kernel can vouch for it
|--------------------------------------------------------------------------
*/

/** A middleware handler that answers with the frame it was handed, drawn, without calling $next. */
function answersEarly(): Closure
{
    return static fn (FrameRequest $request): FrameResponse => new FrameResponse($request->frame, FrameOutcome::DRAWN, [], []);
}

it('tells the driver nothing is kept on the first draw of a frame and its last draw on the next, while the middleware see the asker\'s word', function (): void {
    $engine = fakeEngine();
    $seen = [];
    fakeMiddleware(FirstFakeMiddleware::class, 'a', handle: function (FrameRequest $request, Closure $next) use (&$seen): FrameResponse {
        $seen[] = $request->holds;

        return $next($request);
    });
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);
    $frame = new FakeFrame();

    $pipeline->draw(holding($frame));
    $pipeline->draw(holding($frame));

    expect($engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::LAST_DRAW])
        ->and($seen)->toBe([FrameHolds::LAST_DRAW, FrameHolds::LAST_DRAW]);
});

it('hands the driver a subclass of FrameRequest as that subclass when its last draw is made nothing', function (): void {
    $handed = [];
    fakeEngine(new FakeEngine(execute: function (FrameRequest $request) use (&$handed): FrameResponse {
        $handed[] = [$request::class, $request->holds];

        return new FrameResponse($request->frame, FrameOutcome::DRAWN, [], []);
    }));

    kernel()->pipeline('fake')->draw(new FakeFrameRequest(new FakeFrame(), [], [], [], FrameHolds::LAST_DRAW));

    expect($handed)->toBe([[FakeFrameRequest::class, FrameHolds::NOTHING]]);
});

it('takes the mark off a frame drawn over a backdrop', function (): void {
    $engine = fakeEngine();
    $pipeline = kernel()->pipeline('fake');
    $frame = new FakeFrame();

    $pipeline->draw(holding($frame, FrameHolds::NOTHING));
    $pipeline->draw(holding($frame, FrameHolds::BACKDROP));
    $pipeline->draw(holding($frame));

    expect($engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::BACKDROP, FrameHolds::NOTHING]);
});

it('takes the mark off a frame dropped because its form was not asked for', function (): void {
    $engine = fakeEngine();
    $pipeline = kernel()->pipeline('fake');
    $frame = new FakeFrame();

    $pipeline->draw(holding($frame, FrameHolds::NOTHING));
    $dropped = $pipeline->draw(new FrameRequest($frame, [], [PixelMemory::class]));
    $pipeline->draw(holding($frame));

    expect($dropped->outcome)->toBe(FrameOutcome::DROPPED)
        ->and($engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::NOTHING, FrameHolds::NOTHING]);
});

it('takes the mark off a frame dropped because the driver threw', function (): void {
    $calls = 0;
    $engine = fakeEngine(new FakeEngine(execute: function (FrameRequest $request) use (&$calls): FrameResponse {
        if (++$calls === 2) {
            throw new RuntimeException('The driver failed.');
        }

        return new FrameResponse($request->frame, FrameOutcome::DRAWN, [], []);
    }));
    $pipeline = kernel()->pipeline('fake');
    $frame = new FakeFrame();

    $pipeline->draw(holding($frame, FrameHolds::NOTHING));
    $dropped = $pipeline->draw(holding($frame));
    $pipeline->draw(holding($frame));

    expect($dropped->outcome)->toBe(FrameOutcome::DROPPED)
        ->and($engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::LAST_DRAW, FrameHolds::NOTHING]);
});

it('never tells the driver a frame holds its last draw while a writer is in the pipeline', function (): void {
    $engine = fakeEngine();
    fakeMiddleware(FirstFakeMiddleware::class, 'a', writes: true);
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);
    $frame = new FakeFrame();

    kernel()->pipeline('fake')->draw(holding($frame, FrameHolds::NOTHING));
    $pipeline->draw(holding($frame));
    $pipeline->draw(holding($frame));

    expect($engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::NOTHING, FrameHolds::NOTHING]);
});

it('tells the driver a frame holds its last draw again only after a draw with no writer, once the writer is removed', function (): void {
    $engine = fakeEngine();
    fakeMiddleware(FirstFakeMiddleware::class, 'a', writes: true);
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);
    $frame = new FakeFrame();

    $pipeline->draw(holding($frame, FrameHolds::NOTHING));
    $pipeline->remove(FirstFakeMiddleware::class);
    $pipeline->draw(holding($frame));
    $pipeline->draw(holding($frame));

    expect($engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::NOTHING, FrameHolds::LAST_DRAW]);
});

it('takes the mark off a frame a writer threw on before the driver', function (): void {
    $engine = fakeEngine();
    fakeMiddleware(FirstFakeMiddleware::class, 'a', handle: throwsBefore('The writer failed.'), writes: true);
    $plain = kernel()->pipeline('fake');
    $writing = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);
    $frame = new FakeFrame();

    $plain->draw(holding($frame, FrameHolds::NOTHING));
    $dropped = $writing->draw(holding($frame));
    $writing->draw(holding($frame));

    expect($dropped->outcome)->toBe(FrameOutcome::DROPPED)
        ->and($engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::NOTHING]);
});

it('takes the mark off a frame a writer threw on, though a middleware outside caught it and answered', function (): void {
    $engine = fakeEngine();
    fakeMiddleware(FirstFakeMiddleware::class, 'outer', handle: function (FrameRequest $request, Closure $next): FrameResponse {
        try {
            return $next($request);
        } catch (RuntimeException) {
            return new FrameResponse($request->frame, FrameOutcome::DRAWN, [], []);
        }
    });
    fakeMiddleware(SecondFakeMiddleware::class, 'inner', handle: throwsBefore('The writer failed.'), writes: true);
    $plain = kernel()->pipeline('fake');
    $frame = new FakeFrame();

    $plain->draw(holding($frame, FrameHolds::NOTHING));
    $dropped = kernel()->pipeline('fake', [FirstFakeMiddleware::class, SecondFakeMiddleware::class])->draw(holding($frame));
    $plain->draw(holding($frame));

    expect($dropped->outcome)->toBe(FrameOutcome::DROPPED)
        ->and($engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::NOTHING]);
});

it('takes the mark off a frame a middleware threw on before the driver, though none writes', function (): void {
    $engine = fakeEngine();
    fakeMiddleware(FirstFakeMiddleware::class, 'a', handle: throwsBefore('The middleware failed.'));
    $plain = kernel()->pipeline('fake');
    $frame = new FakeFrame();

    $plain->draw(holding($frame, FrameHolds::NOTHING));
    kernel()->pipeline('fake', [FirstFakeMiddleware::class])->draw(holding($frame));
    $plain->draw(holding($frame));

    expect($engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::NOTHING]);
});

it('takes the mark off a frame a writer in another pipeline was handed, though no driver was reached', function (): void {
    $engine = fakeEngine();
    fakeMiddleware(FirstFakeMiddleware::class, 'a', handle: answersEarly(), writes: true);
    $plain = kernel()->pipeline('fake');
    $frame = new FakeFrame();

    $plain->draw(holding($frame, FrameHolds::NOTHING));
    kernel()->pipeline('fake', [FirstFakeMiddleware::class])->draw(holding($frame));
    $plain->draw(holding($frame));

    expect($engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::NOTHING]);
});

it('puts the mark back on a frame a middleware that does not write answered without the driver', function (): void {
    $engine = fakeEngine();
    fakeMiddleware(FirstFakeMiddleware::class, 'a', handle: answersEarly());
    $plain = kernel()->pipeline('fake');
    $frame = new FakeFrame();

    $plain->draw(holding($frame, FrameHolds::NOTHING));
    kernel()->pipeline('fake', [FirstFakeMiddleware::class])->draw(holding($frame));
    $plain->draw(holding($frame));

    expect($engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::LAST_DRAW]);
});

it('does not tell the driver a frame holds its last draw when a middleware puts the word in', function (): void {
    $engine = fakeEngine();
    fakeMiddleware(FirstFakeMiddleware::class, 'a', handle: static function (FrameRequest $request, Closure $next): FrameResponse {
        return $next(holding($request->frame));
    });
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);
    $frame = new FakeFrame();

    $pipeline->draw(holding($frame, FrameHolds::NOTHING));
    $pipeline->draw(holding($frame, FrameHolds::NOTHING));

    expect($engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::NOTHING]);
});

it('lets a middleware take the word away, keeping the mark when nothing is kept and taking it off over a backdrop', function (): void {
    $engine = fakeEngine();
    fakeMiddleware(FirstFakeMiddleware::class, 'a', handle: static function (FrameRequest $request, Closure $next): FrameResponse {
        return $next(holding($request->frame, FrameHolds::NOTHING));
    });
    fakeMiddleware(SecondFakeMiddleware::class, 'b', handle: static function (FrameRequest $request, Closure $next): FrameResponse {
        return $next($request->withBackdrop());
    });
    $plain = kernel()->pipeline('fake');
    $frame = new FakeFrame();

    $plain->draw(holding($frame, FrameHolds::NOTHING));
    kernel()->pipeline('fake', [FirstFakeMiddleware::class])->draw(holding($frame));
    $plain->draw(holding($frame));
    kernel()->pipeline('fake', [SecondFakeMiddleware::class])->draw(holding($frame));
    $plain->draw(holding($frame));

    expect($engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::NOTHING, FrameHolds::LAST_DRAW, FrameHolds::BACKDROP, FrameHolds::NOTHING]);
});

it('does not tell the driver a frame holds its last draw when a middleware hands it another frame, and takes that frame\'s mark off', function (): void {
    $engine = fakeEngine();
    $other = new FakeFrame();
    fakeMiddleware(FirstFakeMiddleware::class, 'a', handle: static function (FrameRequest $request, Closure $next) use ($other): FrameResponse {
        return $next(holding($other, $request->holds));
    });
    $plain = kernel()->pipeline('fake');
    $frame = new FakeFrame();

    $plain->draw(holding($frame, FrameHolds::NOTHING));
    $plain->draw(holding($other, FrameHolds::NOTHING));
    kernel()->pipeline('fake', [FirstFakeMiddleware::class])->draw(holding($frame));
    $plain->draw(holding($other));
    $plain->draw(holding($frame));

    expect($engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::NOTHING, FrameHolds::NOTHING, FrameHolds::NOTHING, FrameHolds::NOTHING]);
});

it('takes the mark off a third frame that crosses a writer', function (): void {
    $engine = fakeEngine();
    $third = new FakeFrame();
    fakeMiddleware(FirstFakeMiddleware::class, 'outer', writes: true);
    fakeMiddleware(SecondFakeMiddleware::class, 'inner', handle: static function (FrameRequest $request, Closure $next) use ($third): FrameResponse {
        return $next($request)->withFrame($third);
    });
    $plain = kernel()->pipeline('fake');

    $plain->draw(holding($third, FrameHolds::NOTHING));
    kernel()->pipeline('fake', [FirstFakeMiddleware::class, SecondFakeMiddleware::class])->draw(holding(new FakeFrame(), FrameHolds::NOTHING));
    $plain->draw(holding($third));

    expect($engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::NOTHING, FrameHolds::NOTHING]);
});

it('judges a draw on the middleware it began with, so a writer that removes itself during it still keeps the mark off', function (): void {
    $engine = fakeEngine();
    $pipeline = null;
    fakeMiddleware(FirstFakeMiddleware::class, 'a', handle: static function (FrameRequest $request, Closure $next) use (&$pipeline): FrameResponse {
        $response = $next($request);
        $pipeline->remove(FirstFakeMiddleware::class);

        return $response;
    }, writes: true);
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);
    $frame = new FakeFrame();

    $pipeline->draw(holding($frame, FrameHolds::NOTHING));
    $pipeline->draw(holding($frame));

    expect($engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::NOTHING]);
});

it('judges a draw on the middleware it began with, so a writer added during it does not keep the mark off', function (): void {
    $engine = fakeEngine();
    $pipeline = null;
    fakeMiddleware(FirstFakeMiddleware::class, 'a', handle: static function (FrameRequest $request, Closure $next) use (&$pipeline): FrameResponse {
        $response = $next($request);
        $pipeline->add(SecondFakeMiddleware::class);

        return $response;
    });
    fakeMiddleware(SecondFakeMiddleware::class, 'b', writes: true);
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);
    $frame = new FakeFrame();

    $pipeline->draw(holding($frame, FrameHolds::NOTHING));
    kernel()->pipeline('fake')->draw(holding($frame));

    expect($engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::LAST_DRAW]);
});

it('takes the mark off a frame a writer hands back', function (): void {
    $engine = fakeEngine();
    $third = new FakeFrame();
    fakeMiddleware(FirstFakeMiddleware::class, 'a', handle: static function (FrameRequest $request, Closure $next) use ($third): FrameResponse {
        return $next($request)->withFrame($third);
    }, writes: true);
    $plain = kernel()->pipeline('fake');

    $plain->draw(holding($third, FrameHolds::NOTHING));
    kernel()->pipeline('fake', [FirstFakeMiddleware::class])->draw(holding(new FakeFrame(), FrameHolds::NOTHING));
    $plain->draw(holding($third));

    expect($engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::NOTHING, FrameHolds::NOTHING]);
});

it('leaves no mark from a draw nested in a listener of CapabilityMissing once the draw around it ends', function (): void {
    $engine = fakeEngine(new FakeEngine(execute: function (FrameRequest $request) use (&$engine): FrameResponse {
        $engine->miss(Capability::CLIP_TO_PATH);

        return new FrameResponse($request->frame, FrameOutcome::DRAWN, [], []);
    }));
    $pipeline = kernel()->pipeline('fake');
    $frame = new FakeFrame();
    app('signals')->listen(CapabilityMissing::class, function () use ($pipeline, $frame): void {
        $pipeline->draw(holding($frame, FrameHolds::NOTHING));
    });

    $pipeline->draw(holding($frame, FrameHolds::NOTHING));
    $pipeline->draw(holding($frame));

    expect($engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::NOTHING, FrameHolds::NOTHING]);
});

it('does not tell the driver a frame holds its last draw when a listener of CapabilityMissing drew it before the driver was reached', function (): void {
    $other = new FakeFrame();
    $engine = fakeEngine(new FakeEngine(execute: function (FrameRequest $request) use (&$engine, $other): FrameResponse {
        if ($request->frame === $other) {
            $engine->miss(Capability::CLIP_TO_PATH);
        }

        return new FrameResponse($request->frame, FrameOutcome::DRAWN, [], []);
    }));
    $plain = kernel()->pipeline('fake');
    $frame = new FakeFrame();
    app('signals')->listen(CapabilityMissing::class, function () use ($plain, $frame): void {
        $plain->draw(holding($frame, FrameHolds::NOTHING));
    });
    fakeMiddleware(FirstFakeMiddleware::class, 'a', handle: static function (FrameRequest $request, Closure $next) use ($plain, $other): FrameResponse {
        $plain->draw(holding($other, FrameHolds::NOTHING));

        return $next($request);
    });

    $plain->draw(holding($frame, FrameHolds::NOTHING));
    kernel()->pipeline('fake', [FirstFakeMiddleware::class])->draw(holding($frame));
    $plain->draw(holding($frame));

    expect($engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::NOTHING, FrameHolds::NOTHING, FrameHolds::NOTHING, FrameHolds::LAST_DRAW]);
});

it('shares the mark of a frame between pipelines', function (): void {
    $engine = fakeEngine();
    $frame = new FakeFrame();

    kernel()->pipeline('fake')->draw(holding($frame, FrameHolds::NOTHING));
    kernel()->pipeline('fake')->draw(holding($frame));

    expect($engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::LAST_DRAW]);
});

it('keeps a mark for each frame drawn in turn', function (): void {
    $engine = fakeEngine();
    $pipeline = kernel()->pipeline('fake');
    $first = new FakeFrame();
    $second = new FakeFrame();

    $pipeline->draw(holding($first, FrameHolds::NOTHING));
    $pipeline->draw(holding($second, FrameHolds::NOTHING));
    $pipeline->draw(holding($first));
    $pipeline->draw(holding($second));

    expect($engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::NOTHING, FrameHolds::LAST_DRAW, FrameHolds::LAST_DRAW]);
});

it('asks a middleware whether it writes once, when it joins', function (): void {
    fakeEngine();
    $middleware = fakeMiddleware(FirstFakeMiddleware::class, 'a', writes: true);
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);
    $asked = $middleware->asked;

    $pipeline->draw(holding(new FakeFrame()));
    $pipeline->draw(holding(new FakeFrame()));

    expect($asked)->toBe(4)
        ->and($middleware->asked)->toBe(4);
});

it('hands a throw from writes() to whoever built the pipeline, and add() leaves the pipeline as it was', function (): void {
    $engine = fakeEngine();
    fakeMiddleware(FirstFakeMiddleware::class, 'a', refusesToSayItWrites: $refusal = new LogicException('no answer'));
    $pipeline = kernel()->pipeline('fake');

    expect(fn () => kernel()->pipeline('fake', [FirstFakeMiddleware::class]))->toThrow($refusal)
        ->and(fn () => $pipeline->add(FirstFakeMiddleware::class))->toThrow($refusal);

    $pipeline->draw(frameRequest());

    expect(FakeMiddleware::$trace)->toBe([])
        ->and($engine->executed)->toBe(1);
});
