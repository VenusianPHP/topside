<?php

declare(strict_types=1);

use Surface\Engines\Gfx;
use Surface\Engines\PixelMemory;
use Surface\Engines\FrameRequest;
use Surface\Engines\DrawingKernel;
use Surface\Engines\FramePipeline;
use Surface\Engines\FrameResponse;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Contracts\Engines\Frame;
use Surface\Contracts\Engines\FrameHolds;
use Surface\Contracts\Engines\Capability;
use Surface\Contracts\Engines\FrameOutcome;
use Voyager\Contracts\Debug\ExceptionHandler;
use Surface\Contracts\Engines\EngineException;
use Surface\Contracts\Engines\MiddlewareStage;
use Venusian\Topside\Tests\Fakes\Engines\FakeFrame;
use Venusian\Topside\Tests\Fakes\Engines\FakeEngine;
use Surface\Contracts\Engines\Mail\CapabilityMissing;
use Venusian\Topside\Tests\Fakes\FakeExceptionHandler;
use Venusian\Topside\Tests\Fakes\Engines\FakeMiddleware;
use Surface\Contracts\Engines\Mail\DrawingMiddlewareFailed;
use Venusian\Topside\Tests\Fakes\Engines\FirstFakeMiddleware;
use Venusian\Topside\Tests\Fakes\Engines\ThirdFakeMiddleware;
use Venusian\Topside\Tests\Fakes\Engines\SecondFakeMiddleware;
use Venusian\Topside\Tests\Fakes\Engines\FourthFakeMiddleware;

beforeEach(function (): void {
    FakeMiddleware::$trace = [];
    FakeEngine::$installed = true;

    $this->handler = new FakeExceptionHandler();
    app()->registerInstance(ExceptionHandler::class, $this->handler);

    $this->failed = [];
    app('signals')->listen(DrawingMiddlewareFailed::class, function (DrawingMiddlewareFailed $mail): void {
        $this->failed[] = $mail;
    });
});

/*
|--------------------------------------------------------------------------
| The kernel
|--------------------------------------------------------------------------
*/

it('is registered as engines.kernel, once', function (): void {
    expect(app('engines.kernel'))->toBeInstanceOf(DrawingKernel::class)
        ->and(app(DrawingKernel::class))->toBe(app('engines.kernel'));
});

it('makes a pipeline to the engine named, through Gfx', function (): void {
    $engine = fakeEngine();

    $response = Gfx::pipeline('fake')->draw($request = frameRequest());

    expect($engine->executed)->toBe(1)
        ->and($response->frame)->toBe($request->frame);
});

it('draws with no middleware in one call of execute()', function (): void {
    $answer = null;
    $engine = fakeEngine(new FakeEngine(execute: function (FrameRequest $request) use (&$answer): FrameResponse {
        return $answer = new FrameResponse($request->frame, FrameOutcome::DRAWN, [[1, 1, 2, 2]], []);
    }));

    $response = kernel()->pipeline('fake')->draw(frameRequest());

    expect($engine->executed)->toBe(1)
        ->and($response)->toBe($answer);
});

/*
|--------------------------------------------------------------------------
| Rule: only a DrawingMiddleware runs
|--------------------------------------------------------------------------
*/

it('refuses to alias a class that is not a drawing middleware', function (): void {
    expect(fn () => kernel()->alias('plain', stdClass::class))
        ->toThrow(EngineException::class, "'stdClass' is neither a drawing middleware alias nor a class that implements DrawingMiddleware.");
});

it('refuses to push, make a pipeline with, add or remove what is neither an alias nor a drawing middleware', function (): void {
    fakeEngine();
    $pipeline = kernel()->pipeline('fake');

    expect(fn () => kernel()->push('nothing'))->toThrow(EngineException::class, "'nothing' is neither")
        ->and(fn () => kernel()->push(stdClass::class))->toThrow(EngineException::class, "'stdClass' is neither")
        ->and(fn () => kernel()->pipeline('fake', ['nothing']))->toThrow(EngineException::class, "'nothing' is neither")
        ->and(fn () => $pipeline->add('nothing'))->toThrow(EngineException::class, "'nothing' is neither")
        ->and(fn () => $pipeline->remove(stdClass::class))->toThrow(EngineException::class, "'stdClass' is neither");
});

it('runs a middleware by its alias or its class name, made through the container', function (): void {
    fakeEngine();
    fakeMiddleware(FirstFakeMiddleware::class, 'a');
    fakeMiddleware(SecondFakeMiddleware::class, 'b');
    kernel()->alias('first', FirstFakeMiddleware::class);

    kernel()->pipeline('fake', ['first', SecondFakeMiddleware::class])->draw(frameRequest());

    expect(FakeMiddleware::$trace)->toBe(['a>', 'b>', 'b<', 'a<']);
});

it('removes a middleware by its alias or its class name', function (): void {
    fakeEngine();
    fakeMiddleware(FirstFakeMiddleware::class, 'a');
    fakeMiddleware(SecondFakeMiddleware::class, 'b');
    kernel()->alias('first', FirstFakeMiddleware::class);
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class, SecondFakeMiddleware::class]);

    $pipeline->remove('first');
    $pipeline->draw(frameRequest());
    $pipeline->remove(SecondFakeMiddleware::class);
    $pipeline->draw(frameRequest());

    expect(FakeMiddleware::$trace)->toBe(['b>', 'b<']);
});

it('removes only the middleware of exactly that class, and leaves a subclass in place', function (): void {
    fakeEngine();
    fakeMiddleware(FakeMiddleware::class, 'base');
    fakeMiddleware(FirstFakeMiddleware::class, 'subclass');
    kernel()->alias('base', FakeMiddleware::class);
    $pipeline = kernel()->pipeline('fake', ['base', FirstFakeMiddleware::class]);

    $pipeline->remove(FakeMiddleware::class);
    $pipeline->draw(frameRequest());

    expect(FakeMiddleware::$trace)->toBe(['subclass>', 'subclass<']);
});

