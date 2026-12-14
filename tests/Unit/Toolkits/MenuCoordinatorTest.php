<?php

use Surface\Toolkits\Menus\About;
use Surface\Toolkits\Menus\Item;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\Menus\Choice;
use Surface\Toolkits\Menus\Toggle;
use Surface\Toolkits\Menus\MenuBar;
use Surface\Toolkits\Menus\Shortcut;
use Surface\Toolkits\Menus\Separator;
use Surface\Toolkits\Menus\StandardItem;
use Surface\Contracts\Toolkits\Menus\ShortcutKey;
use Surface\Contracts\Toolkits\Menus\StandardKind;
use Surface\Contracts\Toolkits\Exceptions\MenuException;
use Surface\Contracts\Toolkits\Mail\QuitRequested;
use Surface\Contracts\Toolkits\Mail\Menus\MenuItemClicked;
use Surface\Contracts\Toolkits\Mail\Menus\MenuItemToggled;
use Surface\Contracts\Toolkits\Mail\Menus\MenuOptionChosen;
use Surface\Contracts\Windowing\WindowBridge;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Windowing\MixedFunctionWindow;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Surface\Contracts\Drawing\DrawingSurface;
use Venusian\Topside\Tests\Fixtures\Toolkits\FakeHybridWindow;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestToolkitBridge;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

function makeHybridWindow(string $name, TestWindowBridge $bridge): MixedFunctionWindow
{
    return new FakeHybridWindow($name, $bridge);
}

function sampleDefaultBar(): MenuBar
{
    return MenuBar::make(
        Menu::make(
            'App',
            StandardItem::about(),
            Separator::make(),
            StandardItem::hide(),
            StandardItem::quit(),
        ),
        Menu::make(
            'File',
            Item::make('New', 'file.new')->shortcut('Primary+N'),
            Item::make('Disabled', 'file.disabled')->disabled(),
            Separator::make(),
            Toggle::make('Word Wrap', 'view.wrap', false)->shortcut('Alt+Z'),
            Choice::make('view.theme', ['light' => 'Light', 'dark' => 'Dark'], 'light'),
        ),
    );
}

it('validates Menu DTOs and shortcuts cleanly', function () {
    $shortcut = Shortcut::of('Primary+Shift+S');

    expect($shortcut->key)->toBe(ShortcutKey::S)
        ->and($shortcut->primary)->toBeTrue()
        ->and($shortcut->shift)->toBeTrue()
        ->and($shortcut->toSpec())->toBe('Primary+Shift+S')
        ->and(StandardItem::hide()->shownOn(true))->toBeTrue()
        ->and(StandardItem::hide()->shownOn(false))->toBeFalse()
        ->and(StandardItem::quit()->standard)->toBe(StandardKind::QUIT);

    expect(fn() => Shortcut::of('S'))->toThrow(MenuException::class);
    expect(fn() => Choice::make('empty', []))->toThrow(MenuException::class);
    expect(fn() => Choice::make('bad', ['a' => 'A'], 'z'))->toThrow(MenuException::class);
});

it('bootstraps main with default menu, swaps by alias and MenuBar, and handles macOS focus-swap and unfocused fallback', function () {
    $default = sampleDefaultBar();
    $editor = MenuBar::make(Menu::make('Editor', Item::make('Format', 'editor.format')));
    $custom = MenuBar::make(Menu::make('Custom', Item::make('Run', 'custom.run')));

    test()->app['config']['ui-toolkits.menus.default'] = $default;
    test()->app['config']['ui-toolkits.menus.aliases'] = ['editor' => $editor];

    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();

    $toolkitBridge = new TestToolkitBridge(test()->app, mac: true);
    $coordinator = $toolkitBridge->menuCoordinator();

    $main = makeHybridWindow('main', $windowBridge);
    $secondary = makeHybridWindow('inspector', $windowBridge);

    $mainKit = $toolkitBridge->kit($main);
    $secondaryKit = $toolkitBridge->kit($secondary);

    // Both windows start mapped to the default menu bar; unfocused fallback is shown until focus arrives.
    expect($mainKit->menu())->toBe($default)
        ->and($secondaryKit->menu())->toBe($default)
        ->and($coordinator->isShowingUnfocused())->toBeTrue()
        ->and($coordinator->activeBar())->toBe($default)
        ->and($toolkitBridge->unfocusedMenuBar->showCount)->toBeGreaterThanOrEqual(1);

    // Focusing main shows main's bar.
    $mainKit->gainedFocus();
    expect($coordinator->shownWindow())->toBe('main')
        ->and($coordinator->isShowingUnfocused())->toBeFalse()
        ->and($toolkitBridge->menuBars['main']->showCount)->toBe(1);

    // Runtime swap on focused window updates native bar immediately.
    $mainKit->setMenu('editor');
    expect($mainKit->menu())->toBe($editor)
        ->and($coordinator->activeBar())->toBe($editor)
        ->and($toolkitBridge->menuBars['main']->showCount)->toBe(2);

    // Runtime swap on unfocused window updates its mapped bar without stealing focus.
    $secondaryKit->setMenu($custom);
    expect($secondaryKit->menu())->toBe($custom)
        ->and($coordinator->shownWindow())->toBe('main')
        ->and($toolkitBridge->menuBars['inspector']->showCount)->toBe(0);

    // Focusing inspector swaps macOS menu bar to inspector's custom bar.
    $secondaryKit->gainedFocus();
    expect($coordinator->shownWindow())->toBe('inspector')
        ->and($coordinator->activeBar())->toBe($custom)
        ->and($toolkitBridge->menuBars['inspector']->showCount)->toBe(1);

    // Losing focus falls back to the unfocused default menu bar.
    $secondaryKit->lostFocus();
    expect($coordinator->isShowingUnfocused())->toBeTrue()
        ->and($coordinator->activeBar())->toBe($default);

    // Closing a window releases its native menu bar.
    $main->close();
    expect($toolkitBridge->menuBars['main']->released)->toBeTrue();
    $secondary->close();
    expect($toolkitBridge->menuBars['inspector']->released)->toBeTrue();
});

