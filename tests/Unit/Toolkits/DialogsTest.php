<?php

use Surface\Contracts\Toolkits\Dialogs\Alert;
use Surface\Contracts\Toolkits\Dialogs\AlertStyle;
use Surface\Contracts\Toolkits\Dialogs\SaveRequest;
use Surface\Contracts\Toolkits\Mail\Windows\AlertAnswered;
use Surface\Contracts\Toolkits\Mail\Windows\SaveAnswered;
use Venusian\Topside\Tests\Fixtures\Toolkits\FakeHybridWindow;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestToolkitBridge;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

it('opens save and alert dialogs, invokes callbacks, posts mail, and supports browse()', function () {
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();
    $toolkitBridge = new TestToolkitBridge(test()->app);
    $window = new FakeHybridWindow('main', $windowBridge);
    $kit = $toolkitBridge->kit($window);

    $savedPath = 'unset';
    $toolkitBridge->api()->nextSaveAnswer = '/tmp/photo.jpg';
    $kit->saveFile(new SaveRequest('photo.jpg', 'Save Image'), function (SaveAnswered $answer) use (&$savedPath): void {
        $savedPath = $answer->path;
    });

    $cancelledPath = 'unset';
    $toolkitBridge->api()->nextSaveAnswer = null;
    $kit->saveFile(new SaveRequest('photo.jpg'), function (SaveAnswered $answer) use (&$cancelledPath): void {
        $cancelledPath = $answer->path;
    });

    $pickedButton = -1;
    $toolkitBridge->api()->nextAlertAnswer = 1;
    $kit->alert(new Alert('Discard changes?', 'Unsaved notes will be lost.', ['Keep', 'Discard'], default: 0, cancel: 0, style: AlertStyle::WARNING), function (AlertAnswered $answer) use (&$pickedButton): void {
        $pickedButton = $answer->button;
    });

    expect($savedPath)->toBe('/tmp/photo.jpg')
        ->and($cancelledPath)->toBeNull()
        ->and($pickedButton)->toBe(1)
        ->and($kit->browse('https://nasa.gov'))->toBeTrue()
        ->and($toolkitBridge->api()->openedLinks)->toBe(['https://nasa.gov']);

    $mail = $toolkitBridge->mailbox()->drain();
    expect($mail)->toHaveCount(3)
        ->and($mail[0])->toBeInstanceOf(SaveAnswered::class)
        ->and($mail[0]->path)->toBe('/tmp/photo.jpg')
        ->and($mail[1])->toBeInstanceOf(SaveAnswered::class)
        ->and($mail[1]->path)->toBeNull()
        ->and($mail[2])->toBeInstanceOf(AlertAnswered::class)
        ->and($mail[2]->button)->toBe(1);

    $window->close();
});
