<?php

namespace Surface\Input;

use WeakMap;
use Voyager\Contracts\Core\FrameworkCore;
use Surface\Contracts\Input\ReadsGamepads;
use Surface\Contracts\Input\WatchesPointers;
use Surface\Contracts\Input\GamepadSnapshot;
use Surface\Contracts\Input\WatchesKeyboards;
use Surface\Contracts\Input\WakesOnDescriptors;
use Surface\Contracts\Windowing\NativeWindow;
use Surface\Contracts\Windowing\MixedFunctionWindow;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;

/**
 * What a person does with keyboards, pointers and game controllers, asked for statically. Each
 * device is read by a driver a library's package added to the InputManager: the one config.input
 * names for it, or else the library of the window watched, or of the application's shell for game
 * controllers. Drivers hand what they read to the sinks here, which keep the state and post mail.
 */
class Input
{
    private static ?self $instance = null;

    /** @var array<string, Watch> by window name */
    private array $watched = [];

    /** What watches the machine's own keyboard and pointer, for an output with no window. */
    private ?Watch $machine = null;

    private ?Gamepads $gamepads = null;

    private ?InputWaker $waker = null;

    /** @var WeakMap<NativeWindow, true> the windows whose focus is followed; a window is followed once */
    private WeakMap $following;

    // Private constructor prevents direct instantiation via `new`
    private function __construct(
        public readonly FrameworkCore $app
    ) {
        $this->following = new WeakMap();
    }

    public static function make(FrameworkCore $app): Input
    {
        self::$instance = new self($app);

        return self::$instance;
    }

    /**
     * Connects the game controllers' driver and puts what reads them on the loop. A driver config
     * names that no package registered is logged; a library that reads no controllers is no driver
     * for them, and nothing is logged.
     *
     * @param string|null $library the library of the application's output, whose driver reads the
     *                             controllers when config.input.gamepads.default names none
     * @return bool whether game controllers are being read
     */
    public static function open(?string $library = null): bool
    {
        return self::$instance?->connectGamepads($library) ?? false;
    }

    /**
     * Has the keyboard and pointer drivers watch a window, until it closes or is unwatched. A window
     * loses what it held each time it loses focus.
     *
     * @return bool whether any driver watches it
     */
    public static function watch(NativeWindow $window): bool
    {
        return self::$instance?->watchWindow($window) ?? false;
    }

    public static function unwatch(NativeWindow $window): void
    {
        self::$instance?->unwatchWindow($window);
    }

    /**
     * Has the drivers config.input names watch the machine's own keyboard and pointer, for an output
     * that has no window to take a library from.
     */
    public static function watchMachine(): bool
    {
        return self::$instance?->watchTheMachine() ?? false;
    }

    /**
     * The keys held on a watched window, or on the machine when $window is null; null when no driver
     * watches it.
     */
    public static function keyboard(?string $window = null): ?Keyboard
    {
        return self::$instance?->watchOf($window)?->keyboard;
    }

    public static function pointer(?string $window = null): ?Pointer
    {
        return self::$instance?->watchOf($window)?->pointer;
    }

    /**
     * @return array<string, GamepadSnapshot> the connected game controllers as last read, by id
     */
    public static function gamepads(): array
    {
        return self::$instance?->gamepads?->all() ?? [];
    }

    /**
     * Turns text entry on or off for a staged window; it is off until turned on. A window holding a
     * toolkit's widgets is refused: its text belongs to its widgets, which post their own mail.
     */
    public static function textEntry(string $window, bool $on): bool
    {
        return self::$instance?->turnTextEntry($window, $on) ?? false;
    }

    /**
     * Stops every driver watching, disconnects the game controllers, and takes what reads them off
     * the loop.
     */
    public static function close(): void
    {
        self::$instance?->closeAll();
    }

