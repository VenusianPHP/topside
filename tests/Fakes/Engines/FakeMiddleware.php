<?php

namespace Venusian\Topside\Tests\Fakes\Engines;

use Closure;
use Throwable;
use Surface\Engines\FrameRequest;
use Surface\Engines\FrameResponse;
use Surface\Contracts\Engines\MiddlewareStage;
use Surface\Contracts\Engines\DrawingMiddleware;

/**
 * A middleware that draws nothing. It writes "{label}>" to the trace before the drawing and "{label}<" after, unless
 * $handle does its work instead. It counts the questions it is asked; $refuses is thrown from stage(), and
 * $refusesToSayItWrites from writes(). It counts apart how often it is asked whether it keeps; $refusesToSayItKeeps is
 * thrown from keeps().
 */
class FakeMiddleware implements DrawingMiddleware
{
    /** @var list<string> */
    public static array $trace = [];

    /** How many times stage(), takes(), gives() and writes() were called. */
    public int $asked = 0;

    /** How many times keeps() was called. */
    public int $askedKeeps = 0;

    /**
     * @param list<class-string> $takes
     * @param list<class-string> $gives
     * @param Closure(FrameRequest, Closure, self): FrameResponse|null $handle
     */
    public function __construct(
        public string $label = 'fake',
        public MiddlewareStage $stage = MiddlewareStage::EFFECT,
        public array $takes = [FakeFrame::class],
        public array $gives = [],
        public ?Closure $handle = null,
        public ?Throwable $refuses = null,
        public bool $writes = false,
        public ?Throwable $refusesToSayItWrites = null,
        public bool $keeps = false,
        public ?Throwable $refusesToSayItKeeps = null,
    ) {}

    public function stage(): MiddlewareStage
    {
        $this->asked++;
        if (! is_null($this->refuses)) {
            throw $this->refuses;
        }

        return $this->stage;
    }

    public function takes(): array
    {
        $this->asked++;

        return $this->takes;
    }

    public function gives(): array
    {
        $this->asked++;

        return $this->gives;
    }

    public function writes(): bool
    {
        $this->asked++;
        if (! is_null($this->refusesToSayItWrites)) {
            throw $this->refusesToSayItWrites;
        }

        return $this->writes;
    }

    public function keeps(): bool
    {
        $this->askedKeeps++;
        if (! is_null($this->refusesToSayItKeeps)) {
            throw $this->refusesToSayItKeeps;
        }

        return $this->keeps;
    }

    public function handle(FrameRequest $request, Closure $next): FrameResponse
    {
        if (! is_null($this->handle)) {
            return ($this->handle)($request, $next, $this);
        }

        self::$trace[] = "{$this->label}>";
        $response = $next($request);
        self::$trace[] = "{$this->label}<";

        return $response;
    }
}
