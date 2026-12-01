<?php

declare(strict_types=1);

use Surface\Engines\PixelMemory;
use Surface\Engines\FrameRequest;
use Surface\Engines\FrameResponse;
use Surface\Contracts\Engines\Frame;
use Surface\Contracts\Engines\FrameHolds;
use Surface\Contracts\Engines\FrameOutcome;
use Voyager\Contracts\Debug\ExceptionHandler;
use Surface\Contracts\Engines\MiddlewareStage;
use Venusian\Topside\Tests\Fakes\Engines\FakeFrame;
use Venusian\Topside\Tests\Fakes\Engines\FakeEngine;
use Venusian\Topside\Tests\Fakes\FakeExceptionHandler;
use Venusian\Topside\Tests\Fakes\Engines\FakeMiddleware;
use Venusian\Topside\Tests\Fakes\Engines\FirstFakeMiddleware;
use Venusian\Topside\Tests\Fakes\Engines\SecondFakeMiddleware;

/*
|--------------------------------------------------------------------------
| Rule: the regions a middleware that keeps answers with stand only when its record vouches for them
|--------------------------------------------------------------------------
|
| The driver answers one small region of the 4 by 3 frame asked for. The keeping middleware answers with an 8 by 6
| frame of its own, carrying the regions it was handed.
*/

beforeEach(function (): void {
    FakeMiddleware::$trace = [];
    FakeEngine::$installed = true;
    $this->handler = new FakeExceptionHandler();
    app()->registerInstance(ExceptionHandler::class, $this->handler);

    $this->engine = fakeEngine(new FakeEngine(execute: static fn (FrameRequest $request): FrameResponse => new FrameResponse($request->frame, FrameOutcome::DRAWN, [[1, 1, 1, 1]], [])));
    $this->own = new FakeFrame(width: 8, height: 6);
    $this->handed = [];
});

/** A request for $frame that says the frame holds $holds. */
function keptRequest(Frame $frame, FrameHolds $holds = FrameHolds::LAST_DRAW): FrameRequest
{
    return new FrameRequest($frame, [], [], [], $holds);
}

/**
 * A keeping middleware's handler: it records the regions its $next handed back and answers with $own carrying them.
 *
 * @param list<list<array{int, int, int, int}>> $handed
 */
function keeper(Frame $own, array &$handed): Closure
{
    return static function (FrameRequest $request, Closure $next) use ($own, &$handed): FrameResponse {
        $response = $next($request);
        $handed[] = $response->changed;

        return new FrameResponse($own, $response->outcome, $response->changed, $response->missed);
    };
}

it('hands a keeping middleware the whole frame on a first draw and the driver\'s regions once its record holds', function (): void {
    fakeMiddleware(FirstFakeMiddleware::class, 'k', handle: keeper($this->own, $this->handed), keeps: true);
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);
    $frame = new FakeFrame();

    $pipeline->draw(keptRequest($frame, FrameHolds::NOTHING));
    $pipeline->draw(keptRequest($frame));

    expect($this->handed)->toBe([[[0, 0, 4, 3]], [[1, 1, 1, 1]]]);
});

it('keeps a record for each request frame, so two frames drawn in turn each have their regions stand', function (): void {
    $first = new FakeFrame();
    $second = new FakeFrame();
    $ownFirst = new FakeFrame(width: 8, height: 6);
    $ownSecond = new FakeFrame(width: 7, height: 5);
    fakeMiddleware(FirstFakeMiddleware::class, 'k', keeps: true, handle: function (FrameRequest $request, Closure $next) use ($first, $ownFirst, $ownSecond): FrameResponse {
        $response = $next($request);
        $this->handed[] = $response->changed;

        return new FrameResponse($request->frame === $first ? $ownFirst : $ownSecond, $response->outcome, $response->changed, []);
    });
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);

    $responses = [];
    foreach ([$first, $second, $first, $second] as $frame) {
        $responses[] = $pipeline->draw(keptRequest($frame));
    }

    expect($this->engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::NOTHING, FrameHolds::LAST_DRAW, FrameHolds::LAST_DRAW])
        ->and($this->handed)->toBe([[[0, 0, 4, 3]], [[0, 0, 4, 3]], [[1, 1, 1, 1]], [[1, 1, 1, 1]]])
        ->and($responses[2]->frame)->toBe($ownFirst)
        ->and($responses[2]->changed)->toBe([[1, 1, 1, 1]])
        ->and($responses[3]->frame)->toBe($ownSecond)
        ->and($responses[3]->changed)->toBe([[1, 1, 1, 1]]);
});

