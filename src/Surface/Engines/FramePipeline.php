<?php

namespace Surface\Engines;

use Closure;
use WeakMap;
use stdClass;
use Throwable;
use Voyager\Pipeline\Pipeline;
use Surface\Contracts\Engines\Frame;
use Surface\Contracts\Engines\Engine;
use Surface\Contracts\Engines\FrameHolds;
use Voyager\Contracts\Core\FrameworkCore;
use Surface\Contracts\Engines\FrameOutcome;
use Voyager\Contracts\Debug\ExceptionHandler;
use Surface\Contracts\Engines\EngineException;
use Surface\Contracts\Engines\MiddlewareStage;
use Surface\Contracts\Engines\DrawingMiddleware;
use Surface\Contracts\Engines\Mail\DrawingMiddlewareFailed;

/**
 * One place frames go: its engine and the middleware a frame passes through on the way to it and back.
 *
 * While a frame is drawn nothing of a middleware is called but handle(), and nothing leaves draw() but a response.
 * Whatever throws is recorded, reported and ends in a dropped frame; a middleware that threw first is switched off in
 * this pipeline alone. A driver is told a frame holds its last draw only when the kernel's mark for that frame vouches
 * for it.
 */
class FramePipeline
{
    /**
     * Each middleware with the name it was added under and its stage, takes(), gives() and writes(), read when it
     * joined; in the order added.
     *
     * @var list<array{string, DrawingMiddleware, MiddlewareStage, list<class-string>, list<class-string>, bool}>
     */
    protected array $middleware = [];

    /** @var list<array{string, DrawingMiddleware, MiddlewareStage, list<class-string>, list<class-string>, bool}> outermost first */
    protected array $ordered = [];

    /**
     * @param Closure(string): class-string<DrawingMiddleware> $resolve the kernel's names
     * @param WeakMap<Frame, array{object, bool}> $marks the kernel's: for each frame, the draw that touched it last and
     *     whether it holds its last draw
     * @param list<string> $middleware aliases or class names, in the order of their sources
     *
     * @throws EngineException When a middleware is refused.
     * @throws Throwable What a middleware's stage(), takes(), gives() or writes() threw.
     */
    public function __construct(
        protected readonly FrameworkCore $app,
        protected readonly Engine $engine,
        protected readonly Closure $resolve,
        protected readonly WeakMap $marks,
        array $middleware = [],
    ) {
        foreach ($middleware as $name) {
            $this->middleware[] = $this->make($name);
        }
        $this->order();

        $stuck = $this->stuck();
        if ($stuck !== []) {
            throw EngineException::cannotWork(...$stuck[0][0]);
        }
    }

    /**
     * Draws $request through the middleware to the engine and back.
     *
     * The draw is judged on the middleware switched on as it begins. Every frame it touches loses its mark and takes
     * this draw's stamp: the frame asked for, the frame the driver is handed and, with a writer among the middleware,
     * every frame that crosses one. When it ends, each of them is left without the mark, unless it still carries this
     * draw's stamp and the mark goes on or is put back.
     */
    public function draw(FrameRequest $request): FrameResponse
    {
        $failure = null;
        $answer = null;
        $reached = null;
        $stamp = new stdClass();
        $touched = new WeakMap();
        $writer = in_array(true, array_column($this->ordered, 5), true);
        $had = isset($this->marks[$request->frame]) && $this->marks[$request->frame][1];

        $touch = function (Frame $frame) use ($stamp, $touched): void {
            $this->marks[$frame] = [$stamp, false];
            $touched[$frame] = true;
        };
        $cross = $writer ? $touch : static function (Frame $frame): void {};
        $touch($request->frame);

        $pipes = [];
        foreach ($this->ordered as $entry) {
            $pipes[] = function (FrameRequest $passed, Closure $next) use ($entry, $cross, &$failure): FrameResponse {
                return $this->pass($entry, $passed, $next, $cross, $failure);
            };
        }

        try {
            $response = (new Pipeline($this->app))
                ->send($request)
                ->through($pipes)
                ->then(function (FrameRequest $passed) use ($request, $had, $stamp, $writer, $touch, &$reached, &$failure): FrameResponse {
                    $told = $this->told($request, $passed, $had, $stamp, $writer);
                    $touch($passed->frame);
                    $reached = $passed;

                    return $this->execute($told, $failure);
                });

            if (is_null($failure)) {
                $answer = $this->accepted($request, $response);
            }
        } catch (Throwable $thrown) {
            if (is_null($failure)) {
                $failure = $thrown;
                $this->report("The drawing kernel: {$thrown->getMessage()}", $thrown);
            }
        }

        $answer ??= new FrameResponse($request->frame, FrameOutcome::DROPPED, [], []);
        $this->settle($touched, $stamp, $this->kept($request, $answer, $reached, $had, $writer, $failure));

        return $answer;
    }