it('refuses a removal that would leave a middleware that can never work, and keeps the pipeline as it was', function (): void {
    fakeEngine(new FakeEngine([FakeFrame::class]));
    fakeMiddleware(FirstFakeMiddleware::class, 'effect', MiddlewareStage::EFFECT, gives: [stdClass::class]);
    fakeMiddleware(SecondFakeMiddleware::class, 'conversion', MiddlewareStage::CONVERSION, takes: [stdClass::class]);
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class, SecondFakeMiddleware::class]);

    expect(fn () => $pipeline->remove(FirstFakeMiddleware::class))->toThrow(
        EngineException::class,
        "Drawing middleware '".SecondFakeMiddleware::class."' can never work here. It takes: stdClass. What can reach it: ".FakeFrame::class.'.',
    );

    $pipeline->draw(frameRequest());
    expect(FakeMiddleware::$trace)->toBe(['conversion>', 'effect>', 'effect<', 'conversion<']);
});

it('removes a middleware when what is left can still work', function (): void {
    fakeEngine(new FakeEngine([FakeFrame::class]));
    fakeMiddleware(FirstFakeMiddleware::class, 'effect', MiddlewareStage::EFFECT, gives: [stdClass::class]);
    fakeMiddleware(SecondFakeMiddleware::class, 'conversion', MiddlewareStage::CONVERSION, takes: [stdClass::class, FakeFrame::class]);
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class, SecondFakeMiddleware::class]);

    $pipeline->remove(FirstFakeMiddleware::class);
    $pipeline->draw(frameRequest());

    expect(FakeMiddleware::$trace)->toBe(['conversion>', 'conversion<']);
});

/**
 * A pipeline after a switch-off: the effect that gave stdClass threw, so the two conversions that take only stdClass
 * can no longer work. The background takes the driver's form.
 */
function brokenBySwitchOff(): FramePipeline
{
    fakeEngine(new FakeEngine([FakeFrame::class]));
    fakeMiddleware(FirstFakeMiddleware::class, 'effect', MiddlewareStage::EFFECT, gives: [stdClass::class], handle: throwsBefore('effect broke'));
    fakeMiddleware(SecondFakeMiddleware::class, 'outer', MiddlewareStage::CONVERSION, takes: [stdClass::class]);
    fakeMiddleware(ThirdFakeMiddleware::class, 'inner', MiddlewareStage::CONVERSION, takes: [stdClass::class]);
    fakeMiddleware(FourthFakeMiddleware::class, 'background', MiddlewareStage::BACKGROUND);
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class, SecondFakeMiddleware::class, ThirdFakeMiddleware::class, FourthFakeMiddleware::class]);
    $pipeline->draw(frameRequest());
    FakeMiddleware::$trace = [];

    return $pipeline;
}

it('removes one of two middleware a switch-off left unable to work', function (): void {
    $pipeline = brokenBySwitchOff();

    $pipeline->remove(SecondFakeMiddleware::class);
    $pipeline->draw(frameRequest());

    expect(FakeMiddleware::$trace)->toBe(['inner>', 'background>', 'background<', 'inner<']);
});

it('removes the other of two middleware a switch-off left unable to work', function (): void {
    $pipeline = brokenBySwitchOff();

    $pipeline->remove(ThirdFakeMiddleware::class);
    $pipeline->draw(frameRequest());

    expect(FakeMiddleware::$trace)->toBe(['outer>', 'background>', 'background<', 'outer<']);
});

it('removes a middleware unrelated to those a switch-off left unable to work', function (): void {
    $pipeline = brokenBySwitchOff();

    $pipeline->remove(FourthFakeMiddleware::class);
    $pipeline->draw(frameRequest());

    expect(FakeMiddleware::$trace)->toBe(['outer>', 'inner>', 'inner<', 'outer<']);
});

it('adds a workable middleware beside those a switch-off left unable to work', function (): void {
    $pipeline = brokenBySwitchOff();
    fakeMiddleware(FakeMiddleware::class, 'added', MiddlewareStage::BACKGROUND);

    $pipeline->add(FakeMiddleware::class);
    $pipeline->draw(frameRequest());

    expect(FakeMiddleware::$trace)->toBe(['outer>', 'inner>', 'background>', 'added>', 'added<', 'background<', 'inner<', 'outer<']);
});

it('still refuses to add a middleware that could never work, after a switch-off', function (): void {
    $pipeline = brokenBySwitchOff();
    fakeMiddleware(FakeMiddleware::class, 'added', takes: [ArrayObject::class]);

    expect(fn () => $pipeline->add(FakeMiddleware::class))
        ->toThrow(EngineException::class, "Drawing middleware '".FakeMiddleware::class."' can never work here. It takes: ArrayObject.");
});

it('still refuses a removal that breaks a middleware that worked, names it, and keeps the same middleware in the same order', function (): void {
    fakeEngine(new FakeEngine([FakeFrame::class]));
    fakeMiddleware(FirstFakeMiddleware::class, 'effect', MiddlewareStage::EFFECT, gives: [stdClass::class]);
    fakeMiddleware(SecondFakeMiddleware::class, 'outer', MiddlewareStage::CONVERSION, takes: [stdClass::class]);
    fakeMiddleware(ThirdFakeMiddleware::class, 'inner', MiddlewareStage::CONVERSION, takes: [stdClass::class]);
    fakeMiddleware(FourthFakeMiddleware::class, 'background', MiddlewareStage::BACKGROUND);
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class, SecondFakeMiddleware::class, ThirdFakeMiddleware::class, FourthFakeMiddleware::class]);

    expect(fn () => $pipeline->remove(FirstFakeMiddleware::class))
        ->toThrow(EngineException::class, "Drawing middleware '".ThirdFakeMiddleware::class."' can never work here. It takes: stdClass. What can reach it: ".FakeFrame::class.'.');

    $pipeline->draw(frameRequest());
    expect(FakeMiddleware::$trace)->toBe(['outer>', 'inner>', 'effect>', 'background>', 'background<', 'effect<', 'inner<', 'outer<']);
});

