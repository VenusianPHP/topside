<?php

use Surface\Toolkits\Kit;
use Surface\Toolkits\Views\Mount;
use Surface\Toolkits\Views\Sharp;
use Surface\Toolkits\Views\MountedView;
use Surface\Contracts\Toolkits\Mail\Views\SelectionChanged;
use Venusian\Topside\Tests\Fixtures\Toolkits\FakeHybridWindow;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestRadioGroup;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestToolkitBridge;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

/**
 * A Kit on a window the test toolkit holds open. No window comes on screen.
 *
 * @return array{Kit, TestToolkitBridge}
 */
function radioKit(): array
{
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();
    $toolkit = new TestToolkitBridge(test()->app);

    return [$toolkit->kit(new FakeHybridWindow('main', $windowBridge)), $toolkit];
}

it('holds options with exactly one selected, and posts what a person chooses', function () {
    [$kit, $toolkit] = radioKit();

    /** @var TestRadioGroup $group */
    $group = $kit->column('root')->radioGroup('way', ['Size', 'Date', 'Content'], 1);

    expect($group->options())->toBe(['Size', 'Date', 'Content'])
        ->and($group->selected())->toBe(1)
        ->and($group->horizontal())->toBeFalse()
        ->and($kit->column('other')->radioGroup('way', ['A'], horizontal: true)->horizontal())->toBeTrue();

    $group = $kit->column('root')->radioGroup('way', ['Size', 'Date', 'Content'], 1);
    $group->simulateChoose(2);
    $group->simulateChoose(2);
    expect($group->selected())->toBe(2)
        ->and($toolkit->mailbox()->drain())->toEqual([new SelectionChanged('main', 'root.way', $group->uuid(), 2)]);

    // From code nothing is posted, and an index out of range is the nearest.
    $group->setSelected(0);
    expect($group->node->selected)->toBe(0);
    $group->setSelected(9);
    expect($group->node->selected)->toBe(2);
    $group->setSelected(-4);
    expect($group->node->selected)->toBe(0)
        ->and($toolkit->mailbox()->drain())->toBe([]);
});

it('keeps one selected as the options change', function () {
    [$kit, $toolkit] = radioKit();
    $group = $kit->column('root')->radioGroup('way', ['Size', 'Date', 'Content'], 2);

    $group->setOptions(['Size', 'Date']);
    expect($group->selected())->toBe(1)
        ->and($group->node->options)->toBe(['Size', 'Date'])
        ->and($group->node->selected)->toBe(1);

    $group->setOptions([]);
    expect($group->selected())->toBe(-1);
    $group->setOptions(['Size']);
    expect($group->selected())->toBe(0)
        ->and($toolkit->mailbox()->drain())->toBe([]);
});

it('lets nobody choose a disabled option, or any in a disabled group', function () {
    [$kit, $toolkit] = radioKit();
    $group = $kit->column('root')->radioGroup('way', ['Size', 'Date', 'Content']);

    $group->setDisabledOptions([2, 1, 2]);
    expect($group->disabledOptions())->toBe([1, 2])
        ->and($group->node->disabledOptions)->toBe([1, 2]);

    $group->simulateChoose(1);
    expect($group->selected())->toBe(0)
        ->and($group->node->selected)->toBe(0);

    // The view may select it all the same.
    $group->setSelected(1);
    expect($group->selected())->toBe(1);

    $group->setDisabledOptions([])->setEnabled(false);
    $group->simulateChoose(2);
    expect($group->selected())->toBe(1)
        ->and($group->node->selected)->toBe(1)
        ->and($toolkit->mailbox()->drain())->toBe([]);

    $group->setEnabled(true)->simulateChoose(2);
    expect($group->selected())->toBe(2);
});

it('is written in Sharp, and hears the index', function () {
    [$kit, $toolkit] = radioKit();
    $tmp = sys_get_temp_dir().'/topside-radio-'.bin2hex(random_bytes(4));
    mkdir("{$tmp}/views", 0777, true);
    file_put_contents("{$tmp}/views/page.sharp.php", <<<'SHARP'
        @template
        <Column>
            <RadioGroup name="way" :options="$ways" :selected="$way" :disabledOptions="$off" :horizontal="$across" @change="choose" />
            <RadioGroup name="row" :options="['A', 'B']" selected="1" horizontal />
        </Column>
        @endtemplate

        @script
        public array $ways = ['Size', 'Date', 'Content'];
        public int $way = 1;
        public array $off = [];
        public bool $across = false;

        public function choose(int $index): void
        {
            $this->way = $index;
            $this->off = [0];
        }
        @endscript
        SHARP);

    try {
        $class = new Sharp("{$tmp}/views", "{$tmp}/cache")->view('page');
    } finally {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($tmp);
    }

    $root = $kit->column('root');
    $view = new MountedView($page = new $class(), $root, new Mount($kit));
    $view->render();
    [$way, $row] = $root->children()[0]->children();

    expect([$way->selected(), $way->horizontal(), $way->disabledOptions()])->toBe([1, false, []])
        ->and([$row->options(), $row->selected(), $row->horizontal()])->toBe([['A', 'B'], 1, true]);

    $way->simulateChoose(2);
    foreach ($toolkit->mailbox()->drain() as $mail) {
        $view->dispatch($mail);
    }
    expect($page->way)->toBe(2)
        ->and($way->disabledOptions())->toBe([0]);

    // Fewer options, then all of them again: the view's index holds.
    $page->ways = ['Size'];
    $view->render();
    expect($way->selected())->toBe(0);
    $page->ways = ['Size', 'Date', 'Content'];
    $view->render();
    expect($way->selected())->toBe(2);

    // Turned the other way, it is another group.
    $page->across = true;
    $view->render();
    expect($way->isRemoved())->toBeTrue()
        ->and($root->children()[0]->children()[0]->horizontal())->toBeTrue()
        ->and($root->children()[0]->children()[0]->selected())->toBe(2);
});
