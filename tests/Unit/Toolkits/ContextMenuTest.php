<?php

use Surface\Toolkits\Kit;
use Surface\Toolkits\ToolkitAPI;
use Surface\Toolkits\Menus\Item;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\Menus\About;
use Surface\Toolkits\Menus\Choice;
use Surface\Toolkits\Menus\Toggle;
use Surface\Toolkits\Menus\MenuBar;
use Surface\Toolkits\Menus\Separator;
use Surface\Toolkits\Menus\StandardItem;
use Surface\Toolkits\Views\Mount;
use Surface\Toolkits\Views\Component;
use Surface\Toolkits\Views\Elements\Label;
use Surface\Toolkits\Views\Elements\Element;
use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Input\PointerButton;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Contracts\Toolkits\UI\TKColumn;
use Surface\Contracts\Toolkits\UI\CanvasEvent;
use Surface\Contracts\Toolkits\UI\Transition;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\Mail\WindowClosed;
use Surface\Contracts\Toolkits\Mail\QuitRequested;
use Surface\Contracts\Toolkits\Mail\Views\CanvasPressed;
use Surface\Contracts\Toolkits\Mail\Views\CanvasReleased;
use Surface\Contracts\Toolkits\Mail\Menus\MenuItemClicked;
use Surface\Contracts\Toolkits\Mail\Menus\MenuItemToggled;
use Surface\Contracts\Toolkits\Mail\Menus\MenuOptionChosen;
use Surface\Contracts\Toolkits\Mail\Menus\ContextMenuClosed;
use Surface\Contracts\Toolkits\Exceptions\MenuException;
use Surface\Contracts\Toolkits\Exceptions\ViewException;
use Surface\Contracts\Windowing\MixedFunctionWindow;
use Venusian\Topside\Tests\Fixtures\Toolkits\FakeHybridWindow;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestToolkitBridge;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

/**
 * A Kit on a window the test toolkit holds open, with its toolkit bridge. No window comes on screen.
 *
 * @return array{Kit, TestToolkitBridge, FakeHybridWindow}
 */
function contextMenuKit(): array
{
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();
    $toolkit = new TestToolkitBridge(test()->app, mac: true);
    $window = new FakeHybridWindow('main', $windowBridge);

    return [$toolkit->kit($window), $toolkit, $window];
}

function rowMenu(): Menu
{
    return Menu::make(
        'Row',
        Item::make('Open', 'row.open')->shortcut('Primary+O'),
        Item::make('Delete', 'row.delete')->disabled(),
        Separator::make(),
        Toggle::make('Marked', 'row.marked', true),
        Menu::make('Sort', Choice::make('row.sort', ['name' => 'Name', 'date' => 'Date'], 'name')),
        About::panel('A program', '1.0'),
        StandardItem::quit(),
    );
}

it('hands the toolkit the menu and its point, and posts what the menu bar posts, then that it closed', function (
    string $id, ?string $option, object $mail, bool|string|null $value,
) {
    [$kit, $toolkit] = contextMenuKit();
    $label = $kit->column('root')->label('row', 'Row 1');
    $menu = rowMenu();
    $heard = [];

    $kit->contextMenu($label, $menu, 4.5, 12.0, function (ContextMenuClosed $closed) use (&$heard): void {
        $heard[] = $closed;
    });

    $asked = $toolkit->api()->contextMenus;
    expect($asked)->toHaveCount(1)
        ->and([$asked[0]['on'], $asked[0]['menu'], $asked[0]['x'], $asked[0]['y']])->toBe([$label, $menu, 4.5, 12.0])
        ->and($heard)->toBe([])
        ->and($toolkit->mailbox()->drain())->toBe([]);

    $toolkit->api()->answerContextMenu($id, $option);
    // A library that says it twice is heard once.
    $toolkit->api()->answerContextMenu($id, $option);

    $closed = new ContextMenuClosed('main', 'root.row', $label->uuid(), $id, $value);
    expect($heard)->toEqual([$closed])
        ->and($toolkit->mailbox()->drain())->toEqual([$mail, $closed])
        ->and($toolkit->api()->aboutPanels)->toHaveCount($id === 'standard.about' ? 1 : 0);
})->with([
    'an item' => ['row.open', null, new MenuItemClicked('main', 'row.open'), null],
    'a toggle, with its new state' => ['row.marked', null, new MenuItemToggled('main', 'row.marked', false), false],
    'a choice in a submenu' => ['row.sort', 'date', new MenuOptionChosen('main', 'row.sort', 'date'), 'date'],
    'the about panel' => ['standard.about', null, new MenuItemClicked('main', 'standard.about'), null],
    'quit' => ['standard.quit', null, new QuitRequested('main'), null],
]);