it('reads stage(), takes(), gives() and writes() when a middleware joins, and never while drawing', function (): void {
    fakeEngine();
    $first = fakeMiddleware(FirstFakeMiddleware::class, 'a');
    $second = fakeMiddleware(SecondFakeMiddleware::class, 'b');
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class, SecondFakeMiddleware::class]);
    $asked = [$first->asked, $second->asked];

    $pipeline->draw(frameRequest());
    $pipeline->draw(frameRequest());

    expect([$first->asked, $second->asked])->toBe($asked)
        ->and($asked)->toBe([4, 4]);
});

it('hands the author a stage() that throws when a middleware joins, as it was thrown', function (): void {
    fakeEngine();
    fakeMiddleware(FirstFakeMiddleware::class, 'a');
    fakeMiddleware(SecondFakeMiddleware::class, 'b', refuses: $refusal = new LogicException('no stage'));
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);

    expect(fn () => kernel()->pipeline('fake', [FirstFakeMiddleware::class, SecondFakeMiddleware::class]))->toThrow(LogicException::class, 'no stage');

    try {
        $pipeline->add(SecondFakeMiddleware::class);
    } catch (LogicException $thrown) {
    }
    $pipeline->draw(frameRequest());

    expect($thrown)->toBe($refusal)
        ->and(FakeMiddleware::$trace)->toBe(['a>', 'a<']);
});

/*
|--------------------------------------------------------------------------
| Rule: a middleware that can never work is refused
|--------------------------------------------------------------------------
*/

it('refuses a middleware that takes none of the forms that can reach it, naming both sides', function (): void {
    fakeEngine(new FakeEngine([FakeFrame::class]));
    fakeMiddleware(FirstFakeMiddleware::class, 'a', takes: [stdClass::class]);

    expect(fn () => kernel()->pipeline('fake', [FirstFakeMiddleware::class]))->toThrow(
        EngineException::class,
        "Drawing middleware '".FirstFakeMiddleware::class."' can never work here. It takes: stdClass. What can reach it: ".FakeFrame::class.'.',
    );
});

it('refuses such a middleware when it is added, and keeps the pipeline as it was', function (): void {
    fakeEngine();
    fakeMiddleware(FirstFakeMiddleware::class, 'a');
    fakeMiddleware(SecondFakeMiddleware::class, 'b', takes: [stdClass::class]);
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);

    expect(fn () => $pipeline->add(SecondFakeMiddleware::class))->toThrow(EngineException::class, 'can never work here');

    $pipeline->draw(frameRequest());
    expect(FakeMiddleware::$trace)->toBe(['a>', 'a<']);
});

it('lets a form reach a middleware when the one inside it gives that form', function (): void {
    fakeEngine(new FakeEngine([FakeFrame::class]));
    fakeMiddleware(FirstFakeMiddleware::class, 'outer', MiddlewareStage::CONVERSION, takes: [stdClass::class]);
    fakeMiddleware(SecondFakeMiddleware::class, 'inner', MiddlewareStage::EFFECT, gives: [stdClass::class]);

    kernel()->pipeline('fake', [FirstFakeMiddleware::class, SecondFakeMiddleware::class])->draw(frameRequest());

    expect(FakeMiddleware::$trace)->toBe(['outer>', 'inner>', 'inner<', 'outer<']);
});

it('lets the forms that reached the one inside go on reaching outward', function (): void {
    fakeEngine(new FakeEngine([FakeFrame::class]));
    fakeMiddleware(FirstFakeMiddleware::class, 'outer', MiddlewareStage::CONVERSION, takes: [FakeFrame::class]);
    fakeMiddleware(SecondFakeMiddleware::class, 'inner', MiddlewareStage::EFFECT, gives: [stdClass::class]);

    kernel()->pipeline('fake', [FirstFakeMiddleware::class, SecondFakeMiddleware::class])->draw(frameRequest());

    expect(FakeMiddleware::$trace)->toBe(['outer>', 'inner>', 'inner<', 'outer<']);
});

/*
|--------------------------------------------------------------------------
| Order
|--------------------------------------------------------------------------
*/

it('runs the stages outermost first on the way in', function (): void {
    fakeEngine(new FakeEngine(execute: function (FrameRequest $request): FrameResponse {
        FakeMiddleware::$trace[] = 'draw';

        return new FrameResponse($request->frame, FrameOutcome::DRAWN, [], []);
    }));
    fakeMiddleware(FirstFakeMiddleware::class, 'background', MiddlewareStage::BACKGROUND);
    fakeMiddleware(SecondFakeMiddleware::class, 'overlay', MiddlewareStage::OVERLAY);
    fakeMiddleware(ThirdFakeMiddleware::class, 'effect', MiddlewareStage::EFFECT);
    fakeMiddleware(FourthFakeMiddleware::class, 'conversion', MiddlewareStage::CONVERSION);

    kernel()->pipeline('fake', [FirstFakeMiddleware::class, SecondFakeMiddleware::class, ThirdFakeMiddleware::class, FourthFakeMiddleware::class])
        ->draw(frameRequest());

    expect(array_slice(FakeMiddleware::$trace, 0, 5))->toBe(['conversion>', 'effect>', 'overlay>', 'background>', 'draw']);
});

