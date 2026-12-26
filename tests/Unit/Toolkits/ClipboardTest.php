<?php

use Surface\Toolkits\Kit;
use Surface\Toolkits\ToolkitAPI;
use Surface\Toolkits\Views\Mount;
use Surface\Toolkits\Views\Component;
use Surface\Toolkits\Views\Elements\Label;
use Surface\Toolkits\Views\Elements\Element;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Contracts\Toolkits\UI\TKColumn;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\Transition;
use Surface\Contracts\Toolkits\Dialogs\OpenKind;
use Surface\Contracts\Toolkits\Dialogs\OpenRequest;
use Surface\Contracts\Windowing\MixedFunctionWindow;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestClipboard;
use Venusian\Topside\Tests\Fixtures\Toolkits\FakeHybridWindow;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestToolkitBridge;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

/**
 * A Kit on a window the test toolkit holds open, whose clipboard is the one given. No window comes on
 * screen, and the machine's clipboard is not touched.
 *
 * @return array{Kit, TestToolkitBridge}
 */
function clipboardKit(?TestClipboard $clipboard): array
{
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();
    $toolkit = new TestToolkitBridge(test()->app);
    $toolkit->api()->clipboard = $clipboard;

    return [$toolkit->kit(new FakeHybridWindow('main', $windowBridge)), $toolkit];
}

it('writes and reads text for a view', function () {
    $clipboard = new TestClipboard();
    [$kit] = clipboardKit($clipboard);
    $view = new class extends Component {
        public function render(): Element
        {
            return Label::make('A view');
        }
    };
    $view->mountedIn(new Mount(kit: $kit));

    expect($view->clipboard()->writeText("caf\u{E9}\r\n\ttwo"))->toBeTrue()
        ->and($view->clipboard()->readText())->toBe("caf\u{E9}\r\n\ttwo")
        ->and($clipboard->written)->toHaveCount(1)
        ->and(test()->app->make('log')->warnings)->toBe([]);
});

it('reads nothing until it is asked to', function () {
    $clipboard = new TestClipboard('from elsewhere');
    [$kit] = clipboardKit($clipboard);

    $handed = $kit->clipboard();
    $handed->writeText('mine');
    expect($clipboard->reads)->toBe(0);

    $handed->readText();
    expect($clipboard->reads)->toBe(1);
});

it('tells empty text from none', function () {
    [$kit] = clipboardKit(new TestClipboard());

    expect($kit->clipboard()->readText())->toBeNull()
        ->and($kit->clipboard()->writeText(''))->toBeTrue()
        ->and($kit->clipboard()->readText())->toBe('')
        ->and(test()->app->make('log')->warnings)->toBe([]);
});

it('refuses text that is not UTF-8 before the clipboard is touched, and keeps it out of the log', function () {
    $clipboard = new TestClipboard('kept');
    [$kit] = clipboardKit($clipboard);

    expect($kit->clipboard()->writeText("secret \xC3\x28"))->toBeFalse()
        ->and($clipboard->written)->toBe([])
        ->and($clipboard->text)->toBe('kept');

    $warnings = test()->app->make('log')->warnings;
    expect($warnings)->toHaveCount(1)
        ->and(serialize($warnings))->not->toContain('secret');
});

it('says when the library refused a write, and keeps the text out of the log', function () {
    $clipboard = new TestClipboard();
    $clipboard->takesText = false;
    [$kit] = clipboardKit($clipboard);

    expect($kit->clipboard()->writeText('secret'))->toBeFalse();

    $warnings = test()->app->make('log')->warnings;
    expect($warnings)->toHaveCount(1)
        ->and(serialize($warnings))->not->toContain('secret');
});

it('copies and pastes nothing on a toolkit with no clipboard, and logs it once', function () {
    [$kit] = clipboardKit(null);

    expect($kit->clipboard()->writeText('text'))->toBeFalse()
        ->and($kit->clipboard()->readText())->toBeNull()
        ->and($kit->clipboard()->readText())->toBeNull()
        ->and(test()->app->make('log')->warnings)->toHaveCount(1);
});

it('has defaults for a toolkit that has taken up neither the clipboard nor folders', function () {
    $api = new class extends ToolkitAPI {
        public function mountRootContent(MixedFunctionWindow $window, TKColumn $content): void {}
        public function unmountRootContent(MixedFunctionWindow $window, TKColumn $content): void {}
        public function applyStyle(TKPrimitive $primitive, Style $style, Style $before): void {}
        public function beginTransition(TKPrimitive $primitive, Transition $transition, bool $appearing): void {}
        public function endTransition(TKPrimitive $primitive, bool $appeared): void {}
    };

    expect($api->clipboard())->toBeNull()
        ->and($api->canOpen(new OpenRequest()))->toBeTrue()
        ->and($api->canOpen(new OpenRequest(several: true)))->toBeFalse()
        ->and($api->canOpen(new OpenRequest(choose: OpenKind::FOLDERS)))->toBeFalse()
        ->and($api->canOpen(new OpenRequest(choose: OpenKind::EITHER)))->toBeFalse();
});