    /**
     * Runs $middleware too, from the next frame.
     *
     * @throws EngineException When it is not a DrawingMiddleware, or can never work in this pipeline.
     * @throws Throwable What its stage(), takes(), gives() or writes() threw.
     */
    public function add(string $middleware): void
    {
        $entry = $this->make($middleware);
        $this->change(function () use ($entry): void {
            $this->middleware[] = $entry;
        });
    }

    /**
     * Stops running the middleware of exactly the class $middleware names, by its alias or class, from the next frame.
     *
     * @throws EngineException When it is not a DrawingMiddleware, or the removal stops one that worked from working.
     */
    public function remove(string $middleware): void
    {
        $class = ($this->resolve)($middleware);
        $this->change(function () use ($class): void {
            $this->middleware = array_values(array_filter(
                $this->middleware,
                static fn (array $entry): bool => $entry[1]::class !== $class,
            ));
        });
    }

    /**
     * The middleware named $name, with what it answers about itself.
     *
     * @return array{string, DrawingMiddleware, MiddlewareStage, list<class-string>, list<class-string>, bool}
     *
     * @throws EngineException When $name is not a DrawingMiddleware.
     * @throws Throwable What its stage(), takes(), gives() or writes() threw.
     */
    protected function make(string $name): array
    {
        $middleware = $this->app->make(($this->resolve)($name));

        return [$name, $middleware, $middleware->stage(), $middleware->takes(), $middleware->gives(), $middleware->writes()];
    }

    /**
     * Works out the middleware outermost first: by stage, and inside one stage in the order added.
     */
    protected function order(): void
    {
        $ranks = array_flip(array_map(static fn (MiddlewareStage $stage): string => $stage->name, MiddlewareStage::cases()));
        $ordered = $this->middleware;
        usort($ordered, static fn (array $a, array $b): int => $ranks[$a[2]->name] <=> $ranks[$b[2]->name]);

        $this->ordered = $ordered;
    }

    /**
     * Follows the forms from the engine outward. The forms that can reach a middleware are those that reached the
     * one inside it and what that one gives.
     *
     * @return list<array{array{string, list<class-string>, list<class-string>}, DrawingMiddleware}> each middleware
     *     that takes none of the forms that can reach it, innermost first: its name, what it takes and what can reach
     *     it, and the middleware
     */
    protected function stuck(): array
    {
        $stuck = [];
        $forms = $this->engine->gives();
        foreach (array_reverse($this->ordered) as [$name, $middleware, , $takes, $gives]) {
            if (array_intersect($takes, $forms) === []) {
                $stuck[] = [[$name, $takes, $forms], $middleware];
            }
            $forms = array_values(array_unique([...$forms, ...$gives]));
        }

        return $stuck;
    }