it('runs the stages innermost first on the way out', function (): void {
    fakeEngine();
    fakeMiddleware(FirstFakeMiddleware::class, 'background', MiddlewareStage::BACKGROUND);
    fakeMiddleware(SecondFakeMiddleware::class, 'overlay', MiddlewareStage::OVERLAY);
    fakeMiddleware(ThirdFakeMiddleware::class, 'effect', MiddlewareStage::EFFECT);
    fakeMiddleware(FourthFakeMiddleware::class, 'conversion', MiddlewareStage::CONVERSION);

    kernel()->pipeline('fake', [FirstFakeMiddleware::class, SecondFakeMiddleware::class, ThirdFakeMiddleware::class, FourthFakeMiddleware::class])
        ->draw(frameRequest());

    expect(array_slice(FakeMiddleware::$trace, 4))->toBe(['background<', 'overlay<', 'effect<', 'conversion<']);
});

it('orders one stage by source: pushed, then config, then the pipeline list, then added', function (): void {
    fakeEngine();
    fakeMiddleware(FirstFakeMiddleware::class, 'added');
    fakeMiddleware(SecondFakeMiddleware::class, 'listed');
    fakeMiddleware(ThirdFakeMiddleware::class, 'configured');
    fakeMiddleware(FourthFakeMiddleware::class, 'pushed');
    config(['engines.middleware' => [ThirdFakeMiddleware::class]]);
    kernel()->push(FourthFakeMiddleware::class);

    $pipeline = kernel()->pipeline('fake', [SecondFakeMiddleware::class]);
    $pipeline->add(FirstFakeMiddleware::class);
    $pipeline->draw(frameRequest());

    expect(array_slice(FakeMiddleware::$trace, 0, 4))->toBe(['pushed>', 'configured>', 'listed>', 'added>']);
});

it('orders pushed middleware in the order it was pushed', function (): void {
    fakeEngine();
    fakeMiddleware(FirstFakeMiddleware::class, 'a');
    fakeMiddleware(SecondFakeMiddleware::class, 'b');
    kernel()->push(SecondFakeMiddleware::class);
    kernel()->push(FirstFakeMiddleware::class);

    kernel()->pipeline('fake')->draw(frameRequest());

    expect(array_slice(FakeMiddleware::$trace, 0, 2))->toBe(['b>', 'a>']);
});

/*
|--------------------------------------------------------------------------
| Rule: the lists are drawn once
|--------------------------------------------------------------------------
*/

it('refuses a second call of $next, and the middleware that made it is one that throws', function (): void {
    $engine = fakeEngine();
    fakeMiddleware(FirstFakeMiddleware::class, 'twice', handle: function (FrameRequest $request, Closure $next): FrameResponse {
        $next($request);

        return $next($request);
    });
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);

    $response = $pipeline->draw(frameRequest());

    expect($engine->executed)->toBe(1)
        ->and($response->outcome)->toBe(FrameOutcome::DROPPED)
        ->and(mailNames($this->failed))->toBe(['DrawingMiddlewareFailed'])
        ->and($this->handler->reported[0]->getPrevious()->getMessage())
        ->toBe("Drawing middleware '".FirstFakeMiddleware::class."' called \$next a second time. The lists are drawn once.");
});

/*
|--------------------------------------------------------------------------
| Rule: a request and a response do not change under their holder
|--------------------------------------------------------------------------
*/

it('keeps a request and a response from being changed in place', function (): void {
    $request = frameRequest();
    $response = new FrameResponse(new FakeFrame(), FrameOutcome::DRAWN, [], []);

    expect(fn () => $request->holds = FrameHolds::BACKDROP)->toThrow(Error::class)
        ->and(fn () => $response->outcome = FrameOutcome::DROPPED)->toThrow(Error::class);
});

it('passes changes on as copies', function (): void {
    $under = drawList();
    $over = drawList();
    $request = new FrameRequest(new FakeFrame(), [$middle = drawList()]);
    $response = new FrameResponse(new FakeFrame(), FrameOutcome::DRAWN, [[0, 0, 1, 1]], []);
    $other = new FakeFrame();

    $changed = $request->withListUnder($under)->withListOver($over)->withBackdrop();
    $answered = $response->withFrame($other)->withChanged([[2, 2, 1, 1]]);

    expect($request->lists)->toBe([$middle])
        ->and($request->holds)->toBe(FrameHolds::NOTHING)
        ->and($changed->lists)->toBe([$under, $middle, $over])
        ->and($changed->holds)->toBe(FrameHolds::BACKDROP)
        ->and($response->frame)->not->toBe($other)
        ->and($answered->frame)->toBe($other)
        ->and($answered->changed)->toBe([[0, 0, 1, 1], [2, 2, 1, 1]]);
});

/*
|--------------------------------------------------------------------------
| Rule: a frame that was replaced is wholly changed
|--------------------------------------------------------------------------
*/

it('marks a replaced frame wholly changed, whatever the middleware answered', function (): void {
    fakeEngine();
    $replacement = new FakeFrame(width: 8, height: 6);
    fakeMiddleware(FirstFakeMiddleware::class, 'replace', handle: function (FrameRequest $request, Closure $next) use ($replacement): FrameResponse {
        return $next($request)->withFrame($replacement)->withChanged([[1, 1, 1, 1]]);
    });

    $response = kernel()->pipeline('fake', [FirstFakeMiddleware::class])->draw(frameRequest());

    expect($response->frame)->toBe($replacement)
        ->and($response->changed)->toBe([[0, 0, 8, 6]]);
});

it('leaves the changed rects of a frame that was not replaced as they came back', function (): void {
    fakeEngine(new FakeEngine(execute: fn (FrameRequest $request): FrameResponse => new FrameResponse($request->frame, FrameOutcome::DRAWN, [[1, 1, 2, 2]], [])));

    $response = kernel()->pipeline('fake')->draw(frameRequest());

    expect($response->changed)->toBe([[1, 1, 2, 2]]);
});

/*
|--------------------------------------------------------------------------
| A middleware that throws
|--------------------------------------------------------------------------
*/