it('hands a keeping middleware the whole frame when its record holds but the driver was not told last draw', function (): void {
    fakeMiddleware(FirstFakeMiddleware::class, 'k', handle: keeper($this->own, $this->handed), keeps: true);
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);
    $frame = new FakeFrame();

    $pipeline->draw(keptRequest($frame, FrameHolds::NOTHING));
    $pipeline->draw(keptRequest($frame, FrameHolds::NOTHING));

    expect($this->engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::NOTHING])
        ->and($this->handed)->toBe([[[0, 0, 4, 3]], [[0, 0, 4, 3]]]);
});

it('lets a keeping middleware\'s regions stand when its record holds and it answers with the frame in the record', function (): void {
    fakeMiddleware(FirstFakeMiddleware::class, 'k', handle: keeper($this->own, $this->handed), keeps: true);
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);
    $frame = new FakeFrame();

    $first = $pipeline->draw(keptRequest($frame, FrameHolds::NOTHING));
    $second = $pipeline->draw(keptRequest($frame));

    expect($first->changed)->toBe([[0, 0, 8, 6]])
        ->and($second->frame)->toBe($this->own)
        ->and($second->changed)->toBe([[1, 1, 1, 1]]);
});

it('answers the whole frame for a keeping middleware that answers with another kept frame than the one in its record', function (): void {
    $other = new FakeFrame(width: 5, height: 5);
    $calls = 0;
    fakeMiddleware(FirstFakeMiddleware::class, 'k', keeps: true, handle: function (FrameRequest $request, Closure $next) use ($other, &$calls): FrameResponse {
        $response = $next($request);
        $this->handed[] = $response->changed;

        return new FrameResponse(++$calls === 1 ? $this->own : $other, $response->outcome, $response->changed, []);
    });
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);
    $frame = new FakeFrame();

    $pipeline->draw(keptRequest($frame, FrameHolds::NOTHING));
    $second = $pipeline->draw(keptRequest($frame));

    expect($this->handed[1])->toBe([[1, 1, 1, 1]])
        ->and($second->changed)->toBe([[0, 0, 5, 5]]);
});

it('hands a keeping middleware the whole frame after another pipeline drew the same frame in between', function (): void {
    fakeMiddleware(FirstFakeMiddleware::class, 'k', handle: keeper($this->own, $this->handed), keeps: true);
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);
    $frame = new FakeFrame();

    $pipeline->draw(keptRequest($frame, FrameHolds::NOTHING));
    kernel()->pipeline('fake')->draw(keptRequest($frame));
    $third = $pipeline->draw(keptRequest($frame));

    expect($this->engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::LAST_DRAW, FrameHolds::LAST_DRAW])
        ->and($this->handed)->toBe([[[0, 0, 4, 3]], [[0, 0, 4, 3]]])
        ->and($third->changed)->toBe([[0, 0, 8, 6]]);
});

it('hands a keeping middleware the whole frame after a draw made while it was removed and added again', function (): void {
    fakeMiddleware(FirstFakeMiddleware::class, 'k', handle: keeper($this->own, $this->handed), keeps: true);
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);
    $frame = new FakeFrame();

    $pipeline->draw(keptRequest($frame, FrameHolds::NOTHING));
    $pipeline->remove(FirstFakeMiddleware::class);
    $pipeline->draw(keptRequest($frame));
    $pipeline->add(FirstFakeMiddleware::class);
    $third = $pipeline->draw(keptRequest($frame));

    expect($this->engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::LAST_DRAW, FrameHolds::LAST_DRAW])
        ->and($this->handed)->toBe([[[0, 0, 4, 3]], [[0, 0, 4, 3]]])
        ->and($third->changed)->toBe([[0, 0, 8, 6]]);
});