    /**
     * Makes $change to the middleware, judged by what it changes: it is refused when it leaves a middleware unable to
     * work that could work before it, the one it adds included. One that could not work before blocks nothing. A
     * refused change leaves the pipeline as it was, order included. An addition only adds forms, so the one it adds
     * is the only one it can leave unable to work.
     *
     * @param Closure(): void $change
     *
     * @throws EngineException Naming the first middleware the change would leave unable to work.
     */
    protected function change(Closure $change): void
    {
        $before = array_column($this->stuck(), 1);
        [$kept, $ordered] = [$this->middleware, $this->ordered];

        $change();
        $this->order();

        $broken = array_values(array_filter(
            $this->stuck(),
            static fn (array $stuck): bool => ! in_array($stuck[1], $before, true),
        ));
        if ($broken === []) {
            return;
        }

        [$this->middleware, $this->ordered] = [$kept, $ordered];
        throw EngineException::cannotWork(...$broken[0][0]);
    }

    /**
     * One middleware's turn. A throw is recorded here, where it happened, and goes on outward; once one is recorded for
     * the frame, another changes nothing. $cross is handed each frame that crosses it, both ways.
     *
     * @param array{string, DrawingMiddleware, MiddlewareStage, list<class-string>, list<class-string>, bool} $entry
     * @param Closure(FrameRequest): FrameResponse $next
     * @param Closure(Frame): void $cross
     *
     * @throws Throwable What the middleware or anything inside it threw.
     */
    protected function pass(array $entry, FrameRequest $request, Closure $next, Closure $cross, ?Throwable &$failure): FrameResponse
    {
        [$name, $middleware] = $entry;
        $called = false;
        $once = static function (FrameRequest $passed) use ($next, $name, $cross, &$called): FrameResponse {
            if ($called) {
                throw EngineException::nextCalledTwice($name);
            }
            $called = true;
            $cross($passed->frame);
            $response = $next($passed);
            $cross($response->frame);

            return $response;
        };

        try {
            $response = $this->replaced($request, $middleware->handle($request, $once));
            $cross($response->frame);

            return $response;
        } catch (Throwable $thrown) {
            if (is_null($failure)) {
                $failure = $thrown;
                $this->switchOff($entry, $thrown);
            }
            throw $thrown;
        }
    }

    /**
     * The request as the driver is told it: it holds its last draw only when the asker said so and the request still
     * says so, the driver is handed the frame asked for, that frame had the mark as the draw began and still carries
     * this draw's stamp, and no middleware of the draw writes. Otherwise it holds nothing.
     */
    protected function told(FrameRequest $request, FrameRequest $passed, bool $had, object $stamp, bool $writer): FrameRequest
    {
        if ($passed->holds !== FrameHolds::LAST_DRAW) {
            return $passed;
        }

        $vouched = $request->holds === FrameHolds::LAST_DRAW
            && $passed->frame === $request->frame
            && $had
            && $this->marks[$request->frame][0] === $stamp
            && ! $writer;

        return $vouched ? $passed : $passed->withNothing();
    }

    /**
     * The frame a draw leaves with the mark, if any. It goes on the frame asked for when the driver was handed it,
     * not over a backdrop, the answer is drawn and no middleware writes. It is put back on that frame when it had the
     * mark, no driver was reached, no middleware writes and nothing threw.
     */
    protected function kept(FrameRequest $request, FrameResponse $answer, ?FrameRequest $reached, bool $had, bool $writer, ?Throwable $failure): ?Frame
    {
        if ($writer) {
            return null;
        }
        if (is_null($reached)) {
            return $had && is_null($failure) ? $request->frame : null;
        }

        $drawn = $reached->frame === $request->frame
            && $reached->holds !== FrameHolds::BACKDROP
            && $answer->outcome === FrameOutcome::DRAWN;

        return $drawn ? $request->frame : null;
    }