it('drops the frame of a middleware that throws: the request frame, nothing changed, nothing missed', function (): void {
    fakeEngine();
    fakeMiddleware(FirstFakeMiddleware::class, 'broken', handle: throwsBefore('broken'));
    $request = frameRequest();

    $response = kernel()->pipeline('fake', [FirstFakeMiddleware::class])->draw($request);

    expect($response->outcome)->toBe(FrameOutcome::DROPPED)
        ->and($response->frame)->toBe($request->frame)
        ->and($response->changed)->toBe([])
        ->and($response->missed)->toBe([]);
});

it('sends one DrawingMiddlewareFailed naming the middleware as it was added, and reports the throw', function (): void {
    fakeEngine();
    fakeMiddleware(FirstFakeMiddleware::class, 'broken', handle: throwsBefore('it broke'));
    kernel()->alias('broken', FirstFakeMiddleware::class);

    kernel()->pipeline('fake', ['broken'])->draw(frameRequest());

    expect($this->failed)->toHaveCount(1)
        ->and($this->failed[0]->middleware)->toBe('broken')
        ->and($this->failed[0]->name())->toBe('engine.middleware.failed.broken')
        ->and($this->handler->messages())->toBe(["Drawing middleware 'broken' is switched off: it broke"])
        ->and($this->handler->reported[0]->getPrevious()->getMessage())->toBe('it broke');
});

it('skips the after-work of the middleware outside one that throws', function (): void {
    fakeEngine();
    fakeMiddleware(FirstFakeMiddleware::class, 'outer', MiddlewareStage::CONVERSION);
    fakeMiddleware(SecondFakeMiddleware::class, 'inner', MiddlewareStage::EFFECT, handle: throwsBefore('inner'));

    kernel()->pipeline('fake', [FirstFakeMiddleware::class, SecondFakeMiddleware::class])->draw(frameRequest());

    expect(FakeMiddleware::$trace)->toBe(['outer>']);
});

it('drops the frame even when a middleware outside catches the throw and answers', function (): void {
    fakeEngine();
    fakeMiddleware(FirstFakeMiddleware::class, 'outer', MiddlewareStage::CONVERSION, handle: function (FrameRequest $request, Closure $next): FrameResponse {
        try {
            return $next($request);
        } catch (RuntimeException) {
            return new FrameResponse($request->frame, FrameOutcome::DRAWN, [[0, 0, 4, 3]], []);
        }
    });
    fakeMiddleware(SecondFakeMiddleware::class, 'inner', MiddlewareStage::EFFECT, handle: throwsBefore('inner'));

    $response = kernel()->pipeline('fake', [FirstFakeMiddleware::class, SecondFakeMiddleware::class])->draw(frameRequest());

    expect($response->outcome)->toBe(FrameOutcome::DROPPED)
        ->and($response->changed)->toBe([])
        ->and(mailNames($this->failed))->toBe(['DrawingMiddlewareFailed'])
        ->and($this->failed[0]->middleware)->toBe(SecondFakeMiddleware::class);
});

it('draws the next frame without the middleware that threw', function (): void {
    $engine = fakeEngine();
    $calls = 0;
    fakeMiddleware(FirstFakeMiddleware::class, 'broken', handle: function () use (&$calls): FrameResponse {
        $calls++;
        throw new RuntimeException('broken');
    });
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);

    $pipeline->draw(frameRequest());
    $response = $pipeline->draw(frameRequest());

    expect($calls)->toBe(1)
        ->and($engine->executed)->toBe(1)
        ->and($response->outcome)->toBe(FrameOutcome::DRAWN)
        ->and($this->failed)->toHaveCount(1);
});

it('keeps the middleware that threw in another pipeline', function (): void {
    fakeEngine();
    $calls = 0;
    fakeMiddleware(FirstFakeMiddleware::class, 'broken', handle: function () use (&$calls): FrameResponse {
        $calls++;
        throw new RuntimeException('broken');
    });
    $first = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);
    $second = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);

    $first->draw(frameRequest());
    $first->draw(frameRequest());
    $second->draw(frameRequest());

    expect($calls)->toBe(2);
});

it('treats a middleware that asks its frame for a form the frame does not give as one that throws', function (): void {
    $engine = fakeEngine();
    fakeMiddleware(FirstFakeMiddleware::class, 'asks', handle: function (FrameRequest $request, Closure $next): FrameResponse {
        $request->frame->give(stdClass::class);

        return $next($request);
    });
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);

    $response = $pipeline->draw(frameRequest());
    $pipeline->draw(frameRequest());

    expect($response->outcome)->toBe(FrameOutcome::DROPPED)
        ->and($engine->executed)->toBe(1)
        ->and(mailNames($this->failed))->toBe(['DrawingMiddlewareFailed'])
        ->and($this->handler->reported)->toHaveCount(1)
        ->and($this->handler->reported[0]->getPrevious()->getMessage())
        ->toBe('This frame is not given as stdClass. It gives: '.FakeFrame::class.'.');
});

it('reports a DrawingMiddlewareFailed listener that throws on its own, and blames no other middleware', function (): void {
    app('signals')->listen(DrawingMiddlewareFailed::class, function (): void {
        throw new RuntimeException('the listener broke');
    });
    fakeEngine();
    fakeMiddleware(FirstFakeMiddleware::class, 'outer', MiddlewareStage::CONVERSION);
    fakeMiddleware(SecondFakeMiddleware::class, 'inner', MiddlewareStage::EFFECT, handle: throwsBefore('inner broke'));
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class, SecondFakeMiddleware::class]);

    $response = $pipeline->draw(frameRequest());
    $pipeline->draw(frameRequest());

    expect($response->outcome)->toBe(FrameOutcome::DROPPED)
        ->and($this->handler->messages())->toBe([
            "Drawing middleware '".SecondFakeMiddleware::class."' is switched off: inner broke",
            "A listener of DrawingMiddlewareFailed for '".SecondFakeMiddleware::class."' threw: the listener broke",
        ])
        ->and(FakeMiddleware::$trace)->toBe(['outer>', 'outer>', 'outer<']);
});

