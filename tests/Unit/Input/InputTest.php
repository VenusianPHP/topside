<?php

use Surface\Input\Input;
use Surface\Input\InputManager;
use Surface\Contracts\Input\Key;
use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Input\GamepadAxis;
use Surface\Contracts\Input\GamepadButton;
use Surface\Contracts\Input\PointerButton;
use Surface\Contracts\Input\InputException;
use Surface\Contracts\Input\GamepadSnapshot;
use Surface\Contracts\Input\WatchesKeyboards;
use Surface\Contracts\Input\Mail\KeyPressed;
use Surface\Contracts\Input\Mail\KeyReleased;
use Surface\Contracts\Input\Mail\TextEntered;
use Surface\Contracts\Input\Mail\PointerMoved;
use Surface\Contracts\Input\Mail\PointerPressed;
use Surface\Contracts\Input\Mail\PointerScrolled;
use Surface\Contracts\Input\Mail\GamepadAxisMoved;
use Surface\Contracts\Input\Mail\GamepadConnected;
use Surface\Contracts\Input\Mail\GamepadDisconnected;
use Surface\Contracts\Input\Mail\GamepadButtonPressed;
use Surface\Contracts\Input\Mail\GamepadButtonReleased;
use Surface\Contracts\Windowing\NativeWindow;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Windowing\WindowingEngine;
use Surface\Windowing\WindowBridgeRepository;
use Surface\Core\Shells\ActorStageShell;
use Surface\Core\Bootstrap\ConnectInputDevices;
use Voyager\Signals\SignalDispatcher;
use Voyager\Contracts\NutsAndBolts\ApplicationShell;
use Venusian\Topside\Tests\Fixtures\Input\TestInputDriver;
use Venusian\Topside\Tests\Fixtures\Input\TestWakingInputDriver;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindow;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

/*
 * No test in this file opens a window on screen: TestWindow calls no windowing library, and the input
 * drivers are the test's own, which hand the sinks what a test tells them to.
 */

beforeEach(function () {
    $app = test()->app;

    WindowingEngine::make($app);
    $app->registerSingleton(WindowBridgeRepository::class, fn () => new WindowBridgeRepository($app));
    $app->registerInstance('window-bridge:test', new TestWindowBridge($app));
    $app->registerInstance('event-loop', testLoop());
    $app->registerInstance('signals', new SignalDispatcher($app));
    $app['config']['window-stages.default'] = 'test';

    Input::make($app);
    $app->registerSingleton(InputManager::class, fn () => new InputManager($app));

    // The test window's library is named 'test', so its driver is the one its keys are read through.
    test()->driver = new TestInputDriver();
    $app->make(InputManager::class)->extend('test', fn () => test()->driver);
});

afterEach(fn () => Input::close());

/**
 * A staged test window, its library online.
 */
function inputWindow(string $name = 'main'): TestWindow
{
    $bridge = test()->app['window-bridge:test'];
    $bridge->bringOnline();
    $window = $bridge->window($name);
    $window->stage(new WindowOptions());

    return $window;
}

/**
 * The mail posted to the loop since the last call, by class name.
 *
 * @return list<string>
 */
function posted(): array
{
    test()->mail = test()->app['event-loop']->registry->mail();

    return array_map(fn (object $mail): string => (new ReflectionClass($mail))->getShortName(), test()->mail);
}

