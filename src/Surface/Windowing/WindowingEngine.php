<?php

namespace Surface\Windowing;

use Voyager\Contracts\Core\FrameworkCore;
use Surface\Contracts\Windowing\WindowBridge;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Surface\Contracts\Windowing\Exceptions\LoopResourceException;

class WindowingEngine
{
    private static ?self $instance = null;

    // Private constructor prevents direct instantiation via `new`
    private function __construct(
        public readonly FrameworkCore $app
    ) {}

    /**
     * null means the library does not exist.
     * false means WindowingEngine not initialized with $app
     *
     * @param string|null $name
     * @return WindowBridge|false|null
     */
    public static function bridge(?string $name = null): WindowBridge|null|false
    {
        $app = self::app();
        if($app)
        {
            /** @var WindowBridgeRepository $repository */
            $repository = $app->get(WindowBridgeRepository::class);
            return $repository->bridge($name);
        }

        return false;
    }

    public static function addToEventLoop(?string $name = null): bool
    {
        $results = false;

        $bridge = self::bridge($name);
        if($bridge)
        {
            $app = self::app();

            if($app->has('event-loop'))
            {
                /** @var LoopInterface $loop */
                $loop = $app->make('event-loop');

                try
                {
                    $loop->resource('windowing:'.$bridge::class, $bridge->factoryResource($loop->descriptor()));
                    $results = true;
                }
                catch(LoopResourceException $refused)
                {
                    if($app->has('log'))
                    {
                        $app->make('log')->warning('A windowing library was not added to the event loop.', ['library' => $bridge::class, 'reason' => $refused->getMessage()]);
                    }
                }
            }
        }

        return $results;
    }

    /**
     * Takes a library's resource off the event loop and has its bridge drop it.
     *
     * @return bool false when the library, the engine's application or its event loop is missing
     */
    public static function removeFromEventLoop(?string $name = null): bool
    {
        $results = false;

        $bridge = self::bridge($name);
        if($bridge)
        {
            $app = self::app();

            if($app->has('event-loop'))
            {
                $app->make('event-loop')->forget('windowing:'.$bridge::class);
                $bridge->forgetResource();
                $results = true;
            }
        }

        return $results;
    }

    public static function make(FrameworkCore $app): WindowingEngine
    {
        self::$instance = new self($app);
        return self::$instance;
    }

    protected static function app(): ?FrameworkCore
    {
        $results = null;
        $instance = self::getInstance();
        if($instance)
        {
            $results = $instance->app;
        }

        return $results;
    }

    protected static function getInstance(): ?self
    {
        if(isset(static::$instance)) {
            return static::$instance;
        }

        return null;
    }
}