it('blames the middleware whose answered frame throws when asked its size', function (): void {
    fakeEngine();
    fakeMiddleware(FirstFakeMiddleware::class, 'outer', MiddlewareStage::CONVERSION);
    fakeMiddleware(SecondFakeMiddleware::class, 'inner', MiddlewareStage::EFFECT, handle: function (FrameRequest $request, Closure $next): FrameResponse {
        return $next($request)->withFrame(new FakeFrame(broken: true));
    });
    $request = frameRequest();

    $response = kernel()->pipeline('fake', [FirstFakeMiddleware::class, SecondFakeMiddleware::class])->draw($request);

    expect($response->outcome)->toBe(FrameOutcome::DROPPED)
        ->and($response->frame)->toBe($request->frame)
        ->and(array_map(static fn (DrawingMiddlewareFailed $m): string => $m->middleware, $this->failed))->toBe([SecondFakeMiddleware::class])
        ->and(FakeMiddleware::$trace)->toBe(['outer>']);
});

it('makes a wrapper thrown by a middleware outside change nothing after the first throw', function (): void {
    fakeEngine();
    fakeMiddleware(FirstFakeMiddleware::class, 'outer', MiddlewareStage::CONVERSION, handle: function (FrameRequest $request, Closure $next): FrameResponse {
        FakeMiddleware::$trace[] = 'outer>';
        try {
            return $next($request);
        } catch (RuntimeException $inner) {
            throw new LogicException('wrapped', 0, $inner);
        }
    });
    fakeMiddleware(SecondFakeMiddleware::class, 'inner', MiddlewareStage::EFFECT, handle: throwsBefore('inner broke'));
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class, SecondFakeMiddleware::class]);

    $response = $pipeline->draw(frameRequest());
    $next = $pipeline->draw(frameRequest());

    expect($response->outcome)->toBe(FrameOutcome::DROPPED)
        ->and($next->outcome)->toBe(FrameOutcome::DRAWN)
        ->and(FakeMiddleware::$trace)->toBe(['outer>', 'outer>'])
        ->and($this->failed)->toHaveCount(1)
        ->and($this->handler->messages())->toBe(["Drawing middleware '".SecondFakeMiddleware::class."' is switched off: inner broke"]);
});

/*
|--------------------------------------------------------------------------
| A driver that throws
|--------------------------------------------------------------------------
*/

it('drops the frame of a driver that throws: the request frame, nothing changed, nothing missed, and reports it', function (): void {
    fakeEngine(new FakeEngine(execute: throwsBefore('the driver broke')));
    $request = frameRequest();

    $response = kernel()->pipeline('fake')->draw($request);

    expect($response->outcome)->toBe(FrameOutcome::DROPPED)
        ->and($response->frame)->toBe($request->frame)
        ->and($response->changed)->toBe([])
        ->and($response->missed)->toBe([])
        ->and($this->handler->messages())->toBe(['The drawing driver: the driver broke'])
        ->and($this->failed)->toBe([]);
});

it('does not switch off a driver that threw', function (): void {
    $engine = fakeEngine(new FakeEngine(execute: throwsBefore('the driver broke')));
    $pipeline = kernel()->pipeline('fake');

    $pipeline->draw(frameRequest());
    $pipeline->draw(frameRequest());

    expect($engine->executed)->toBe(2);
});

it('skips the after-work of the middleware outside a driver that throws', function (): void {
    fakeEngine(new FakeEngine(execute: throwsBefore('the driver broke')));
    fakeMiddleware(FirstFakeMiddleware::class, 'outer');

    kernel()->pipeline('fake', [FirstFakeMiddleware::class])->draw(frameRequest());

    expect(FakeMiddleware::$trace)->toBe(['outer>'])
        ->and($this->failed)->toBe([]);
});

it('drops the frame of a driver that threw even when a middleware outside catches it and answers', function (): void {
    fakeEngine(new FakeEngine(execute: throwsBefore('the driver broke')));
    fakeMiddleware(FirstFakeMiddleware::class, 'outer', handle: function (FrameRequest $request, Closure $next): FrameResponse {
        try {
            return $next($request);
        } catch (RuntimeException) {
            return new FrameResponse($request->frame, FrameOutcome::DRAWN, [], []);
        }
    });
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);

    $response = $pipeline->draw(frameRequest());

    expect($response->outcome)->toBe(FrameOutcome::DROPPED)
        ->and($this->failed)->toBe([]);
});

it('blames the driver when the frame it answered throws when asked its size', function (): void {
    fakeEngine(new FakeEngine(execute: fn (FrameRequest $request): FrameResponse => new FrameResponse(
        new FakeFrame(broken: true),
        FrameOutcome::DRAWN,
        [],
        [],
    )));
    fakeMiddleware(FirstFakeMiddleware::class, 'outer');
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);
    $request = frameRequest();

    $response = $pipeline->draw($request);
    $pipeline->draw(frameRequest());

    expect($response->outcome)->toBe(FrameOutcome::DROPPED)
        ->and($response->frame)->toBe($request->frame)
        ->and($this->failed)->toBe([])
        ->and($this->handler->messages())->toBe(['The drawing driver: This frame is broken.', 'The drawing driver: This frame is broken.'])
        ->and(FakeMiddleware::$trace)->toBe(['outer>', 'outer>']);
});