it('watches a window through the driver of the library that made it, and keeps the keys held', function () {
    $window = inputWindow();

    expect(Input::watch($window))->toBeTrue()
        ->and(test()->driver->keyboards)->toHaveKey('main');

    $sink = test()->driver->keyboards['main'];
    $sink->key(Key::KEY_W, true, new Modifiers(shift: true));
    $sink->key(Key::KEY_W, true, new Modifiers(shift: true));
    $sink->key(Key::KEY_A, true, new Modifiers(), false);
    // A repeat of a press never heard is the first press heard.
    $sink->key(Key::KEY_D, true, new Modifiers(), true);

    expect(Input::keyboard('main')->held(Key::KEY_W))->toBeTrue()
        ->and(Input::keyboard('main')->heldKeys())->toBe([Key::KEY_W, Key::KEY_A, Key::KEY_D])
        ->and(posted())->toBe(['KeyPressed', 'KeyPressed', 'KeyPressed', 'KeyPressed']);

    [$first, $second, $third, $fourth] = test()->mail;
    expect($first)->toEqual(new KeyPressed('main', Key::KEY_W, new Modifiers(shift: true), false))
        ->and($second->repeat)->toBeTrue()
        ->and($third->repeat)->toBeFalse()
        ->and($fourth->repeat)->toBeFalse();

    $sink->key(Key::KEY_W, false, new Modifiers());

    expect(posted())->toBe(['KeyReleased'])
        ->and(test()->mail[0])->toEqual(new KeyReleased('main', Key::KEY_W, new Modifiers()));

    // A modifier key's own modifier is on as it goes down and off as it comes up, whatever the library said.
    $sink->key(Key::SHIFT_LEFT, true, new Modifiers());
    $sink->key(Key::SHIFT_LEFT, false, new Modifiers(shift: true));

    expect(posted())->toBe(['KeyPressed', 'KeyReleased'])
        ->and(test()->mail[0]->modifiers)->toEqual(new Modifiers(shift: true))
        ->and(test()->mail[1]->modifiers)->toEqual(new Modifiers());

    // With both Shifts held, letting one go leaves shift on.
    $sink->key(Key::SHIFT_LEFT, true, new Modifiers());
    $sink->key(Key::SHIFT_RIGHT, true, new Modifiers(shift: true));
    $sink->key(Key::SHIFT_LEFT, false, new Modifiers());
    $sink->key(Key::SHIFT_RIGHT, false, new Modifiers(shift: true));

    expect(posted())->toBe(['KeyPressed', 'KeyPressed', 'KeyReleased', 'KeyReleased'])
        ->and(array_map(fn (object $mail) => $mail->modifiers->shift, test()->mail))->toBe([true, true, true, false]);

    // A key let go that was never seen going down is nothing to the window.
    $sink->key(Key::KEY_Q, false, new Modifiers());

    expect(posted())->toBe([])
        ->and(Input::keyboard('main')->held(Key::KEY_W))->toBeFalse();
});

it('turns text entry on for a staged window and posts the text typed', function () {
    $window = inputWindow();
    Input::watch($window);

    expect(Input::textEntry('main', true))->toBeTrue()
        ->and(test()->driver->text)->toBe(['main' => true]);

    test()->driver->keyboards['main']->text('héllo');
    test()->driver->keyboards['main']->text('');
    // A key's control character, as a library may hand Enter or Backspace over, is no text.
    test()->driver->keyboards['main']->text("\r");
    test()->driver->keyboards['main']->text("\x7F");
    test()->driver->keyboards['main']->text("\u{85}");

    expect(posted())->toBe(['TextEntered'])
        ->and(test()->mail[0])->toEqual(new TextEntered('main', 'héllo'));

    expect(Input::textEntry('main', false))->toBeTrue()
        ->and(test()->driver->text)->toBe(['main' => false]);
});

it('refuses text entry for a window holding a toolkit, and for one not watched', function () {
    $bridge = test()->app['window-bridge:test'];
    $bridge->bringOnline();
    $window = $bridge->window('main');
    $window->open(new WindowOptions());
    Input::watch($window);

    expect(Input::textEntry('main', true))->toBeFalse()
        ->and(Input::textEntry('tools', true))->toBeFalse()
        ->and(test()->driver->text)->toBe([])
        ->and(array_column(test()->app['log']->warnings, 'message'))->toBe([
            "Text entry was not turned on for window [main]: it holds a toolkit's widgets, which take text themselves.",
            'Text entry was not turned on for window [tools]: it is not watched.',
        ]);
});

it('keeps the pointer, posts what it does, and holds a machine pointer inside its bounds', function () {
    $window = inputWindow();
    Input::watch($window);
    $sink = test()->driver->pointers['main'];

    $sink->moved(10.0, 20.0);
    $sink->moved(10.0, 20.0);
    $sink->moved(15.0, 18.0);
    $sink->button(PointerButton::LEFT, true);
    $sink->scrolled(0.0, 0.0, false);
    $sink->scrolled(0.0, -1.0, false);

    expect(posted())->toBe(['PointerMoved', 'PointerMoved', 'PointerPressed', 'PointerScrolled'])
        ->and(test()->mail[0])->toEqual(new PointerMoved('main', 10.0, 20.0, 0.0, 0.0))
        ->and(test()->mail[1])->toEqual(new PointerMoved('main', 15.0, 18.0, 5.0, -2.0))
        ->and(test()->mail[2])->toEqual(new PointerPressed('main', PointerButton::LEFT, 15.0, 18.0))
        ->and(test()->mail[3])->toEqual(new PointerScrolled('main', 0.0, -1.0, false))
        ->and(Input::pointer('main')->held(PointerButton::LEFT))->toBeTrue();

    test()->app['config']['input.pointer.default'] = 'test';
    expect(Input::watchMachine())->toBeTrue();

    $machine = Input::pointer();
    $machine->confine(100.0, 50.0);
    test()->driver->pointers['machine']->motion(40.0, 30.0);
    test()->driver->pointers['machine']->motion(90.0, 90.0);

    expect([$machine->x(), $machine->y()])->toBe([100.0, 50.0])
        ->and(posted())->toBe(['PointerMoved', 'PointerMoved'])
        ->and(test()->mail[0])->toEqual(new PointerMoved(null, 40.0, 30.0, 40.0, 30.0))
        ->and(test()->mail[1])->toEqual(new PointerMoved(null, 100.0, 50.0, 60.0, 20.0));

    // Bounds that shrink move the pointer inside them.
    $machine->confine(80.0, 50.0);

    expect(posted())->toBe(['PointerMoved'])
        ->and(test()->mail[0])->toEqual(new PointerMoved(null, 80.0, 50.0, -20.0, 0.0))
        ->and(fn () => $machine->confine(0.0, 50.0))->toThrow(InputException::class);
});