it('says the menu closed with nothing chosen, for a disabled or unknown item as well', function (?string $id, ?string $option) {
    [$kit, $toolkit] = contextMenuKit();
    $label = $kit->column('root')->label('row', 'Row 1');

    $kit->contextMenu($label, rowMenu(), 0.0, 0.0);
    $toolkit->api()->answerContextMenu($id, $option);

    expect($toolkit->mailbox()->drain())->toEqual([new ContextMenuClosed('main', 'root.row', $label->uuid())]);
})->with([
    'nothing' => [null, null],
    'a disabled item' => ['row.delete', null],
    'an item it has not' => ['row.rename', null],
    'an option it has not' => ['row.sort', 'size'],
]);

it('leaves the menu bar as it is, though an item in it has the same id', function () {
    test()->app['config']['ui-toolkits.menus.default'] = MenuBar::make(Menu::make('View', Toggle::make('Marked', 'row.marked', true)));
    [$kit, $toolkit] = contextMenuKit();

    $kit->contextMenu($kit->column('root'), rowMenu(), 0.0, 0.0);
    $toolkit->api()->answerContextMenu('row.marked');

    expect($kit->menu()->findById('row.marked')->checked)->toBeTrue();
});

it('answers with nothing chosen on a toolkit that has no context menu, and logs it once', function () {
    [$kit, $toolkit] = contextMenuKit();
    $toolkit->api()->hasContextMenus = false;
    $label = $kit->column('root')->label('row', 'Row 1');
    $heard = [];

    foreach ([1, 2] as $_) {
        $kit->contextMenu($label, rowMenu(), 0.0, 0.0, function (ContextMenuClosed $closed) use (&$heard): void {
            $heard[] = $closed->id;
        });
    }

    expect($heard)->toBe([null, null])
        ->and($toolkit->mailbox()->drain())->toHaveCount(2)
        ->and(test()->app->make('log')->warnings)->toHaveCount(1);
});

it('has a default for a toolkit that has not taken it up', function () {
    $api = new class extends ToolkitAPI {
        public function mountRootContent(MixedFunctionWindow $window, TKColumn $content): void {}
        public function unmountRootContent(MixedFunctionWindow $window, TKColumn $content): void {}
        public function applyStyle(TKPrimitive $primitive, Style $style, Style $before): void {}
        public function beginTransition(TKPrimitive $primitive, Transition $transition, bool $appearing): void {}
        public function endTransition(TKPrimitive $primitive, bool $appeared): void {}
    };
    [$kit] = contextMenuKit();
    $answered = 0;

    $opened = $api->showContextMenu($kit->column('root'), rowMenu(), 0.0, 0.0, function () use (&$answered): void {
        $answered++;
    });
    $api->closeContextMenu();

    expect($opened)->toBeFalse()->and($answered)->toBe(0);
});

it('refuses a menu with nothing to show', function () {
    [$kit, $toolkit] = contextMenuKit();

    $kit->contextMenu($kit->column('root'), Menu::make('Empty', Separator::make()), 0.0, 0.0);

    expect($toolkit->api()->contextMenus)->toBe([])
        ->and($toolkit->mailbox()->drain())->toHaveCount(1)
        ->and(test()->app->make('log')->warnings)->toHaveCount(1);
});

it('closes the menu that is open when another is asked for, and answers it with nothing chosen', function () {
    [$kit, $toolkit] = contextMenuKit();
    $root = $kit->column('root');
    [$first, $second] = [$root->label('first', '1'), $root->label('second', '2')];
    $heard = [];
    $hear = function (ContextMenuClosed $closed) use (&$heard): void {
        $heard[] = [$closed->path, $closed->id];
    };

    $kit->contextMenu($first, rowMenu(), 0.0, 0.0, $hear);
    $kit->contextMenu($second, rowMenu(), 0.0, 0.0, $hear);

    expect($toolkit->api()->closedContextMenus)->toBe(1)
        ->and($heard)->toBe([['root.first', null]]);

    // The library says the first one closed after the second was asked for: it has been answered.
    ($toolkit->api()->contextMenus[0]['answered'])('row.open');
    expect($heard)->toHaveCount(1);

    $toolkit->api()->answerContextMenu('row.open');
    expect($heard)->toBe([['root.first', null], ['root.second', 'row.open']]);
});

