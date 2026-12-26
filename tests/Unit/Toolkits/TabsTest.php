<?php

use Surface\Toolkits\Kit;
use Surface\Toolkits\Views\Mount;
use Surface\Toolkits\Views\Sharp;
use Surface\Toolkits\Views\MountedView;
use Surface\Contracts\Toolkits\UI\Tab;
use Surface\Contracts\Toolkits\UI\TKColumn;
use Surface\Contracts\Toolkits\Mail\Views\TabSelected;
use Surface\Contracts\Toolkits\Mail\Views\TabsReordered;
use Surface\Contracts\Toolkits\Exceptions\ViewException;
use Surface\Contracts\Toolkits\Exceptions\ToolkitException;
use Surface\Contracts\Toolkits\Mail\Views\TabCloseRequested;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestTabView;
use Venusian\Topside\Tests\Fixtures\Toolkits\FakeHybridWindow;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestToolkitBridge;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

/**
 * A Kit on a window the test toolkit holds open. No window comes on screen.
 *
 * @return array{Kit, TestToolkitBridge}
 */
function tabsKit(): array
{
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();
    $toolkit = new TestToolkitBridge(test()->app);

    return [$toolkit->kit(new FakeHybridWindow('main', $windowBridge)), $toolkit];
}

/**
 * A tab view that manages three tabs, a, b and c, with nothing waiting in the mailbox.
 *
 * @return array{TestTabView, TestToolkitBridge}
 */
function tabsOpen(int $selected = 0): array
{
    [$kit, $toolkit] = tabsKit();

    /** @var TestTabView $view */
    $view = $kit->column('root')->tabView('tabs', [], $selected, managed: true);

    foreach (['a', 'b', 'c'] as $at => $key) {
        $view->insertTab($at, "page-{$key}", new Tab($key, strtoupper($key)));
    }
    $toolkit->mailbox()->drain();

    return [$view, $toolkit];
}

/**
 * @return list<string|int>
 */
function tabsKeys(TestTabView $view): array
{
    return array_map(static fn (Tab $tab): string|int => $tab->key, $view->tabs());
}

/**
 * A view of this source, on the test toolkit.
 *
 * @return array{MountedView, TestTabView, TestToolkitBridge}
 */
function tabsPage(string $source): array
{
    $tmp = sys_get_temp_dir().'/topside-tabs-'.bin2hex(random_bytes(4));
    mkdir("{$tmp}/views", 0777, true);
    file_put_contents("{$tmp}/views/page.sharp.php", $source);

    $class = (new Sharp("{$tmp}/views", "{$tmp}/cache"))->view('page');

    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }
    rmdir($tmp);

    [$kit, $toolkit] = tabsKit();
    $root = $kit->column('root');
    $mounted = new MountedView(new $class(), $root, new Mount($kit));
    $mounted->render();

    return [$mounted, $root->children()[0], $toolkit];
}

/**
 * Hands a view the mail that waits, as an application does.
 */
function tabsDeliver(MountedView $mounted, TestToolkitBridge $toolkit): void
{
    foreach ($toolkit->mailbox()->drain() as $mail) {
        $mounted->dispatch($mail);
    }
}

function tabsDocuments(): string
{
    return <<<'SHARP'
        @template
        <TabView name="tabs" fill :selected="(int) array_search($at, $open, true)" @change="chosen" @close="close" @reorder="reorder">
            @foreach ($open as $id)
            <Tab :key="$id" title="Page {{ $id }}" :changed="in_array($id, $changed, true)" :closable="$id !== 'pinned'" spacing="4">
                <TextInput name="field" />
            </Tab>
            @endforeach
        </TabView>
        @endtemplate

        @script
        public array $open = ['one', 'two.php', 'pinned'];
        public array $changed = [];
        public array $refuses = [];
        public array $heard = [];
        public string $at = 'one';

        public function chosen(int $index, string $id): void
        {
            $this->heard[] = ['change', $index, $id];
            $this->at = $id;
        }

        public function close(string $id): void
        {
            $this->heard[] = ['close', $id];
            if (!in_array($id, $this->refuses, true)) {
                $this->open = array_values(array_diff($this->open, [$id]));
            }
        }

        public function reorder(array $ids): void
        {
            $this->heard[] = ['reorder', $ids];
            if (!in_array('order', $this->refuses, true)) {
                $this->open = $ids;
            }
        }
        @endscript
        SHARP;
}

it('opens and closes a tab at any place, and leaves the other pages as they are', function () {
    [$view] = tabsOpen();
    [$a, $b, $c] = $view->children();

    $new = $view->insertTab(1, 'page-n', new Tab('n', 'New', changed: true));

    expect($new)->toBeInstanceOf(TKColumn::class)
        ->and($view->children())->toBe([$a, $new, $b, $c])
        ->and(tabsKeys($view))->toBe(['a', 'n', 'b', 'c'])
        ->and($view->titles())->toBe(['A', 'New', 'B', 'C']);

    $view->removeTab(2);

    expect($view->children())->toBe([$a, $new, $c])
        ->and($b->isRemoved())->toBeTrue()
        ->and($view->titles())->toBe(['A', 'New', 'C'])
        ->and(fn () => $view->removeTab(3))->toThrow(ToolkitException::class, 'no tab at [3]');
});

