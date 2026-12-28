<?php

use Surface\Toolkits\Kit;
use Surface\Toolkits\ToolkitAPI;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Contracts\Toolkits\UI\TKColumn;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\Transition;
use Surface\Contracts\Windowing\MixedFunctionWindow;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestTrash;
use Venusian\Topside\Tests\Fixtures\Toolkits\FakeHybridWindow;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestToolkitBridge;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

/**
 * A Kit on a window the test toolkit holds open, whose trash is the one given. No window comes on screen,
 * and nothing on the machine is moved.
 */
function trashKit(?TestTrash $trash): Kit
{
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();
    $toolkit = new TestToolkitBridge(test()->app);
    $toolkit->api()->trash = $trash;

    return $toolkit->kit(new FakeHybridWindow('main', $windowBridge));
}

it('hands a path to the toolkit\'s trash, and answers null when it is there', function () {
    $trash = new TestTrash();
    $kit = trashKit($trash);

    expect($kit->trash()->available())->toBeTrue()
        ->and($kit->trash()->put('/somewhere/a file.txt'))->toBeNull()
        ->and($trash->given)->toBe(['/somewhere/a file.txt'])
        ->and($kit->trash())->toBe($kit->trash())
        ->and(test()->app->make('log')->warnings)->toBe([]);
});

it('answers with the reason when the trash did not take it, and logs nothing of it', function () {
    $trash = new TestTrash();
    $trash->refuses = 'The disk has no trash.';
    $kit = trashKit($trash);

    expect($kit->trash()->put('/somewhere/secret.txt'))->toBe('The disk has no trash.')
        ->and(test()->app->make('log')->warnings)->toBe([]);
});

it('refuses a path that is not absolute before the trash is asked, and keeps it out of the log', function () {
    $trash = new TestTrash();
    $kit = trashKit($trash);

    expect($kit->trash()->put('secret/relative.txt'))->toBe('Its path is not an absolute one.')
        ->and($trash->given)->toBe([]);

    $warnings = test()->app->make('log')->warnings;
    expect($warnings)->toHaveCount(1)
        ->and(serialize($warnings))->not->toContain('secret');
});

it('moves nothing on a toolkit with no trash, says why, and logs it once', function () {
    $kit = trashKit(null);

    expect($kit->trash()->available())->toBeFalse()
        ->and($kit->trash()->put('/somewhere/a.txt'))->toBe('There is no trash to move it to.')
        ->and($kit->trash()->put('/somewhere/b.txt'))->toBe('There is no trash to move it to.')
        ->and(test()->app->make('log')->warnings)->toHaveCount(1);
});

it('has no trash by default, for a toolkit that has not taken it up', function () {
    $api = new class extends ToolkitAPI {
        public function mountRootContent(MixedFunctionWindow $window, TKColumn $content): void {}
        public function unmountRootContent(MixedFunctionWindow $window, TKColumn $content): void {}
        public function applyStyle(TKPrimitive $primitive, Style $style, Style $before): void {}
        public function beginTransition(TKPrimitive $primitive, Transition $transition, bool $appearing): void {}
        public function endTransition(TKPrimitive $primitive, bool $appeared): void {}
    };

    expect($api->trash())->toBeNull();
});
