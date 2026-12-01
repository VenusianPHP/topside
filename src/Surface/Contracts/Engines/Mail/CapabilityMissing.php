<?php

namespace Surface\Contracts\Engines\Mail;

use Surface\Contracts\Engines\Capability;
use Voyager\Contracts\Signals\NamedSignal;

/** An engine left part of a draw list out: the list used what the engine's library lacks. */
readonly class CapabilityMissing implements NamedSignal
{
    public function __construct(
        public string $engine,
        public Capability $capability,
    ) {}

    public function name(): string
    {
        return "engine.capability.missing.{$this->engine}";
    }
}