it('keeps the same page on show as others open, close and move, and posts nothing', function () {
    [$view, $toolkit] = tabsOpen(selected: 1);
    [, $b] = $view->children();

    expect($view->selected())->toBe(1)
        ->and($view->node->selected)->toBe(1);

    $view->insertTab(0, 'page-n', new Tab('n', 'New'));
    expect($view->selected())->toBe(2)
        ->and($view->node->selected)->toBe(2);

    $view->removeTab(0);
    $b->moveTo(2);
    expect($view->selected())->toBe(2)
        ->and($view->children()[2])->toBe($b);

    // Its own tab closed: the last one is on show, and then the one that takes the place of another.
    $view->removeTab(2);
    expect($view->selected())->toBe(1);

    $view->setSelected(0);
    $view->removeTab(0);
    expect($view->selected())->toBe(0)
        ->and(tabsKeys($view))->toBe(['c']);

    $view->removeTab(0);
    expect($view->selected())->toBe(0)
        ->and($toolkit->mailbox()->drain())->toBe([]);
});

it('shows a title and a mark set at any time, and nothing twice', function () {
    [$view] = tabsOpen();
    $view->shownTabs = [];
    $page = $view->children()[1];

    $view->setTab($page, new Tab('b', 'B', changed: true));
    $view->setTab($page, new Tab('b', 'B', changed: true));
    $view->setTab($page, new Tab('b', '1.0'));
    $view->setTab($page, new Tab('b', '1'));

    expect($view->shownTabs)->toEqual([
        ['page-b', new Tab('b', 'B', changed: true)],
        ['page-b', new Tab('b', '1.0')],
        ['page-b', new Tab('b', '1')],
    ])->and($view->node->titles)->toBe(['A', '1', 'C']);
});

it('posts a close request and removes nothing', function () {
    [$view, $toolkit] = tabsOpen();
    $view->setTab($view->children()[2], new Tab('c', 'C', closable: false));

    // Without a close control, or for a tab that has none, nothing is asked.
    $view->simulateClose(1);
    $view->setClosable(true);
    $view->simulateClose(2);
    expect($toolkit->mailbox()->drain())->toBe([]);

    $view->simulateClose(1);
    expect($toolkit->mailbox()->drain())->toEqual([new TabCloseRequested('main', 'root.tabs', $view->uuid(), 'b')])
        ->and($view->tabs())->toHaveCount(3);
});

it('moves a tab where it is dropped and posts the order, unless it is where it was', function () {
    [$view, $toolkit] = tabsOpen();

    $view->simulateDrop(0, 2);
    expect(tabsKeys($view))->toBe(['a', 'b', 'c']);

    $view->setReorderable(true);
    $view->simulateDrop(1, 1);
    expect($toolkit->mailbox()->drain())->toBe([]);

    $view->simulateDrop(0, 2);
    expect($toolkit->mailbox()->drain())->toEqual([new TabsReordered('main', 'root.tabs', $view->uuid(), ['b', 'c', 'a'])])
        ->and($view->titles())->toBe(['B', 'C', 'A'])
        ->and($view->selected())->toBe(2);
});

it('posts the tab a person selects with its key', function () {
    [$view, $toolkit] = tabsOpen();

    $view->simulateSelect(2);
    $view->simulateSelect(2);

    expect($toolkit->mailbox()->drain())->toEqual([new TabSelected('main', 'root.tabs', $view->uuid(), 2, 'c')]);
});

it('lets a view close, refuse and reorder its tabs, with every other page the same', function () {
    [$mounted, $view, $toolkit] = tabsPage(tabsDocuments());
    [$one, $two, $pinned] = $view->children();
    $field = $two->find('field');
    $page = $mounted->component;

    expect($view->tabs())->toEqual([new Tab('one', 'Page one'), new Tab('two.php', 'Page two.php'), new Tab('pinned', 'Page pinned', closable: false)])
        ->and($view->told)->toBe([['closable', true], ['reorderable', true]])
        ->and($one->spacing())->toBe(4);

    // Refused, then marked, then closed.
    $page->refuses = ['one'];
    $page->changed = ['two.php'];
    $view->simulateClose(0);
    tabsDeliver($mounted, $toolkit);
    expect($view->children())->toBe([$one, $two, $pinned])
        ->and($view->tabs()[1]->changed)->toBeTrue();

    $page->refuses = [];
    $view->simulateSelect(1);
    $view->simulateClose(0);
    tabsDeliver($mounted, $toolkit);
    expect($view->children())->toBe([$two, $pinned])
        ->and($view->selected())->toBe(0);

    // Another opens before them all.
    $page->open = ['first', ...$page->open];
    $mounted->render();
    expect(array_slice($view->children(), 1))->toBe([$two, $pinned])
        ->and($view->selected())->toBe(1);

    $view->simulateDrop(1, 2);
    tabsDeliver($mounted, $toolkit);
    expect(tabsKeys($view))->toBe(['first', 'pinned', 'two.php'])
        ->and($view->selected())->toBe(2);

    // A view that keeps its order gets it back.
    $page->refuses = ['order'];
    $view->simulateDrop(0, 2);
    tabsDeliver($mounted, $toolkit);
    expect(tabsKeys($view))->toBe(['first', 'pinned', 'two.php'])
        ->and($view->children()[2])->toBe($two)
        ->and($view->selected())->toBe(2)
        ->and($two->find('field'))->toBe($field)
        ->and($field->isRemoved())->toBeFalse()
        ->and($page->heard)->toBe([
            ['close', 'one'],
            ['change', 1, 'two.php'],
            ['close', 'one'],
            ['reorder', ['first', 'pinned', 'two.php']],
            ['reorder', ['pinned', 'two.php', 'first']],
        ]);

    // Every tab closed, and one opened after it, in the same tab view.
    $page->open = [];
    $mounted->render();
    $page->open = [7];
    $mounted->render();
    expect($view->isRemoved())->toBeFalse()
        ->and(tabsKeys($view))->toBe([7]);
});