it('finishes execute() with the frame drawn when a CapabilityMissing listener throws, and reports it once', function (): void {
    app('signals')->listen(CapabilityMissing::class, function (): void {
        throw new RuntimeException('the listener broke');
    });
    $engine = fakeEngine();
    $engine->execute = function (FrameRequest $request) use ($engine): FrameResponse {
        $engine->miss(Capability::STROKE_DASHES);

        return new FrameResponse($request->frame, FrameOutcome::DRAWN, [], [Capability::STROKE_DASHES]);
    };

    $response = kernel()->pipeline('fake')->draw(frameRequest());

    expect($response->outcome)->toBe(FrameOutcome::DRAWN)
        ->and($response->missed)->toBe([Capability::STROKE_DASHES])
        ->and($this->handler->messages())->toBe(["A listener of CapabilityMissing for engine 'fake' threw: the listener broke"]);
});

/*
|--------------------------------------------------------------------------
| Rule: the frame handed back is one that was asked for
|--------------------------------------------------------------------------
*/

/** A pipeline whose driver answers a frame that gives only FakeFrame, with a changed rect and a missed capability. */
function acceptsPipeline(Frame $answered): FramePipeline
{
    fakeEngine(new FakeEngine(execute: fn (FrameRequest $request): FrameResponse => new FrameResponse(
        $answered,
        FrameOutcome::DRAWN,
        [[1, 1, 2, 2]],
        [Capability::STROKE_DASHES],
    )));

    return kernel()->pipeline('fake');
}

it('drops a frame in none of the forms accepted', function (): void {
    $response = acceptsPipeline(new FakeFrame())->draw(frameRequest(accepts: [stdClass::class]));

    expect($response->outcome)->toBe(FrameOutcome::DROPPED);
});

it('hands back the frame that came back when it is not accepted, not the request frame', function (): void {
    $answered = new FakeFrame();
    $request = frameRequest(accepts: [stdClass::class]);

    $response = acceptsPipeline($answered)->draw($request);

    expect($response->frame)->toBe($answered)
        ->and($response->frame)->not->toBe($request->frame)
        ->and($response->changed)->toBe([[0, 0, 4, 3]]);
});

it('keeps what was missed when the frame is not accepted', function (): void {
    $response = acceptsPipeline(new FakeFrame())->draw(frameRequest(accepts: [stdClass::class]));

    expect($response->missed)->toBe([Capability::STROKE_DASHES]);
});

it('reports what the frame gives and what was accepted', function (): void {
    acceptsPipeline(new FakeFrame())->draw(frameRequest(accepts: [stdClass::class, ArrayObject::class]));

    expect($this->handler->messages())->toBe([
        'The frame is in no form that was accepted, so it is dropped. It gives: '.FakeFrame::class.'. Accepted: stdClass, ArrayObject.',
    ]);
});

it('draws the same frame when any form will do', function (): void {
    $response = acceptsPipeline(new FakeFrame())->draw(frameRequest());

    expect($response->outcome)->toBe(FrameOutcome::DRAWN)
        ->and($this->handler->reported)->toBe([]);
});

it('draws a frame in a form that was accepted', function (): void {
    $response = acceptsPipeline(new FakeFrame([stdClass::class]))->draw(frameRequest(accepts: [ArrayObject::class, stdClass::class]));

    expect($response->outcome)->toBe(FrameOutcome::DRAWN);
});

it('asks the frame nothing when any form will do, so a frame whose forms throw is drawn', function (): void {
    fakeEngine();

    $response = kernel()->pipeline('fake')->draw(frameRequest(new FakeFrame(broken: true)));

    expect($response->outcome)->toBe(FrameOutcome::DRAWN)
        ->and($this->handler->reported)->toBe([]);
});

it('drops the frame with the throw shape when its forms throw in the check of what was accepted', function (): void {
    fakeEngine();
    fakeMiddleware(FirstFakeMiddleware::class, 'outer');
    $request = frameRequest(new FakeFrame(), [stdClass::class]);
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);
    $request->frame->broken = true;

    $response = $pipeline->draw($request);

    expect($response->outcome)->toBe(FrameOutcome::DROPPED)
        ->and($response->frame)->toBe($request->frame)
        ->and($response->changed)->toBe([])
        ->and($response->missed)->toBe([])
        ->and($this->failed)->toBe([])
        ->and($this->handler->messages())->toBe(['The drawing kernel: This frame is broken.']);
});

/*
|--------------------------------------------------------------------------
| Rule: pixel memory handed back is in a format that was asked for
|--------------------------------------------------------------------------
*/

/** Pixel memory of a frame that draws nothing, in $format. */
function fakeMemory(FormatSpec $format): PixelMemory
{
    return new PixelMemory(4096, 4, 3, 16, $format, new stdClass());
}

it('refuses formats in a request that does not accept pixel memory', function (): void {
    expect(fn () => new FrameRequest(new FakeFrame(), [], [stdClass::class], [FormatSpec::bgra8Premultiplied()]))
        ->toThrow(EngineException::class, 'A request names formats only when it accepts '.PixelMemory::class.'; it accepts: stdClass.')
        ->and(fn () => new FrameRequest(new FakeFrame(), [], [], [FormatSpec::bgra8Premultiplied()]))
        ->toThrow(EngineException::class, 'A request names formats only when it accepts '.PixelMemory::class.'; it accepts: any form.');
});

it('draws pixel memory in a format that was asked for', function (): void {
    fakeEngine(new FakeEngine([PixelMemory::class]));
    $frame = new FakeFrame([PixelMemory::class], memory: fakeMemory(FormatSpec::rgba8Straight()));

    $response = kernel()->pipeline('fake')->draw(new FrameRequest($frame, [], [PixelMemory::class], [FormatSpec::bgra8Premultiplied(), FormatSpec::rgba8Straight()]));

    expect($response->outcome)->toBe(FrameOutcome::DRAWN)
        ->and($frame->given)->toBe([PixelMemory::class])
        ->and($this->handler->reported)->toBe([]);
});

