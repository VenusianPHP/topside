<?php

use Surface\Toolkits\View;
use Surface\Toolkits\Menus\Item;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\Menus\MenuBar;
use Surface\Toolkits\Views\Component;
use Surface\Toolkits\Views\Elements\Label;
use Surface\Toolkits\Views\Elements\Column;
use Surface\Toolkits\Views\Elements\Element;
use Surface\Toolkits\Navigation\Visit;
use Surface\Toolkits\Navigation\Navigator;
use Surface\Toolkits\Navigation\ToolkitPageRoute as Route;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Toolkits\Exceptions\ToolkitException;
use Surface\Contracts\Windowing\WindowBridge;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Windowing\MixedFunctionWindow;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Venusian\Topside\Tests\Fixtures\Toolkits\FakeHybridWindow;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestLabel;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestToolkitBridge;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

function makeNavWindow(string $name, TestWindowBridge $bridge): MixedFunctionWindow
{
    return new FakeHybridWindow($name, $bridge);
}

class NavTestHomeView extends Component
{
    public string $heading = 'Home';

    public function menu(MenuBar $bar): MenuBar
    {
        return $bar->with(Menu::make('ViewLayer', Item::make('Refresh', 'view.refresh')));
    }

    public function render(): Element
    {
        return Column::make()->name('page')->with(
            Label::make($this->heading)->name('heading'),
        );
    }
}

class NavTestDetailView extends Component
{
    public string $slug = '';

    public function render(): Element
    {
        return Column::make()->name('page')->with(
            Label::make("Detail: {$this->slug}")->name('heading'),
        );
    }
}

class NavTestController
{
    public function __construct(
        private readonly Navigator $navigator,
    ) {}

    public function home(): void
    {
        $this->navigator->setPageMenu(
            fn(MenuBar $bar): MenuBar => $bar->with(Menu::make('PageLayer', Item::make('Save', 'page.save'))),
        );
        $this->navigator->render(NavTestHomeView::class, ['heading' => 'Welcome']);
    }

    public function detail(string $slug): void
    {
        $this->navigator->render(NavTestDetailView::class, ['slug' => $slug]);
    }

    public function viewed(string $slug): void
    {
        View::render(NavTestDetailView::class, ['slug' => $slug]);
    }
}

afterEach(function () {
    Route::clear();
});

it('registers routes with grouped middleware in outermost-first order and rejects unknown routes', function () {
    Route::middleware('outer')->group(function () {
        Route::middleware('inner')->group(function () {
            Route::get('secret', [NavTestController::class, 'home'])->middleware('leaf');
        });
    });

    expect(Route::named('secret')->middlewareGiven())->toBe(['outer', 'inner', 'leaf']);
    expect(fn() => Route::find('missing'))->toThrow(InvalidArgumentException::class);
});

it('navigates with history, runs Voyager Pipeline middleware, injects Navigator into Mount, and refreshes layered menus once', function () {
    $default = MenuBar::make(Menu::make('WindowLayer', Item::make('New', 'win.new')));
    test()->app['config']['ui-toolkits.menus.default'] = $default;

    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();

    $toolkitBridge = new TestToolkitBridge(test()->app, mac: true);
    $window = makeNavWindow('main', $windowBridge);
    $kit = $toolkitBridge->kit($window);
    $kit->gainedFocus();

    $trace = [];
    Route::middleware(function (Visit $visit, Closure $next) use (&$trace) {
        $trace[] = "outer:{$visit->name}";

        return $next($visit);
    })->group(function () use (&$trace) {
        Route::get('home', [NavTestController::class, 'home'])
            ->menu(fn(MenuBar $bar): MenuBar => $bar->with(Menu::make('RouteLayer', Item::make('Go', 'route.go'))))
            ->middleware(function (Visit $visit, Closure $next) use (&$trace) {
                $trace[] = "leaf:{$visit->name}";

                return $next($visit);
            });

        Route::get('detail', [NavTestController::class, 'detail']);
    });

    $syncsBefore = $toolkitBridge->menuBars['main']->syncCount;

    $navigator = new Navigator(test()->app);
    test()->app->registerInstance(Navigator::class, $navigator);
    $navigator->attach($kit);
    $navigator->go('home');

    // Middleware ran outermost first, then leaf.
    expect($trace)->toBe(['outer:home', 'leaf:home'])
        ->and($navigator->current())->toBe('home')
        ->and($navigator->canGoBack())->toBeFalse()
        ->and($navigator->canGoForward())->toBeFalse();

    // Native menu bar synced exactly ONCE during navigation (single-pass hold),
    // with all four layers composed: WindowLayer -> RouteLayer -> PageLayer -> ViewLayer.
    $titles = array_map(static fn(Menu $m): string => $m->title, $kit->menu()->menus());
    expect($toolkitBridge->menuBars['main']->syncCount)->toBe($syncsBefore + 1)
        ->and($titles)->toBe(['WindowLayer', 'RouteLayer', 'PageLayer', 'ViewLayer']);

    // Component received its window's navigation via Mount and rendered into Kit's root column.
    /** @var TestLabel $heading */
    $heading = $kit->content()->find('page.heading');
    expect($heading->text())->toBe('Welcome')
        ->and($navigator->mountedView()->component->navigator())->toBe($navigator->window('main'));

    // Navigating to another route records history, drops previous route/page menus, and renders new view.
    $navigator->go('detail', ['slug' => 'venus']);
    $detailTitles = array_map(static fn(Menu $m): string => $m->title, $kit->menu()->menus());

    expect($navigator->current())->toBe('detail')
        ->and($navigator->canGoBack())->toBeTrue()
        ->and($navigator->canGoForward())->toBeFalse()
        ->and($detailTitles)->toBe(['WindowLayer'])
        ->and($kit->content()->find('page.heading')->text())->toBe('Detail: venus');

    // Back and forward replay history with original args.
    $navigator->back();
    expect($navigator->current())->toBe('home')
        ->and($navigator->canGoBack())->toBeFalse()
        ->and($navigator->canGoForward())->toBeTrue()
        ->and($kit->content()->find('page.heading')->text())->toBe('Welcome');

    $navigator->forward();
    expect($navigator->current())->toBe('detail')
        ->and($navigator->canGoBack())->toBeTrue()
        ->and($navigator->canGoForward())->toBeFalse()
        ->and($kit->content()->find('page.heading')->text())->toBe('Detail: venus');

    $window->close();
});

