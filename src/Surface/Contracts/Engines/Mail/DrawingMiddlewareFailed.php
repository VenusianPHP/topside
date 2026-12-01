<?php

namespace Surface\Contracts\Engines\Mail;

use Voyager\Contracts\Signals\NamedSignal;

/** A drawing middleware threw: its frame was dropped and it is switched off in that pipeline. */
readonly class DrawingMiddlewareFailed implements NamedSignal
{
    /** @param string $middleware The name it was added under, as given: an alias or a class name. */
    public function __construct(
        public string $middleware,
    ) {}

    public function name(): string
    {
        return "engine.middleware.failed.{$this->middleware}";
    }
}
