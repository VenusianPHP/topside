<?php

use Surface\Toolkits\Kit;
use Surface\Toolkits\ToolkitMailbox;
use Surface\Toolkits\ToolkitBridgeRepository;
use Surface\Contracts\Toolkits\Mail\WindowClosed;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestToolkitAPI;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestToolkitBridge;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\LoopResource;
use Voyager\Contracts\IOPools\LoopResources\Timer;
use Voyager\Contracts\IOPools\Promise;
use Voyager\Contracts\IOPools\Task;
use Voyager\Contracts\IOPools\WakeReason;

it('manages HYBRID handover, afterCommit settling, loop signal flushing, and beforeClose teardown', function () {
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();

    $window = $windowBridge->window('main');
    expect($window->open())->toBeTrue()
        ->and($window->status())->toBe(ProvisioningStatus::HYBRID)
        ->and($window->nativeWindow())->not->toBeNull();

    $posted = [];
    $fakeLoop = new class($posted) implements LoopInterface {
        public function __construct(private array &$posted) {}
        public function at(float $delay_s, callable $fire): Timer { throw new BadMethodCallException(); }
        public function every(float $interval_s, callable $fire, string $name): Timer { throw new BadMethodCallException(); }
        public function promise(): Promise { throw new BadMethodCallException(); }
        public function await(mixed $value): mixed { throw new BadMethodCallException(); }
        public function async(callable $body): Task { throw new BadMethodCallException(); }
        public function defer(Closure $work): Promise { throw new BadMethodCallException(); }
        public function post(object $mail): void { $this->posted[] = $mail; }
        public function resource(string $name, LoopResource $resource): LoopResource { throw new BadMethodCallException(); }
        public function forget(string $name): void {}
        public function crown(string $name): void {}
        public function supports(WakeReason $kind): bool { return false; }
        public function descriptor(): ?int { return null; }
        public function onStop(callable $hook): void {}
        public function onStopSignal(callable $handler): void {}
        public function ignoreStopSignals(): void {}
        public function run(): int { return 0; }
        public function stop(int $status = 0): void {}
        public function until(Closure $assertion): void {}
    };

    $toolkitBridge = new TestToolkitBridge(test()->app);
    $toolkitBridge->mailbox()->attachLoop($fakeLoop);

    // Mismatched toolkit bridge refuses and logs.
    $foreignBridge = new TestToolkitBridge(test()->app);
    $foreignBridge->toolkitName = 'appkit';
    expect($foreignBridge->kit($window))->toBeNull()
        ->and(test()->app->make('log')->warnings)->toHaveCount(1);

    // Matching bridge hands over a concrete Kit once per live window.
    $kit = $toolkitBridge->kit($window);

    expect($kit)->toBeInstanceOf(Kit::class)
        ->and($kit->name())->toBe('main')
        ->and($kit->window())->toBe($window)
        ->and($kit->bridge())->toBe($toolkitBridge)
        ->and($kit->api())->toBeInstanceOf(TestToolkitAPI::class)
        ->and($kit->attached())->toBeTrue()
        ->and($toolkitBridge->kit($window))->toBe($kit);

    // afterCommit settles registered callbacks and flushes queued mail to the attached loop.
    $settles = 0;
    $kit->onSettle(function () use (&$settles): void {
        $settles++;
    });

    $ping = (object) ['kind' => 'ping'];
    $kit->post($ping);

    expect($posted)->toBe([])
        ->and($toolkitBridge->mailbox()->pending())->toBe(1);

    $windowBridge->commit();
    $windowBridge->commit();

    expect($settles)->toBe(2)
        ->and($posted)->toBe([$ping])
        ->and($toolkitBridge->mailbox()->pending())->toBe(0);

    // Mounted content is unmounted during beforeClose while nativeWindow() is still alive.
    $events = [];
    $content = new class($window, $events) {
        public function __construct(
            private readonly object $window,
            private array &$events,
        ) {}

        public function unmount(): void
        {
            $this->events[] = [
                'step' => 'unmount',
                'native_alive' => !is_null($this->window->nativeWindow()),
            ];
        }
    };

    $kit->mountContent($content);
    expect($kit->content())->toBe($content);

    $window->close();

    expect($events)->toBe([
        ['step' => 'unmount', 'native_alive' => true],
    ])
        ->and($kit->attached())->toBeFalse()
        ->and($kit->content())->toBeNull()
        ->and($window->status())->toBe(ProvisioningStatus::UNPROVISIONED)
        ->and($window->nativeWindow())->toBeNull()
        ->and($posted)->toHaveCount(2)
        ->and($posted[1])->toBeInstanceOf(WindowClosed::class)
        ->and($posted[1]->window)->toBe('main');

    // Committing after close no longer settles the detached Kit.
    $windowBridge->commit();
    expect($settles)->toBe(2);
});

it('refuses and logs when attaching a Kit to an UNPROVISIONED window', function () {
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();

    $unprovisioned = $windowBridge->window('idle');
    $toolkitBridge = new TestToolkitBridge(test()->app);

    expect($toolkitBridge->kit($unprovisioned))->toBeNull()
        ->and($unprovisioned->nativeWindow())->toBeNull()
        ->and(test()->app->make('log')->warnings)->toHaveCount(1);
});

it('delivers ToolkitMailbox mail in tick-drain mode with postLatest coalescing', function () {
    $mailbox = new ToolkitMailbox();

    $first = (object) ['type' => 'click'];
    $resize1 = (object) ['type' => 'resize', 'w' => 100];
    $resize2 = (object) ['type' => 'resize', 'w' => 250];

    $mailbox->post($first);
    $mailbox->postLatest('resize:main', $resize1);
    $mailbox->postLatest('resize:main', $resize2);

    expect($mailbox->pending())->toBe(2)
        ->and($mailbox->flush())->toBe(0);

    $drained = $mailbox->drain();

    expect($drained)->toBe([$first, $resize2])
        ->and($mailbox->pending())->toBe(0);
});

it('resolves ToolkitBridge from FrameworkCore config and by window toolkit', function () {
    $toolkitBridge = new TestToolkitBridge(test()->app);
    test()->app->registerInstance('toolkit-bridge:test', $toolkitBridge);

    $repository = new ToolkitBridgeRepository(test()->app);

    expect($repository->bridge())->toBeNull()
        ->and($repository->bridge('test'))->toBe($toolkitBridge);

    test()->app['config']['ui-toolkits.default'] = 'test';

    expect($repository->bridge())->toBe($toolkitBridge);

    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();
    $window = $windowBridge->window('main');

    expect($repository->forWindow($window))->toBe($toolkitBridge);
});

it('stores and resolves primitive class mappings on ToolkitBridge', function () {
    $toolkitBridge = new TestToolkitBridge(test()->app);

    expect($toolkitBridge->primitiveFor(stdClass::class))->toBeNull();

    $toolkitBridge->registerPrimitive(stdClass::class, TestToolkitAPI::class);

    expect($toolkitBridge->primitiveFor(stdClass::class))->toBe(TestToolkitAPI::class);
});