it('hands a keeping middleware the whole frame after a draw it did not run in, answered early outside it', function (): void {
    $calls = 0;
    fakeMiddleware(FirstFakeMiddleware::class, 'outer', stage: MiddlewareStage::CONVERSION, handle: static function (FrameRequest $request, Closure $next) use (&$calls): FrameResponse {
        return ++$calls === 2 ? new FrameResponse($request->frame, FrameOutcome::DRAWN, [], []) : $next($request);
    });
    fakeMiddleware(SecondFakeMiddleware::class, 'k', handle: keeper($this->own, $this->handed), keeps: true);
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class, SecondFakeMiddleware::class]);
    $frame = new FakeFrame();

    $pipeline->draw(keptRequest($frame, FrameHolds::NOTHING));
    $pipeline->draw(keptRequest($frame));
    $third = $pipeline->draw(keptRequest($frame));

    expect($this->engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::LAST_DRAW])
        ->and($this->handed)->toBe([[[0, 0, 4, 3]], [[0, 0, 4, 3]]])
        ->and($third->changed)->toBe([[0, 0, 8, 6]]);
});

it('answers the whole frame for a keeping middleware whose last pass answered with the frame it was handed', function (): void {
    $calls = 0;
    fakeMiddleware(FirstFakeMiddleware::class, 'k', keeps: true, handle: function (FrameRequest $request, Closure $next) use (&$calls): FrameResponse {
        $response = $next($request);
        $this->handed[] = $response->changed;

        return ++$calls === 2 ? $response : new FrameResponse($this->own, $response->outcome, $response->changed, []);
    });
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);
    $frame = new FakeFrame();

    $pipeline->draw(keptRequest($frame, FrameHolds::NOTHING));
    $second = $pipeline->draw(keptRequest($frame));
    $third = $pipeline->draw(keptRequest($frame));

    expect($second->changed)->toBe([[1, 1, 1, 1]])
        ->and($this->handed[2])->toBe([[1, 1, 1, 1]])
        ->and($third->changed)->toBe([[0, 0, 8, 6]]);
});

it('hands a keeping middleware the whole frame after a draw that ended dropped', function (): void {
    fakeMiddleware(FirstFakeMiddleware::class, 'k', handle: keeper($this->own, $this->handed), keeps: true);
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);
    $frame = new FakeFrame();

    $pipeline->draw(keptRequest($frame, FrameHolds::NOTHING));
    $dropped = $pipeline->draw(new FrameRequest($frame, [], [PixelMemory::class], [], FrameHolds::LAST_DRAW));
    $third = $pipeline->draw(keptRequest($frame));

    expect($dropped->outcome)->toBe(FrameOutcome::DROPPED)
        ->and($this->engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::LAST_DRAW, FrameHolds::NOTHING])
        ->and($this->handed[2])->toBe([[0, 0, 4, 3]])
        ->and($third->changed)->toBe([[0, 0, 8, 6]]);
});

it('hands a keeping middleware the whole frame on every draw of a pipeline with a writer', function (): void {
    fakeMiddleware(FirstFakeMiddleware::class, 'w', writes: true);
    fakeMiddleware(SecondFakeMiddleware::class, 'k', stage: MiddlewareStage::CONVERSION, handle: keeper($this->own, $this->handed), keeps: true);
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class, SecondFakeMiddleware::class]);
    $frame = new FakeFrame();

    $pipeline->draw(keptRequest($frame, FrameHolds::NOTHING));
    $second = $pipeline->draw(keptRequest($frame));

    expect($this->handed)->toBe([[[0, 0, 4, 3]], [[0, 0, 4, 3]]])
        ->and($second->changed)->toBe([[0, 0, 8, 6]]);
});