it('displays independent per-window menu bars on Linux without focus stealing', function () {
    $default = sampleDefaultBar();
    $minimal = MenuBar::make(Menu::make('Minimal', Item::make('Close', 'win.close')));

    test()->app['config']['ui-toolkits.menus.default'] = $default;
    test()->app['config']['ui-toolkits.menus.aliases'] = ['minimal' => $minimal];

    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();

    $toolkitBridge = new TestToolkitBridge(test()->app, mac: false);

    $first = makeHybridWindow('main', $windowBridge);
    $second = makeHybridWindow('tools', $windowBridge);

    $firstKit = $toolkitBridge->kit($first);
    $secondKit = $toolkitBridge->kit($second);

    expect($toolkitBridge->unfocusedMenuBar)->toBeNull()
        ->and($toolkitBridge->menuBars['main']->showCount)->toBe(1)
        ->and($toolkitBridge->menuBars['tools']->showCount)->toBe(1);

    $secondKit->setMenu('minimal');
    expect($firstKit->menu())->toBe($default)
        ->and($secondKit->menu())->toBe($minimal)
        ->and($toolkitBridge->menuBars['tools']->showCount)->toBe(2)
        ->and($toolkitBridge->menuBars['main']->showCount)->toBe(1);

    $first->close();
    $second->close();
});

it('posts mail-only actions for click, toggle, choice, and quit while ignoring disabled items', function () {
    test()->app['config']['ui-toolkits.menus.default'] = sampleDefaultBar();

    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();

    $toolkitBridge = new TestToolkitBridge(test()->app, mac: true);
    $main = makeHybridWindow('main', $windowBridge);
    $kit = $toolkitBridge->kit($main);

    $native = $toolkitBridge->menuBars['main'];

    $native->trigger('file.new');
    $native->trigger('file.disabled');
    $native->trigger('view.wrap');
    $native->trigger('view.theme', 'dark');
    $native->trigger('standard.quit');

    $mail = $toolkitBridge->mailbox()->drain();

    expect($mail)->toHaveCount(4)
        ->and($mail[0])->toEqual(new MenuItemClicked('main', 'file.new'))
        ->and($mail[1])->toEqual(new MenuItemToggled('main', 'view.wrap', true))
        ->and($mail[2])->toEqual(new MenuOptionChosen('main', 'view.theme', 'dark'))
        ->and($mail[3])->toEqual(new QuitRequested('main'));

    // Toggle and choice states were updated on the window's mapped bar.
    expect($kit->menu()->findById('view.wrap')->checked)->toBeTrue()
        ->and($kit->menu()->findById('view.theme')->selected)->toBe('dark');

    $main->close();
});

it('supports Menu::application, About::panel, PASTE_AND_MATCH_STYLE, and StandardItem::editMenu', function () {
    $bar = MenuBar::make(
        Menu::application(
            About::panel('Stargazer', '0.11.0'),
            Separator::make(),
            StandardItem::preferences(),
            StandardItem::quit(),
        ),
        Menu::make('File', Item::make('Open', 'file.open')),
        StandardItem::editMenu()->items(StandardItem::pasteAndMatchStyle()),
    );

    expect(StandardKind::PASTE_AND_MATCH_STYLE->isMacOnly())->toBeTrue()
        ->and(StandardItem::pasteAndMatchStyle()->shownOn(true))->toBeTrue()
        ->and(StandardItem::pasteAndMatchStyle()->shownOn(false))->toBeFalse();

    $macBar = $bar->forPlatform(true, 'Stargazer');
    expect($macBar->menus()[0]->title)->toBe('Stargazer')
        ->and($macBar->menus()[0]->application)->toBeTrue();

    $linuxBar = $bar->forPlatform(false, 'Stargazer');
    $titles = array_map(static fn(Menu $m): string => $m->title, $linuxBar->menus());
    expect($titles)->toBe(['File', 'Edit', 'Help'])
        ->and($linuxBar->menus()[0]->items[count($linuxBar->menus()[0]->items) - 1])->toBeInstanceOf(StandardItem::class)
        ->and($linuxBar->menus()[1]->items[count($linuxBar->menus()[1]->items) - 1])->toBeInstanceOf(StandardItem::class)
        ->and($linuxBar->menus()[2]->items[0])->toBeInstanceOf(About::class);

    test()->app['config']['ui-toolkits.menus.default'] = $bar;
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();
    $toolkitBridge = new TestToolkitBridge(test()->app, mac: true);
    $main = makeHybridWindow('main', $windowBridge);
    $toolkitBridge->kit($main);

    $toolkitBridge->menuBars['main']->trigger('standard.about');
    expect($toolkitBridge->api()->aboutPanels)->toHaveCount(1)
        ->and($toolkitBridge->api()->aboutPanels[0]['name'])->toBe('Stargazer')
        ->and($toolkitBridge->api()->aboutPanels[0]['version'])->toBe('0.11.0');

    $main->close();
});
