<?php

use Surface\Contracts\Toolkits\Mail\Views\TextChanged;
use Surface\Contracts\Toolkits\Mail\Views\Toggled;
use Venusian\Topside\Tests\Fixtures\Toolkits\FakeHybridWindow;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestToolkitBridge;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

it('posts nothing when the toolkit repeats a value set from PHP, and posts a change a person makes', function () {
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();
    $toolkitBridge = new TestToolkitBridge(test()->app);
    $window = new FakeHybridWindow('main', $windowBridge);
    $kit = $toolkitBridge->kit($window);
    $root = $kit->column('root');

    $input = $root->textInput('query', 'mars');
    $box = $root->checkbox('agree', 'Agree', false);

    // PHP sets a value; the toolkit's change signal then reports that same value.
    $input->setValue('jupiter');
    $input->simulateChange('jupiter');
    $box->setChecked(true);
    $box->simulateToggle(true);

    expect($toolkitBridge->mailbox()->drain())->toBe([]);

    // A person types and clicks: the value differs from the one held.
    $input->simulateChange('jupiter moons');
    $box->simulateToggle(false);

    $mail = $toolkitBridge->mailbox()->drain();
    expect(array_map(static fn(object $m): string => $m::class, $mail))->toBe([TextChanged::class, Toggled::class])
        ->and($input->value())->toBe('jupiter moons')
        ->and($box->isChecked())->toBeFalse();

    $window->close();
});
