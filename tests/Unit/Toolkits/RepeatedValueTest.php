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

it('keeps what a person has typed on when the view hands back a text of a few keys ago', function () {
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();
    $root = new TestToolkitBridge(test()->app)->kit(new FakeHybridWindow('main', $windowBridge))->column('root');

    $input = $root->textInput('path', 'old');
    foreach (['o', 'on', 'one'] as $text) {
        $input->simulateChange($text);
        $input->node->value = $text;
    }

    // The view heard of the first two while the third was typed.
    $input->setValue('o');
    expect($input->value())->toBe('one')->and($input->node->value)->toBe('one');
    $input->setValue('on');
    expect($input->value())->toBe('one')->and($input->node->value)->toBe('one');
    $input->setValue('one');
    expect($input->node->value)->toBe('one');

    // Once it has caught up, a value is the view's own, whatever was typed before.
    $input->setValue('on');
    expect($input->value())->toBe('on')->and($input->node->value)->toBe('on');

    // So is one that nobody typed, at any time.
    $input->simulateChange('onw');
    $input->simulateChange('onwa');
    $input->setValue('other');
    expect($input->value())->toBe('other')->and($input->node->value)->toBe('other');

    // What a library reports while the program sets a value was typed by nobody.
    $quietly = new ReflectionMethod($input, 'quietly');
    $quietly->invoke($input, function () use ($input): void {
        $input->simulateChange('');
        $input->simulateChange('set');
    });
    $input->setValue('');
    expect($input->value())->toBe('');
});