it('lets go of what a window held when it loses focus, and when it closes', function () {
    $window = inputWindow();
    Input::watch($window);
    $bridge = test()->app['window-bridge:test'];

    $window->hasFocus = true;
    $bridge->commit();
    test()->driver->keyboards['main']->key(Key::KEY_W, true, new Modifiers());
    test()->driver->pointers['main']->button(PointerButton::RIGHT, true);
    posted();

    $window->hasFocus = false;
    $bridge->commit();

    expect(posted())->toBe(['KeyReleased', 'PointerReleased'])
        ->and(Input::keyboard('main')->heldKeys())->toBe([]);

    test()->driver->keyboards['main']->key(Key::KEY_S, true, new Modifiers());
    posted();
    $window->close();

    expect(posted())->toBe(['KeyReleased'])
        ->and(test()->driver->keyboards)->toBe([])
        ->and(Input::keyboard('main'))->toBeNull();
});

it('hears a window only while focused when its keys come from a driver of another library', function () {
    test()->app['config']['input.keyboard.default'] = 'machine';
    test()->app['config']['input.pointer.default'] = 'machine';
    $machine = new TestInputDriver();
    test()->app->make(InputManager::class)->extend('machine', fn () => $machine);

    $window = inputWindow();
    Input::watch($window);

    $machine->keyboards['main']->key(Key::KEY_W, true, new Modifiers());
    expect(posted())->toBe([]);

    $window->hasFocus = true;
    $machine->keyboards['main']->key(Key::KEY_W, true, new Modifiers());
    $machine->pointers['main']->button(PointerButton::LEFT, true);
    expect(posted())->toBe(['KeyPressed', 'PointerPressed'])
        ->and(test()->driver->keyboards)->toBe([])
        ->and(test()->driver->pointers)->toBe([]);

    // Losing focus lets go of both, though the window no longer hears its devices.
    test()->app['window-bridge:test']->commit();
    $window->hasFocus = false;
    test()->app['window-bridge:test']->commit();

    expect(posted())->toBe(['KeyReleased', 'PointerReleased'])
        ->and(Input::pointer('main')->held(PointerButton::LEFT))->toBeFalse();
});

it('reads no game controllers, and leaves their driver unconnected, with no event loop', function () {
    unset(test()->app['event-loop']);

    expect(Input::open('test'))->toBeFalse()
        ->and(test()->driver->connected)->toBeFalse()
        ->and(array_column(test()->app['log']->warnings, 'message'))->toBe(['Game controllers are not read: the application has no event loop to read them on.']);
});

it('reads game controllers each turn and posts what changed', function () {
    expect(Input::open('test'))->toBeTrue()
        ->and(test()->driver->connected)->toBeTrue();

    $loop = test()->app['event-loop'];
    $reads = fn (int $count) => $loop->until(fn () => test()->driver->reads >= $count);

    test()->driver->pads = [new GamepadSnapshot('test-1', 'Pad', ['south' => true], ['left-x' => 0.5])];
    $reads(1);

    expect(posted())->toBe(['GamepadConnected', 'GamepadButtonPressed', 'GamepadAxisMoved'])
        ->and(test()->mail[0])->toEqual(new GamepadConnected('test-1', 'Pad'))
        ->and(test()->mail[1])->toEqual(new GamepadButtonPressed('test-1', GamepadButton::SOUTH))
        ->and(test()->mail[2])->toEqual(new GamepadAxisMoved('test-1', GamepadAxis::LEFT_X, 0.5))
        ->and(Input::gamepads()['test-1']->pressed(GamepadButton::SOUTH))->toBeTrue();

    test()->driver->pads = [new GamepadSnapshot('test-1', 'Pad', ['south' => true], ['left-x' => 0.5, 'right-trigger' => 1.0])];
    $reads(2);
    expect(posted())->toBe(['GamepadAxisMoved']);

    test()->driver->pads = [];
    $reads(3);

    expect(posted())->toBe(['GamepadButtonReleased', 'GamepadAxisMoved', 'GamepadAxisMoved', 'GamepadDisconnected'])
        ->and(test()->mail[0])->toEqual(new GamepadButtonReleased('test-1', GamepadButton::SOUTH))
        ->and(test()->mail[3])->toEqual(new GamepadDisconnected('test-1', 'Pad'))
        ->and(Input::gamepads())->toBe([]);

    Input::close();
    expect(test()->driver->connected)->toBeFalse();
});