    private function connectGamepads(?string $library): bool
    {
        if(is_null($this->gamepads))
        {
            $name = $this->driverName('gamepads', $library);
            $driver = $this->driverNamed('gamepads', $name);

            $loop = $this->loop();

            if(($driver instanceof ReadsGamepads) && is_null($loop))
            {
                $this->logFailure('Game controllers are not read: the application has no event loop to read them on.');
            }
            elseif(($driver instanceof ReadsGamepads) && !$driver->connect())
            {
                $this->logFailure("Game controllers are not read: the [{$name}] input driver did not connect them.");
            }
            elseif($driver instanceof ReadsGamepads)
            {
                $this->gamepads = new Gamepads($driver, $this->post(...));

                if($driver instanceof WakesOnDescriptors)
                {
                    // The controllers plugged in already are read now, not at the first wake.
                    $this->wake($driver);
                    $this->gamepads->read();
                }
                else
                {
                    $loop->resource('input:poll', new InputPoller($this->gamepads));
                }
            }
        }

        return !is_null($this->gamepads);
    }

    private function watchWindow(NativeWindow $window): bool
    {
        $name = $window->name();
        $results = false;

        if(isset($this->watched[$name]))
        {
            $results = $this->watched[$name]->window === $window;

            if(!$results)
            {
                $this->logFailure("Window [{$name}] was not watched: another window of that name is.");
            }
        }
        elseif($watch = $this->startWatching($window, $window->bridge()->getEngine()))
        {
            $this->watched[$name] = $watch;
            $window->beforeClose(fn() => $this->unwatchWindow($window));
            $this->follow($window);
            $results = true;
        }

        return $results;
    }

    private function unwatchWindow(NativeWindow $window): void
    {
        $watch = $this->watched[$window->name()] ?? null;

        if($watch && ($watch->window === $window))
        {
            unset($this->watched[$window->name()]);
            $watch->stop();
            $this->unwake();
        }
    }

    private function watchTheMachine(): bool
    {
        $this->machine ??= $this->startWatching(null, null);

        return !is_null($this->machine);
    }

    private function watchOf(?string $window): ?Watch
    {
        return is_null($window) ? $this->machine : ($this->watched[$window] ?? null);
    }

    private function turnTextEntry(string $window, bool $on): bool
    {
        $watch = $this->watched[$window] ?? null;

        $refusal = match(true) {
            is_null($watch) => 'it is not watched',
            is_null($watch->keyboards) => 'no keyboard driver watches it',
            ($watch->window instanceof MixedFunctionWindow) && ($watch->window->status() == ProvisioningStatus::HYBRID) => "it holds a toolkit's widgets, which take text themselves",
            !$watch->keyboards->textEntry($watch->window, $on) => 'its keyboard driver did not',
            default => null,
        };

        if($refusal)
        {
            $this->logFailure('Text entry was not turned '.($on ? 'on' : 'off')." for window [{$window}]: {$refusal}.");
        }

        return is_null($refusal);
    }

    private function closeAll(): void
    {
        foreach($this->watched as $watch)
        {
            $watch->stop();
        }

        $this->machine?->stop();
        $this->gamepads?->driver()->disconnect();
        $this->watched = [];
        $this->machine = null;
        $this->gamepads = null;

        $loop = $this->loop();
        $loop?->forget('input:poll');
        $this->unwake();
    }

    /**
     * Has each device's driver watch the window, or the machine when $window is null.
     *
     * @param string|null $library the window's library, whose driver watches a device config names none for
     * @return Watch|null null when no driver watches either device
     */
    private function startWatching(?NativeWindow $window, ?string $library): ?Watch
    {
        $keyboardName = $this->driverName('keyboard', $library);
        $keyboards = $this->driverNamed('keyboard', $keyboardName);
        $keyboard = null;

        if($keyboards instanceof WatchesKeyboards)
        {
            $keyboard = new Keyboard($window, $this->gated($window, $keyboardName, $library), $this->post(...));
            $keyboard = $keyboards->watchKeyboard($window, $keyboard) ? $keyboard : null;
        }

        $pointerName = $this->driverName('pointer', $library);
        $pointers = $this->driverNamed('pointer', $pointerName);
        $pointer = null;

        if($pointers instanceof WatchesPointers)
        {
            $pointer = new Pointer($window, $this->gated($window, $pointerName, $library), $this->post(...));
            $pointer = $pointers->watchPointer($window, $pointer) ? $pointer : null;
        }

        $watch = ($keyboard || $pointer)
            ? new Watch($window, $keyboard ? $keyboards : null, $keyboard, $pointer ? $pointers : null, $pointer)
            : null;

        foreach($watch?->drivers() ?? [] as $driver)
        {
            if($driver instanceof WakesOnDescriptors)
            {
                $this->wake($driver);
            }
        }

        return $watch;
    }