it('closes the menu and says nothing when the program takes its primitive or its window away', function (Closure $away, array $mail) {
    [$kit, $toolkit, $window] = contextMenuKit();
    $box = $kit->column('root')->column('box');
    $label = $box->label('row', 'Row 1');
    $answered = 0;

    $kit->contextMenu($label, rowMenu(), 0.0, 0.0, function () use (&$answered): void {
        $answered++;
    });
    $away($box, $window);
    $toolkit->api()->answerContextMenu('row.open');

    expect($toolkit->api()->closedContextMenus)->toBe(1)
        ->and($answered)->toBe(0)
        ->and(array_map(static fn (object $piece): string => $piece::class, $toolkit->mailbox()->drain()))->toBe($mail);

    $kit->contextMenu($label, rowMenu(), 0.0, 0.0);
    expect($toolkit->api()->contextMenus)->toHaveCount(1);
})->with([
    'what it is in is removed' => [fn (TKPrimitive $box) => $box->remove(), []],
    'the window closes' => [fn (TKPrimitive $box, FakeHybridWindow $window) => $window->close(), [WindowClosed::class]],
]);

it('lets go of the button a canvas was pressed with, whose release the menu took', function () {
    [$kit, $toolkit] = contextMenuKit();
    $canvas = $kit->column('root')->canvas('stage');
    $canvas->listen(CanvasEvent::PRESS, CanvasEvent::RELEASE, CanvasEvent::MOVE);
    $none = new Modifiers();
    $of = ['main', 'root.stage', $canvas->uuid()];
    $toolkit->mailbox()->drain();

    $canvas->simulatePress(PointerButton::RIGHT, 5.0, 6.0, 1, $none);
    $kit->contextMenu($canvas, rowMenu(), 5.0, 6.0);
    $toolkit->api()->answerContextMenu(null);

    expect($toolkit->mailbox()->drain())->toEqual([
        new CanvasPressed(...[...$of, 5.0, 6.0, PointerButton::RIGHT, 1, $none]),
        new CanvasReleased(...[...$of, 5.0, 6.0, PointerButton::RIGHT, 1, $none]),
        new ContextMenuClosed(...$of),
    ]);

    $canvas->simulateMove(9.0, 9.0, $none);
    expect($toolkit->mailbox()->drain()[0]->buttons)->toBe([]);

    // One whose release did come is not let go of twice.
    $canvas->simulatePress(PointerButton::RIGHT, 5.0, 6.0, 1, $none);
    $canvas->simulateRelease(PointerButton::RIGHT, 5.0, 6.0, $none);
    $kit->contextMenu($canvas, rowMenu(), 5.0, 6.0);
    $toolkit->api()->answerContextMenu(null);
    expect($toolkit->mailbox()->drain())->toHaveCount(3);
});

it('opens on a primitive a view names, and refuses a name it cannot tell', function () {
    [$kit, $toolkit] = contextMenuKit();
    $root = $kit->column('root');
    $left = $root->column('left');
    $stage = $left->label('stage', 'Left');
    $only = $left->label('only', 'Once');
    $root->column('right')->label('stage', 'Right');
    $view = new class extends Component {
        public function render(): Element
        {
            return Label::make('A view');
        }
    };
    $view->mountedIn(new Mount(kit: $kit));

    $view->contextMenu(rowMenu(), 'only', 1.0, 2.0);
    $view->contextMenu(rowMenu(), 'left.stage', 3.0, 4.0);

    expect(array_column($toolkit->api()->contextMenus, 'on'))->toBe([$only, $stage])
        ->and(fn () => $view->contextMenu(rowMenu(), 'stage', 0.0, 0.0))->toThrow(ViewException::class, 'root.left.stage, root.right.stage')
        ->and(fn () => $view->contextMenu(rowMenu(), 'tage', 0.0, 0.0))->toThrow(ViewException::class, 'has no primitive [tage]');
});

it('refuses a primitive of another window, and what is not a menu', function () {
    [$kit, $toolkit, $window] = contextMenuKit();
    $other = $toolkit->kit(new FakeHybridWindow('other', $window->bridge()));

    expect(fn () => $kit->contextMenu($other->column('root'), rowMenu(), 0.0, 0.0))->toThrow(MenuException::class, 'is not in window [main]')
        ->and(fn () => $kit->contextMenu($kit->column('root'), Separator::make(), 0.0, 0.0))->toThrow(MenuException::class, 'is a Menu');
});