it('chooses each device\'s driver from config, else from the library, and says when none is registered', function () {
    // A library that reads no game controllers is no driver for them, and nothing is logged.
    test()->app->make(InputManager::class)->extend('keys', fn () => new class implements WatchesKeyboards {
        public function watchKeyboard(?NativeWindow $window, Surface\Contracts\Input\KeyboardSink $sink): bool { return true; }
        public function unwatchKeyboard(?NativeWindow $window): void {}
        public function textEntry(?NativeWindow $window, bool $on): bool { return true; }
    });

    expect(Input::open('keys'))->toBeFalse()
        ->and(Input::open())->toBeFalse()
        ->and(array_column(test()->app['log']->warnings, 'message'))->toBe([]);

    test()->app['config']['input.gamepads.default'] = 'missing';
    expect(Input::open('test'))->toBeFalse()
        ->and(array_column(test()->app['log']->warnings, 'message'))->toBe(['Nothing reads the gamepads: no package registered an input driver named [missing].']);

    test()->app['config']['input.gamepads.default'] = 'test';
    expect(Input::open('keys'))->toBeTrue();

    // A window with no driver for its keys has no keyboard; the machine has none with none named.
    test()->app['config']['input.keyboard.default'] = 'keys';
    $window = inputWindow();
    expect(Input::watch($window))->toBeTrue()
        ->and(Input::keyboard('main'))->not->toBeNull()
        ->and(Input::pointer('main'))->not->toBeNull()
        ->and(test()->driver->keyboards)->toBe([])
        ->and(Input::watchMachine())->toBeTrue()
        ->and(Input::pointer())->toBeNull();
});

it('wakes a driver that reads a descriptor, and has it look for devices every two seconds', function () {
    $waking = new TestWakingInputDriver();
    test()->app->make(InputManager::class)->extend('waking', fn () => $waking);
    test()->app['config']['input.keyboard.default'] = 'waking';
    $loop = test()->app['event-loop'];

    expect(Input::watchMachine())->toBeTrue();

    // Controllers plugged in already are read as the driver connects, not at its first wake.
    test()->app['config']['input.gamepads.default'] = 'waking';
    $waking->pads = [new GamepadSnapshot('waking-1', 'Pad')];

    expect(Input::open())->toBeTrue()
        ->and(array_keys(Input::gamepads()))->toBe(['waking-1'])
        ->and(posted())->toBe(['GamepadConnected']);

    fwrite($waking->writer, 'wa');
    $loop->until(fn () => Input::keyboard()->held(Key::KEY_A));

    expect(Input::keyboard()->heldKeys())->toBe([Key::KEY_W, Key::KEY_A])
        ->and(posted())->toBe(['KeyPressed', 'KeyPressed']);

    $loop->until(fn () => $waking->rescans > 0);
    expect($waking->rescans)->toBeGreaterThan(0);

    Input::close();
    expect($loop->registry->wakeables())->not->toHaveKey('input:wake');
});

it('watches the staged window as the shell stages it, and reads controllers through the shell\'s library', function () {
    $app = test()->app;
    $app->registerSingleton(ApplicationShell::class, fn () => new ActorStageShell($app));

    (new ConnectInputDevices())->bootstrap($app);
    expect(test()->driver->connected)->toBeTrue();

    $shell = $app->make(ApplicationShell::class);
    $shell->open();

    expect(Input::keyboard('main'))->not->toBeNull()
        ->and(test()->driver->keyboards)->toHaveKey('main');

    $shell->close();
    expect(Input::keyboard('main'))->toBeNull();
});

it('names a key from both systems\' key codes', function () {
    $linux = array_filter(array_map(Key::fromLinux(...), range(0, 255)));
    $darwin = array_filter(array_map(Key::fromDarwin(...), range(0, 255)));

    // Every key has a Linux code. A Mac keyboard has no Print Screen, Scroll Lock or Pause.
    expect(count($linux))->toBe(count(Key::cases()))
        ->and(count(array_unique(array_map(fn (Key $key) => $key->value, $linux))))->toBe(count(Key::cases()))
        ->and(count(array_unique(array_map(fn (Key $key) => $key->value, $darwin))))->toBe(count(Key::cases()) - 3)
        ->and(array_values(array_diff(array_column(Key::cases(), 'value'), array_map(fn (Key $key) => $key->value, $darwin))))
            ->toBe(['PrintScreen', 'ScrollLock', 'Pause'])
        ->and(Key::fromLinux(17))->toBe(Key::KEY_W)
        ->and(Key::fromDarwin(0x0D))->toBe(Key::KEY_W);
});
