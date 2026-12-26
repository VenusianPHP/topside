<?php

use Surface\Contracts\Toolkits\Dialogs\Alert;
use Surface\Contracts\Toolkits\Dialogs\AlertStyle;
use Surface\Contracts\Toolkits\Dialogs\OpenKind;
use Surface\Contracts\Toolkits\Dialogs\OpenRequest;
use Surface\Contracts\Toolkits\Dialogs\SaveRequest;
use Surface\Contracts\Toolkits\Mail\Windows\AlertAnswered;
use Surface\Contracts\Toolkits\Mail\Windows\OpenAnswered;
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

it('opens an open dialog with what was asked, hands back the file picked or null, and posts mail', function () {
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();
    $toolkitBridge = new TestToolkitBridge(test()->app);
    $window = new FakeHybridWindow('main', $windowBridge);
    $kit = $toolkitBridge->kit($window);

    $picked = 'unset';
    $toolkitBridge->api()->nextOpenAnswer = '/tmp/recording.json';
    $kit->openFile(new \Surface\Contracts\Toolkits\Dialogs\OpenRequest('Open a recording', '/tmp', ['json']), function (\Surface\Contracts\Toolkits\Mail\Windows\OpenAnswered $answer) use (&$picked): void {
        $picked = $answer->path;
    });

    $cancelled = 'unset';
    $toolkitBridge->api()->nextOpenAnswer = null;
    $kit->openFile(new \Surface\Contracts\Toolkits\Dialogs\OpenRequest(), function (\Surface\Contracts\Toolkits\Mail\Windows\OpenAnswered $answer) use (&$cancelled): void {
        $cancelled = $answer->path;
    });

    $asked = $toolkitBridge->api()->openRequests;

    expect($picked)->toBe('/tmp/recording.json')
        ->and($cancelled)->toBeNull()
        ->and($asked)->toHaveCount(2)
        ->and($asked[0]['request']->title)->toBe('Open a recording')
        ->and($asked[0]['request']->extensions)->toBe(['json'])
        ->and($asked[1]['request']->extensions)->toBe([]);

    $mail = $toolkitBridge->mailbox()->drain();
    expect($mail)->toHaveCount(2)
        ->and($mail[0])->toBeInstanceOf(\Surface\Contracts\Toolkits\Mail\Windows\OpenAnswered::class)
        ->and($mail[0]->path)->toBe('/tmp/recording.json')
        ->and($mail[1]->path)->toBeNull();

    // Asked for as before, it is one file, and the list holds that one or nothing.
    expect($asked[0]['request']->choose)->toBe(OpenKind::FILES)
        ->and($asked[0]['request']->several)->toBeFalse()
        ->and($mail[0]->paths)->toBe(['/tmp/recording.json'])
        ->and($mail[1]->paths)->toBe([]);

    $window->close();
});

it('hands back every folder or file picked, in order, with the first as the path', function () {
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();
    $toolkitBridge = new TestToolkitBridge(test()->app);
    $window = new FakeHybridWindow('main', $windowBridge);
    $kit = $toolkitBridge->kit($window);
    $heard = [];
    $hear = function (OpenAnswered $answer) use (&$heard): void {
        $heard[] = [$answer->path, $answer->paths];
    };

    $toolkitBridge->api()->nextOpenAnswer = ['/tmp/zeta', '/tmp/alpha'];
    $kit->openFile(new OpenRequest(choose: OpenKind::FOLDERS, several: true), $hear);
    $toolkitBridge->api()->nextOpenAnswer = ['/tmp/one'];
    $kit->openFile(new OpenRequest(choose: OpenKind::EITHER), $hear);
    $toolkitBridge->api()->nextOpenAnswer = null;
    $kit->openFile(new OpenRequest(choose: OpenKind::FOLDERS), $hear);

    $asked = array_map(
        static fn (array $one): array => [$one['request']->choose, $one['request']->several],
        $toolkitBridge->api()->openRequests,
    );

    expect($heard)->toBe([['/tmp/zeta', ['/tmp/zeta', '/tmp/alpha']], ['/tmp/one', ['/tmp/one']], [null, []]])
        ->and($asked)->toBe([[OpenKind::FOLDERS, true], [OpenKind::EITHER, false], [OpenKind::FOLDERS, false]])
        ->and($toolkitBridge->mailbox()->drain())->toEqual([
            new OpenAnswered('main', '/tmp/zeta', ['/tmp/zeta', '/tmp/alpha']),
            new OpenAnswered('main', '/tmp/one'),
            new OpenAnswered('main', null),
        ]);

    $window->close();
});

it('opens nothing a toolkit cannot ask for: answered as cancelled, and logged once for each kind', function () {
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();
    $toolkitBridge = new TestToolkitBridge(test()->app);
    $window = new FakeHybridWindow('main', $windowBridge);
    $kit = $toolkitBridge->kit($window);
    $toolkitBridge->api()->opensFolders = false;
    $heard = [];
    $hear = function (OpenAnswered $answer) use (&$heard): void {
        $heard[] = $answer->paths;
    };

    $kit->openFile(new OpenRequest(choose: OpenKind::FOLDERS), $hear);
    $kit->openFile(new OpenRequest(choose: OpenKind::FOLDERS), $hear);
    $kit->openFile(new OpenRequest(several: true), $hear);

    expect($heard)->toBe([[], [], []])
        ->and($toolkitBridge->api()->openRequests)->toBe([])
        ->and($toolkitBridge->mailbox()->drain())->toHaveCount(3)
        ->and(test()->app->make('log')->warnings)->toHaveCount(2);

    // One file is what every toolkit's dialog can ask for.
    $kit->openFile(new OpenRequest(), $hear);
    expect($heard[3])->toBe(['/tmp/opened.txt'])
        ->and(test()->app->make('log')->warnings)->toHaveCount(2);

    $window->close();
});
