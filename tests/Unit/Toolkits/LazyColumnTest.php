<?php

use Surface\Toolkits\Views\Mount;
use Surface\Toolkits\Views\Component;
use Surface\Toolkits\Views\MountedView;
use Surface\Toolkits\Views\Elements\Element;
use Surface\Toolkits\Views\Elements\Label;
use Surface\Toolkits\Views\Elements\LazyColumn;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Windowing\WindowBridge;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Windowing\MixedFunctionWindow;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Venusian\Topside\Tests\Fixtures\Toolkits\FakeHybridWindow;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestScrollView;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestToolkitBridge;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

function makeLazyWindow(string $name, TestWindowBridge $bridge): MixedFunctionWindow
{
    return new FakeHybridWindow($name, $bridge);
}

it('computes visible rows at top, mid-list, and end with padding/spacing and fires nearEnd once per count', function () {
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();
    $toolkitBridge = new TestToolkitBridge(test()->app);
    $window = makeLazyWindow('main', $windowBridge);
    $kit = $toolkitBridge->kit($window);
    $root = $kit->column('root');

    $component = new class extends Component {
        public int $count = 20;
        public int $first = 0;
        public int $last = 5;
        public int $nearEndCalls = 0;

        public function shown(int $first, int $last): void
        {
            $this->first = $first;
            $this->last = $last;
        }

        public function more(): void
        {
            $this->nearEndCalls++;
        }

        public function render(): Element
        {
            $rows = [];
            for ($i = $this->first; $i <= min($this->last, $this->count - 1); $i++) {
                $rows[] = Label::make("Row {$i}")->key("r-{$i}");
            }

            return LazyColumn::make($this->count, 100)
                ->name('list')
                ->spacing(10)
                ->padding('20 0 0 0')
                ->overscan(2)
                ->first($this->first)
                ->last($this->last)
                ->onWindow($this->shown(...))
                ->onNearEnd($this->more(...))
                ->with(...$rows);
        }
    };

    $view = new MountedView($component, $root, new Mount(kit: $kit), test()->app);
    $view->render();

    /** @var TestScrollView $scroll */
    $scroll = $root->find('list');
    expect($scroll)->toBeInstanceOf(TestScrollView::class);

    $scroll->simulateScroll(0, 570, 400, 330);
    $mail = $toolkitBridge->mailbox()->drain();
    expect($mail)->toHaveCount(1);
    $view->dispatch($mail[0]);

    expect($component->first)->toBe(3)
        ->and($component->last)->toBe(10)
        ->and($component->nearEndCalls)->toBe(0);

    $scroll->simulateScroll(0, 1800, 400, 400);
    $view->dispatch($toolkitBridge->mailbox()->drain()[0]);
    expect($component->last)->toBe(19)
        ->and($component->nearEndCalls)->toBe(1);

    $scroll->simulateScroll(0, 1850, 400, 400);
    $view->dispatch($toolkitBridge->mailbox()->drain()[0]);
    expect($component->nearEndCalls)->toBe(1);

    $component->count = 25;
    $view->render();
    $scroll->simulateScroll(0, 2400, 400, 400);
    $view->dispatch($toolkitBridge->mailbox()->drain()[0]);
    expect($component->nearEndCalls)->toBe(2);

    $window->close();
});

it('builds ScrollView alone and fires neither window nor nearEnd when count is 0', function () {
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();
    $toolkitBridge = new TestToolkitBridge(test()->app);
    $window = makeLazyWindow('main', $windowBridge);
    $kit = $toolkitBridge->kit($window);
    $root = $kit->column('root');

    $called = false;
    $component = new class($called) extends Component {
        public function __construct(public bool &$called) {}
        public function render(): Element
        {
            return LazyColumn::make(0, 100)
                ->name('empty')
                ->onWindow(function (): void { $this->called = true; })
                ->onNearEnd(function (): void { $this->called = true; });
        }
    };

    $view = new MountedView($component, $root, new Mount(kit: $kit), test()->app);
    $view->render();

    /** @var TestScrollView $scroll */
    $scroll = $root->find('empty');
    expect($scroll->children())->toBe([]);

    $scroll->simulateScroll(0, 100, 400, 300);
    $view->dispatch($toolkitBridge->mailbox()->drain()[0]);
    expect($called)->toBeFalse();

    $window->close();
});