    /**
     * Leaves each frame the draw touched without the mark, but for $kept while it still carries this draw's stamp. A
     * frame another draw touched since keeps that draw's stamp.
     *
     * @param WeakMap<Frame, true> $touched
     */
    protected function settle(WeakMap $touched, object $stamp, ?Frame $kept): void
    {
        foreach ($touched as $frame => $true) {
            [$last] = $this->marks[$frame];
            $this->marks[$frame] = [$last, $last === $stamp && $frame === $kept];
        }
    }

    /**
     * The driver's turn. It is not switched off when it throws: there is no other to draw with.
     *
     * @throws Throwable What the driver threw.
     */
    protected function execute(FrameRequest $request, ?Throwable &$failure): FrameResponse
    {
        try {
            return $this->replaced($request, $this->engine->execute($request));
        } catch (Throwable $thrown) {
            $failure = $thrown;
            $this->report("The drawing driver: {$thrown->getMessage()}", $thrown);
            throw $thrown;
        }
    }

    /**
     * A frame that came back in place of the one sent in is wholly changed.
     */
    protected function replaced(FrameRequest $request, FrameResponse $response): FrameResponse
    {
        if ($response->frame === $request->frame) {
            return $response;
        }

        [$width, $height] = $response->frame->size();

        return new FrameResponse($response->frame, $response->outcome, [[0, 0, $width, $height]], $response->missed);
    }

    /**
     * The request is answered in the first form it accepts that the frame gives. A frame in none of them is dropped;
     * so is pixel memory, when that is the form, in none of the layouts asked for. Nothing failed, so the rest of the
     * response stands. When any form will do, the frame is asked nothing; it is asked for its memory only when layouts
     * are asked for and pixel memory is the form.
     */
    protected function accepted(FrameRequest $request, FrameResponse $response): FrameResponse
    {
        if ($request->accepts === []) {
            return $response;
        }

        $gives = $response->frame->gives();
        $form = array_values(array_intersect($request->accepts, $gives))[0] ?? null;
        if (is_null($form)) {
            $this->report(EngineException::notAccepted($gives, $request->accepts)->getMessage());

            return new FrameResponse($response->frame, FrameOutcome::DROPPED, $response->changed, $response->missed);
        }

        if ($form !== PixelMemory::class || $request->layouts === []) {
            return $response;
        }

        $memory = $response->frame->give(PixelMemory::class);
        if (! $memory instanceof PixelMemory) {
            throw EngineException::notPixelMemory($memory);
        }
        if (in_array($memory->layout, $request->layouts, true)) {
            return $response;
        }

        $this->report(EngineException::layoutNotAccepted($memory->layout, $request->layouts)->getMessage());

        return new FrameResponse($response->frame, FrameOutcome::DROPPED, $response->changed, $response->missed);
    }

    /**
     * Switches off the middleware that threw, reports its throw, and sends the mail. A listener that throws is
     * reported on its own and goes no further.
     *
     * @param array{string, DrawingMiddleware, MiddlewareStage, list<class-string>, list<class-string>, bool} $entry
     */
    protected function switchOff(array $entry, Throwable $thrown): void
    {
        $this->middleware = array_values(array_filter(
            $this->middleware,
            static fn (array $kept): bool => $kept[1] !== $entry[1],
        ));
        $this->order();

        [$name] = $entry;
        $this->report("Drawing middleware '{$name}' is switched off: {$thrown->getMessage()}", $thrown);

        try {
            signal(new DrawingMiddlewareFailed($name));
        } catch (Throwable $listener) {
            $this->report("A listener of DrawingMiddlewareFailed for '{$name}' threw: {$listener->getMessage()}", $listener);
        }
    }

    /**
     * Through the application's exception handler.
     */
    protected function report(string $message, ?Throwable $failure = null): void
    {
        try {
            if ($this->app->isBound(ExceptionHandler::class)) {
                $this->app->make(ExceptionHandler::class)->report(new EngineException($message, 0, $failure));

                return;
            }
        } catch (Throwable) {
            // A handler that fails must not end what a failed frame may not.
        }

        error_log($message);
    }
}