it('shows the page a view selects in the render that opens it', function () {
    [$mounted, $view] = tabsPage(tabsDocuments());

    $mounted->component->open[] = 'last';
    $mounted->component->at = 'last';
    $mounted->render();

    expect($view->selected())->toBe(3)
        ->and($view->node->selected)->toBe(3);
});

it('goes on without what a toolkit lacks, and says so once', function () {
    TestTabView::$managesTabs = false;

    try {
        [$mounted, $view] = tabsPage(tabsDocuments());
        $mounted->component->changed = ['one', 'two.php'];
        $mounted->render();
        $mounted->component->changed = [];
        $mounted->render();
        $mounted->component->changed = ['one'];
        $mounted->render();

        $messages = array_column(test()->app->make('log')->warnings, 'message');
        expect($messages)->toBe([
            'Toolkit [test] has no close control on a tab.',
            'Toolkit [test] drags no tab along its bar.',
            'Toolkit [test] has no mark for a changed tab.',
        ])->and($view->titles())->toBe(['Page one', 'Page two.php', 'Page pinned']);
    } finally {
        TestTabView::$managesTabs = true;
    }
});

it('goes on giving a tab view with titles its titles and its index', function () {
    [$mounted, $view, $toolkit] = tabsPage(<<<'SHARP'
        @template
        <TabView :titles="$titles" :selected="$at" @change="chosen">
            <Label>First</Label>
            <Label>Second</Label>
        </TabView>
        @endtemplate

        @script
        public array $titles = ['One', 'Two'];
        public int $at = 1;
        public array $heard = [];

        public function chosen(mixed ...$given): void { $this->heard[] = $given; $this->at = $given[0]; }
        @endscript
        SHARP);

    expect($view->selected())->toBe(1)
        ->and($view->node->selected)->toBe(1)
        ->and($view->told)->toBe([])
        ->and($view->tabs())->toBe([]);

    $view->simulateSelect(0);
    $mounted->component->titles = ['One', 'Three'];
    $mail = $toolkit->mailbox()->drain();
    expect($mail)->toEqual([new TabSelected('main', $view->path(), $view->uuid(), 0)]);

    $mounted->dispatch($mail[0]);
    expect($mounted->component->heard)->toBe([[0]])
        ->and($view->node->titles)->toBe(['One', 'Three'])
        ->and(fn () => $view->insertTab(0, 'page', new Tab('a', 'A')))->toThrow(ToolkitException::class, 'made with titles')
        ->and(fn () => $view->setClosable(true))->toThrow(ToolkitException::class, 'made with titles');
});

it('refuses a view whose tabs could not be told apart', function (string $template, string $message) {
    expect(fn () => tabsPage("@template\n{$template}\n@endtemplate"))->toThrow(ViewException::class, $message);
})->with([
    'no key' => ['<TabView><Tab title="A" /></TabView>', 'has no [key]'],
    'the same key' => ['<TabView><Tab key="a" title="A" /><Tab key="a" title="B" /></TabView>', 'share key [a]'],
    'something else beside a tab' => ['<TabView><Tab key="a" title="A" /><Label>B</Label></TabView>', 'only <Tab> elements'],
    'titles as well' => ['<TabView :titles="[1]"><Tab key="a" title="A" /></TabView>', 'not from both'],
    'a tab with no tab view' => ['<Column><Tab key="a" title="A" /></Column>', 'is no tab view'],
]);

it('refuses two tabs with one key, a page it does not hold, and titles beside its tabs', function () {
    [$view] = tabsOpen();
    [$other] = tabsOpen();

    expect(fn () => $view->insertTab(0, 'again', new Tab('b', 'Again')))->toThrow(ToolkitException::class, 'have the key [b]')
        ->and(fn () => $view->setTab($other->children()[0], new Tab('a', 'A')))->toThrow(ToolkitException::class, 'holds no page')
        ->and(fn () => $view->setTitles(['A']))->toThrow(ToolkitException::class, 'manages its tabs');
});