it('allows route middleware to short-circuit before the controller runs', function () {
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();

    $toolkitBridge = new TestToolkitBridge(test()->app);
    $window = makeNavWindow('main', $windowBridge);
    $kit = $toolkitBridge->kit($window);

    $controllerRan = false;
    Route::get('blocked', [NavTestController::class, 'home'])
        ->middleware(function (Visit $visit, Closure $next) use (&$controllerRan): void {
            // Short-circuit: do not call $next($visit).
            $visit->navigator->render(NavTestDetailView::class, ['slug' => 'denied']);
        });

    $navigator = new Navigator(test()->app);
    test()->app->registerInstance(Navigator::class, $navigator);
    $navigator->attach($kit);
    $navigator->go('blocked');

    expect($controllerRan)->toBeFalse()
        ->and($navigator->current())->toBe('blocked')
        ->and($kit->content()->find('page.heading')->text())->toBe('Detail: denied');

    $window->close();
});

it('navigates the window it is told to, means the opening window when told none, and the primary outside an opening', function () {
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();

    $toolkitBridge = new TestToolkitBridge(test()->app);
    $main = makeNavWindow('main', $windowBridge);
    $tools = makeNavWindow('tools', $windowBridge);
    $mainKit = $toolkitBridge->kit($main);
    $toolsKit = $toolkitBridge->kit($tools);

    Route::get('home', [NavTestController::class, 'home']);
    Route::get('detail', [NavTestController::class, 'detail']);

    $navigator = new Navigator(test()->app);
    test()->app->registerInstance(Navigator::class, $navigator);

    // Attaching the same Kit twice hands back the navigation it already has.
    $mainNavigation = $navigator->attach($mainKit);
    expect($navigator->attach($mainKit))->toBe($mainNavigation);
    $navigator->attach($toolsKit);

    // No window named, nothing opening: the primary window.
    $navigator->go('home');
    expect($navigator->current())->toBe('home')
        ->and($navigator->current('tools'))->toBeNull()
        ->and($mainKit->content()->find('page.heading')->text())->toBe('Welcome')
        ->and($toolsKit->content())->toBeNull();

    // A window named: its controller names none, and renders into the window being opened.
    $navigator->go('detail', ['slug' => 'venus'], 'tools');
    expect($navigator->current('tools'))->toBe('detail')
        ->and($navigator->current())->toBe('home')
        ->and($toolsKit->content()->find('page.heading')->text())->toBe('Detail: venus')
        ->and($mainKit->content()->find('page.heading')->text())->toBe('Welcome');

    // A view navigates the window it is mounted in, with no route opening.
    $navigator->mountedView('tools')->component->navigator()->go('home');
    expect($navigator->current('tools'))->toBe('home')
        ->and($navigator->canGoBack('tools'))->toBeTrue()
        ->and($navigator->canGoBack())->toBeFalse()
        ->and($toolsKit->content()->find('page.heading')->text())->toBe('Welcome');

    // A closed window's navigation is dropped; the other window keeps its own.
    $tools->close();
    expect($navigator->attached('tools'))->toBeFalse()
        ->and($navigator->mountedView('tools'))->toBeNull()
        ->and(fn() => $navigator->go('home', window: 'tools'))->toThrow(ToolkitException::class)
        ->and($navigator->current())->toBe('home');

    $main->close();
});

it('renders through View into the window whose route is opening', function () {
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();

    $toolkitBridge = new TestToolkitBridge(test()->app);
    $main = makeNavWindow('main', $windowBridge);
    $tools = makeNavWindow('tools', $windowBridge);
    $mainKit = $toolkitBridge->kit($main);
    $toolsKit = $toolkitBridge->kit($tools);

    Route::get('viewed', [NavTestController::class, 'viewed']);

    $navigator = new Navigator(test()->app);
    test()->app->registerInstance(Navigator::class, $navigator);
    $navigator->attach($mainKit);
    $navigator->attach($toolsKit);
    View::serve(test()->app);

    $navigator->go('viewed', ['slug' => 'mars'], 'tools');
    expect($toolsKit->content()->find('page.heading')->text())->toBe('Detail: mars')
        ->and($mainKit->content())->toBeNull();

    // Outside a route's opening, and with a window named.
    View::render(NavTestDetailView::class, ['slug' => 'primary']);
    View::render(NavTestDetailView::class, ['slug' => 'named'], 'tools');
    expect($mainKit->content()->find('page.heading')->text())->toBe('Detail: primary')
        ->and($toolsKit->content()->find('page.heading')->text())->toBe('Detail: named');

    $tools->close();
    $main->close();
});