it('drops pixel memory in no format that was asked for, keeps the response, and reports both', function (): void {
    fakeEngine(new FakeEngine([PixelMemory::class], execute: fn (FrameRequest $request): FrameResponse => new FrameResponse(
        $request->frame,
        FrameOutcome::DRAWN,
        [[1, 1, 2, 2]],
        [Capability::STROKE_DASHES],
    )));
    $frame = new FakeFrame([PixelMemory::class], memory: fakeMemory(FormatSpec::bgra8Premultiplied()));

    $response = kernel()->pipeline('fake')->draw(new FrameRequest($frame, [], [PixelMemory::class], [FormatSpec::rgba8Straight(), FormatSpec::rgba8Premultiplied()]));

    expect($response->outcome)->toBe(FrameOutcome::DROPPED)
        ->and($response->frame)->toBe($frame)
        ->and($response->changed)->toBe([[1, 1, 2, 2]])
        ->and($response->missed)->toBe([Capability::STROKE_DASHES])
        ->and($this->handler->messages())->toBe(['The frame\'s memory is in 32-bit rows, BGRA, premultiplied alpha, so it is dropped. Asked for: 32-bit rows, RGBA, straight alpha; 32-bit rows, RGBA, premultiplied alpha.']);
});

it('answers in a form listed before pixel memory whatever the memory\'s format', function (): void {
    fakeEngine(new FakeEngine([stdClass::class, PixelMemory::class]));
    $frame = new FakeFrame([PixelMemory::class, stdClass::class], memory: fakeMemory(FormatSpec::bgra8Premultiplied()));

    $response = kernel()->pipeline('fake')->draw(new FrameRequest($frame, [], [stdClass::class, PixelMemory::class], [FormatSpec::rgba8Straight()]));

    expect($response->outcome)->toBe(FrameOutcome::DRAWN)
        ->and($frame->given)->toBe([]);
});

it('asks the frame for no memory when no format is asked for', function (): void {
    fakeEngine(new FakeEngine([PixelMemory::class]));
    $frame = new FakeFrame([PixelMemory::class], memory: fakeMemory(FormatSpec::bgra8Premultiplied()));

    $response = kernel()->pipeline('fake')->draw(new FrameRequest($frame, [], [PixelMemory::class]));

    expect($response->outcome)->toBe(FrameOutcome::DRAWN)
        ->and($frame->given)->toBe([]);
});

it('drops the frame with the throw shape when it throws as its memory is judged', function (): void {
    fakeEngine(new FakeEngine([PixelMemory::class]));
    fakeMiddleware(FirstFakeMiddleware::class, 'outer', takes: [PixelMemory::class]);
    $frame = new FakeFrame([PixelMemory::class], refusesToGive: true);
    $pipeline = kernel()->pipeline('fake', [FirstFakeMiddleware::class]);

    $response = $pipeline->draw(new FrameRequest($frame, [], [PixelMemory::class], [FormatSpec::rgba8Straight()]));
    $pipeline->draw(frameRequest());

    expect($response->outcome)->toBe(FrameOutcome::DROPPED)
        ->and($frame->given)->toBe([PixelMemory::class])
        ->and($response->frame)->toBe($frame)
        ->and($response->changed)->toBe([])
        ->and($response->missed)->toBe([])
        ->and($this->failed)->toBe([])
        ->and($this->handler->messages())->toBe(['The drawing kernel: This frame is broken.'])
        ->and(FakeMiddleware::$trace)->toBe(['outer>', 'outer<', 'outer>', 'outer<']);
});

it('drops with the throw shape a frame that answers something other than pixel memory when asked for it', function (object $answered, string $type): void {
    fakeEngine(new FakeEngine([PixelMemory::class]));
    $frame = new FakeFrame([PixelMemory::class], memory: $answered);

    $response = kernel()->pipeline('fake')->draw(new FrameRequest($frame, [], [PixelMemory::class], [FormatSpec::rgba8Straight()]));

    expect($response->outcome)->toBe(FrameOutcome::DROPPED)
        ->and($response->frame)->toBe($frame)
        ->and($response->changed)->toBe([])
        ->and($response->missed)->toBe([])
        ->and($this->failed)->toBe([])
        ->and($this->handler->messages())->toBe(['The drawing kernel: Asked for '.PixelMemory::class.", the frame gave {$type}."]);
})->with([
    'an object with nothing' => fn (): array => [new stdClass(), 'stdClass'],
    'an object with a wanted format' => fn (): array => [(object) ['format' => FormatSpec::rgba8Straight()], 'stdClass'],
]);

it('keeps the formats asked for in every copy of a request', function (): void {
    $request = new FrameRequest(new FakeFrame(), [], [PixelMemory::class], [FormatSpec::rgba8Straight()]);

    expect($request->withListUnder(drawList())->formats)->toEqual([FormatSpec::rgba8Straight()])
        ->and($request->withListOver(drawList())->formats)->toEqual([FormatSpec::rgba8Straight()])
        ->and($request->withBackdrop()->formats)->toEqual([FormatSpec::rgba8Straight()])
        ->and($request->withNothing()->formats)->toEqual([FormatSpec::rgba8Straight()])
        ->and($request->withBackdrop()->holds)->toBe(FrameHolds::BACKDROP);
});

it('takes pixel memory in a format made alike as another object, as equal', function (): void {
    fakeEngine(new FakeEngine([PixelMemory::class]));
    $lent = FormatSpec::rgba8Premultiplied();
    $wanted = FormatSpec::rgba8Premultiplied();
    $frame = new FakeFrame([PixelMemory::class], memory: fakeMemory($lent));

    $response = kernel()->pipeline('fake')->draw(new FrameRequest($frame, [], [PixelMemory::class], [$wanted]));

    expect($lent)->not->toBe($wanted)
        ->and($response->outcome)->toBe(FrameOutcome::DRAWN)
        ->and($this->handler->reported)->toBe([]);
});