    /**
     * Whether a window hears its device only while focused: when the driver is not its own library's,
     * the driver reads the whole machine's device and knows nothing of windows.
     */
    private function gated(?NativeWindow $window, ?string $driver, ?string $library): bool
    {
        return !is_null($window) && ($driver !== $library);
    }

    /**
     * Lets go of what a window held each time it loses focus. Its library will not report what is
     * let go while another window has the focus.
     */
    private function follow(NativeWindow $window): void
    {
        if(!isset($this->following[$window]))
        {
            $this->following[$window] = true;
            $window->onFocusChanged(function(bool $focused) use ($window): void {
                $watch = $this->watched[$window->name()] ?? null;

                if(!$focused && $watch && ($watch->window === $window))
                {
                    $watch->release();
                }
            });
        }
    }

    /**
     * Puts a driver that reads descriptors on the loop's input waker, made with its first driver,
     * along with the timer that has each one look for devices plugged in or taken away.
     */
    private function wake(WakesOnDescriptors $driver): void
    {
        $loop = $this->loop();

        if(is_null($loop))
        {
            $this->logFailure('An input driver that reads devices was not woken: the application has no event loop.', ['driver' => $driver::class]);
        }
        else
        {
            if(is_null($this->waker))
            {
                $this->waker = new InputWaker(fn() => $this->readWokenGamepads());
                $loop->resource('input:wake', $this->waker);
                $loop->every(2.0, fn() => $this->rescan(), 'input:rescan');
            }

            $this->waker->add($driver);
        }
    }

    /**
     * Keeps on the waker only the drivers still in use, and takes it off the loop when none is.
     */
    private function unwake(): void
    {
        if($this->waker)
        {
            $used = $this->gamepads ? [$this->gamepads->driver()] : [];
            foreach([...array_values($this->watched), ...($this->machine ? [$this->machine] : [])] as $watch)
            {
                array_push($used, ...$watch->drivers());
            }

            $this->waker->keep($used);

            if($this->waker->drivers() === [])
            {
                $this->loop()?->forget('input:wake');
                $this->loop()?->forget('input:rescan');
                $this->waker = null;
            }
        }
    }

    private function rescan(): void
    {
        foreach($this->waker?->drivers() ?? [] as $driver)
        {
            $driver->rescan();
        }

        $this->readWokenGamepads();
    }

    private function readWokenGamepads(): void
    {
        if($this->gamepads && ($this->gamepads->driver() instanceof WakesOnDescriptors))
        {
            $this->gamepads->read();
        }
    }

    /**
     * The driver a device uses: the one config.input names for it, or else $library's.
     */
    private function driverName(string $device, ?string $library): ?string
    {
        return $this->app['config']["input.{$device}.default"] ?? $library;
    }

    /**
     * The driver of that name; null for none, and null with the reason logged when no package
     * registered one by that name.
     */
    private function driverNamed(string $device, ?string $name): ?object
    {
        $results = null;
        $drivers = is_null($name) ? null : $this->app->make(InputManager::class);

        if($drivers && !$drivers->registered($name))
        {
            $this->logFailure("Nothing reads the {$device}: no package registered an input driver named [{$name}].");
        }
        elseif($drivers)
        {
            $results = $drivers->driver($name);
        }

        return $results;
    }

    private function post(object $mail): void
    {
        $this->loop()?->post($mail);
    }

    private function loop(): ?LoopInterface
    {
        return $this->app->has('event-loop') ? $this->app->make('event-loop') : null;
    }

    private function logFailure(string $message, array $context = []): void
    {
        if($this->app->has('log'))
        {
            $this->app->make('log')->warning($message, $context);
        }
    }
}