it('still answers the whole frame for a middleware that does not keep and answers with a frame of its own', function (): void {
    fakeMiddleware(FirstFakeMiddleware::class, 'c', handle: keeper($this->own, $this->handed));
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);
    $frame = new FakeFrame();

    $pipeline->draw(keptRequest($frame, FrameHolds::NOTHING));
    $second = $pipeline->draw(keptRequest($frame));

    expect($this->handed[1])->toBe([[1, 1, 1, 1]])
        ->and($second->changed)->toBe([[0, 0, 8, 6]]);
});

it('asks a middleware whether it keeps once, when it joins', function (): void {
    $middleware = fakeMiddleware(FirstFakeMiddleware::class, 'k', handle: keeper($this->own, $this->handed), keeps: true);
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);
    $asked = $middleware->askedKeeps;

    $pipeline->draw(keptRequest(new FakeFrame()));
    $pipeline->draw(keptRequest(new FakeFrame()));

    expect($asked)->toBe(1)
        ->and($middleware->askedKeeps)->toBe(1);
});

it('hands a throw from keeps() to whoever built the pipeline, and add() leaves the pipeline as it was', function (): void {
    fakeMiddleware(FirstFakeMiddleware::class, 'a', refusesToSayItKeeps: $refusal = new LogicException('no answer'));
    $pipeline = kernel()->pipeline('fake');

    expect(fn () => kernel()->pipeline('fake', [FirstFakeMiddleware::class]))->toThrow($refusal)
        ->and(fn () => $pipeline->add(FirstFakeMiddleware::class))->toThrow($refusal);

    $pipeline->draw(keptRequest(new FakeFrame()));
    expect(FakeMiddleware::$trace)->toBe([]);
});

it('lets a keeping middleware that passes a vouched response through keep the driver\'s regions', function (): void {
    fakeMiddleware(FirstFakeMiddleware::class, 'k', keeps: true, handle: function (FrameRequest $request, Closure $next): FrameResponse {
        $response = $next($request);
        $this->handed[] = $response->changed;

        return $response;
    });
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);
    $frame = new FakeFrame();

    $pipeline->draw(keptRequest($frame, FrameHolds::NOTHING));
    $second = $pipeline->draw(keptRequest($frame));

    expect($this->handed[1])->toBe([[1, 1, 1, 1]])
        ->and($second->frame)->toBe($frame)
        ->and($second->changed)->toBe([[1, 1, 1, 1]]);
});

it('drops as the kernel\'s own a frame that throws when asked its size before a keeping middleware\'s work, and leaves the middleware on', function (): void {
    fakeMiddleware(FirstFakeMiddleware::class, 'k', handle: keeper($this->own, $this->handed), keeps: true);
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);

    $dropped = $pipeline->draw(keptRequest(new FakeFrame(broken: true), FrameHolds::NOTHING));
    $pipeline->draw(keptRequest(new FakeFrame(), FrameHolds::NOTHING));

    expect($dropped->outcome)->toBe(FrameOutcome::DROPPED)
        ->and($this->handler->messages())->toBe(['The drawing kernel: This frame is broken.'])
        ->and($this->handed)->toBe([[[0, 0, 4, 3]]]);
});

it('drops as the kernel\'s own a frame of a keeping middleware that throws when asked its size after it answers, and leaves the middleware on', function (): void {
    $calls = 0;
    fakeMiddleware(FirstFakeMiddleware::class, 'k', keeps: true, handle: function (FrameRequest $request, Closure $next) use (&$calls): FrameResponse {
        $response = $next($request);
        $this->handed[] = $response->changed;

        return new FrameResponse(++$calls === 1 ? new FakeFrame(broken: true) : $this->own, $response->outcome, $response->changed, []);
    });
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);

    $dropped = $pipeline->draw(keptRequest(new FakeFrame(), FrameHolds::NOTHING));
    $next = $pipeline->draw(keptRequest(new FakeFrame(), FrameHolds::NOTHING));

    expect($dropped->outcome)->toBe(FrameOutcome::DROPPED)
        ->and($this->handler->messages())->toBe(['The drawing kernel: This frame is broken.'])
        ->and($this->handed)->toHaveCount(2)
        ->and($next->changed)->toBe([[0, 0, 8, 6]]);
});
