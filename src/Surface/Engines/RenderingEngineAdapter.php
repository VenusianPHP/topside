<?php

namespace Surface\Engines;

use Throwable;
use Surface\Contracts\Engines\Engine;
use Surface\Contracts\Engines\EngineCapability;
use Voyager\Contracts\Debug\ExceptionHandler;
use Surface\Contracts\Engines\EngineException;
use Surface\Contracts\Engines\Mail\CapabilityMissing;

abstract class RenderingEngineAdapter implements Engine
{
    /** @var array<string, true> the capabilities already reported, by enum and value */
    protected array $reported = [];

    /** The name the driver is registered under. */
    abstract public function name(): string;

    /**
     * Called from the driver's own constructor.
     *
     * @throws EngineException When what the driver needs is not installed.
     */
    abstract protected function validateInstallation(): void;

    /** Sends CapabilityMissing the first time this engine misses $capability. A listener that throws is reported, and the drawing goes on. */
    protected function missed(EngineCapability $capability): void
    {
        $key = $capability::class.':'.$capability->value;
        if (isset($this->reported[$key])) {
            return;
        }
        $this->reported[$key] = true;

        try {
            signal(new CapabilityMissing($this->name(), $capability));
        } catch (Throwable $failure) {
            $this->report("A listener of CapabilityMissing for engine '{$this->name()}' threw: {$failure->getMessage()}", $failure);
        }
    }

    /**
     * Through the application's exception handler.
     */
    protected function report(string $message, ?Throwable $failure = null): void
    {
        try {
            if (app()->isBound(ExceptionHandler::class)) {
                app(ExceptionHandler::class)->report(new EngineException($message, 0, $failure));

                return;
            }
        } catch (Throwable) {
            // A handler that fails must not end what a failed frame may not.
        }

        error_log($message);
    }
}
