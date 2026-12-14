<?php

use Voyager\Signals\SignalDispatcher;
use Surface\Toolkits\Menus\StandardItem;
use Surface\Core\Bootstrap\LoadSignals;
use Surface\Core\Bootstrap\LoadEventLoopBreaker;
use Surface\Contracts\Toolkits\Mail\WindowClosed;
use Surface\Contracts\Toolkits\Mail\QuitRequested;

beforeEach(function () {
    test()->loop = testLoop();
    test()->app->registerInstance('event-loop', test()->loop);
    test()->app->registerInstance('signals', new SignalDispatcher(test()->app));
});

it('stops the loop when a quit is requested', function () {
    (new LoadEventLoopBreaker())->bootstrap(test()->app);

    $loop = test()->loop;
    $loop->every(0.005, fn() => null, 'keeps-the-loop-running');
    $loop->at(0.02, fn() => test()->app['signals']->dispatch(new QuitRequested()));
    $loop->at(2.0, fn() => $loop->stop(9));

    expect($loop->run())->toBe(0);
});

it('requests a quit when the primary window closes, unless quit_on_close is off', function () {
    (new LoadSignals())->bootstrap(test()->app);

    $quits = [];
    test()->app['signals']->listen(QuitRequested::class, function (QuitRequested $quit) use (&$quits): void {
        $quits[] = $quit->window;
    });

    // Another window closing is not the application ending.
    test()->app['signals']->dispatch(new WindowClosed('tools'));
    expect($quits)->toBe([]);

    test()->app['signals']->dispatch(new WindowClosed('main'));
    expect($quits)->toBe(['main']);

    test()->app['config']['ui-toolkits.window.quit_on_close'] = false;
    test()->app['signals']->dispatch(new WindowClosed('main'));
    expect($quits)->toBe(['main']);
});

it('gives the standard Quit item Primary+Q and leaves the other standard items without a shortcut', function () {
    expect(StandardItem::quit()->shortcut?->toSpec())->toBe('Primary+Q')
        ->and(StandardItem::quit()->shortcut('Primary+W')->shortcut->toSpec())->toBe('Primary+W')
        ->and(StandardItem::copy()->shortcut)->toBeNull()
        ->and(StandardItem::hide()->shortcut)->toBeNull();
});
