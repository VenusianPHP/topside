<?php

use Surface\Toolkits\Views\Mount;
use Surface\Toolkits\Views\Sharp;
use Surface\Toolkits\UI\TKScrollBar;
use Surface\Toolkits\Views\MountedView;
use Surface\Contracts\Toolkits\UI\TKScrollBar as ScrollBarContract;
use Surface\Contracts\Toolkits\Exceptions\ToolkitException;
use Surface\Contracts\Toolkits\Exceptions\UnregisteredPrimitiveException;
use Surface\Contracts\Toolkits\Mail\Views\ScrollBarMoved;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestScrollBar;
use Venusian\Topside\Tests\Fixtures\Toolkits\FakeHybridWindow;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestToolkitBridge;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

/**
 * A toolkit bridge with a window it holds open. No window comes on screen.
 *
 * @return array{TestToolkitBridge, FakeHybridWindow}
 */
function scrollBarToolkit(): array
{
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();

    return [new TestToolkitBridge(test()->app), new FakeHybridWindow('main', $windowBridge)];
}

/**
 * A scroll bar in that window, with its hooks forgotten from when it was built.
 *
 * @return array{TestScrollBar, TestToolkitBridge}
 */
function scrollBar(float $maximum = 90.0, float $page = 10.0, float $value = 0.0): array
{
    [$toolkit, $window] = scrollBarToolkit();

    /** @var TestScrollBar $bar */
    $bar = $toolkit->kit($window)->column('root')->scrollBar('bar', false, $maximum, $page, $value);

    return [$bar, $toolkit];
}

/**
 * The class a Sharp template compiles to.
 */
function scrollBarView(string $source): string
{
    $tmp = sys_get_temp_dir().'/topside-scroll-bar-'.bin2hex(random_bytes(4));
    mkdir("{$tmp}/views", 0777, true);
    file_put_contents("{$tmp}/views/page.sharp.php", $source);

    $class = (new Sharp("{$tmp}/views", "{$tmp}/cache"))->view('page');

    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }
    rmdir($tmp);

    return $class;
}

it('holds its value between 0 and its maximum, and knows how much of the track its thumb takes', function () {
    [$bar] = scrollBar(maximum: 90.0, page: 10.0, value: 400.0);

    expect($bar)->toBeInstanceOf(ScrollBarContract::class)
        ->and($bar)->toBeInstanceOf(TKScrollBar::class)
        ->and($bar->isHorizontal())->toBeFalse()
        ->and($bar->value())->toBe(90.0)
        ->and($bar->maximum())->toBe(90.0)
        ->and($bar->page())->toBe(10.0)
        ->and($bar->share())->toBe(0.1)
        ->and($bar->setValue(-5.0)->value())->toBe(0.0)
        ->and($bar->setPage(-1.0)->page())->toBe(0.0)
        ->and($bar->share())->toBe(0.0)
        ->and($bar->setMaximum(-1.0)->maximum())->toBe(0.0)
        // With nothing to scroll the thumb is the whole track.
        ->and($bar->share())->toBe(1.0);
});

it('posts nothing for what PHP sets, and tells the library only what changed', function () {
    [$bar, $toolkit] = scrollBar();

    // The library answers each change with the signal a person's drag raises.
    $bar->echoes = true;
    $bar->setValue(40.0)->setMaximum(200.0)->setPage(20.0);

    expect($toolkit->mailbox()->drain())->toBe([])
        ->and($bar->calls)->toBe([['value', 40.0], ['range', 200.0, 10.0], ['range', 200.0, 20.0]]);

    $bar->calls = [];
    $bar->setValue(40.0)->setMaximum(200.0)->setPage(20.0);

    expect($bar->calls)->toBe([]);
});

it('posts where a person drags the thumb, the last place alone when several wait', function () {
    [$bar, $toolkit] = scrollBar();

    $bar->simulateMove(12.5);
    $bar->simulateMove(13.0);
    $bar->simulateMove(500.0);

    expect($toolkit->mailbox()->drain())->toEqual([new ScrollBarMoved('main', 'root.bar', $bar->uuid(), 90.0)])
        ->and($bar->value())->toBe(90.0)
        // The thumb is already where the person put it.
        ->and($bar->calls)->toBe([]);

    $bar->simulateMove(90.0);

    expect($toolkit->mailbox()->drain())->toBe([]);
});

it('moves by a page for a click in the track, and stops at either end', function () {
    [$bar, $toolkit] = scrollBar(maximum: 25.0, page: 10.0);

    $bar->simulatePage(1);

    expect($toolkit->mailbox()->drain())->toEqual([new ScrollBarMoved('main', 'root.bar', $bar->uuid(), 10.0)])
        // The library leaves its thumb where it was, so it is told where to put it.
        ->and($bar->calls)->toBe([['value', 10.0]]);

    $bar->simulatePage(1);
    $bar->simulatePage(1);

    expect($bar->value())->toBe(25.0)
        ->and($toolkit->mailbox()->drain())->toHaveCount(1);

    $bar->simulatePage(1);

    expect($toolkit->mailbox()->drain())->toBe([])
        ->and($bar->setValue(4.0)->simulatePage(-1))->toBeNull()
        ->and($bar->value())->toBe(0.0);
});

it('does nothing for a click in the track with no page', function () {
    [$bar, $toolkit] = scrollBar(page: 0.0, value: 30.0);

    $bar->simulatePage(1);
    $bar->simulatePage(-1);

    expect($bar->value())->toBe(30.0)
        ->and($bar->calls)->toBe([])
        ->and($toolkit->mailbox()->drain())->toBe([]);
});

it('comes down with a maximum that shrinks below its value, and posts nothing', function () {
    [$bar, $toolkit] = scrollBar(value: 80.0);

    $bar->setMaximum(50.0);

    expect($bar->value())->toBe(50.0)
        ->and($bar->setMaximum(90.0)->value())->toBe(50.0)
        ->and($toolkit->mailbox()->drain())->toBe([]);
});

it('takes nothing from a person while it is disabled or has nothing to scroll', function () {
    [$bar, $toolkit] = scrollBar(value: 30.0);

    $bar->setEnabled(false);
    $bar->simulateMove(50.0);
    $bar->simulatePage(1);

    expect($bar->value())->toBe(30.0)
        ->and($bar->node->active)->toBeFalse();

    $bar->setEnabled(true)->setMaximum(0.0);
    $bar->simulateMove(50.0);
    $bar->simulatePage(1);

    // Whether PHP enabled it is not touched by there being nothing to scroll.
    expect($bar->value())->toBe(0.0)
        ->and($bar->isEnabled())->toBeTrue()
        ->and($bar->node->active)->toBeFalse()
        ->and($bar->setMaximum(10.0)->node->active)->toBeTrue()
        ->and($toolkit->mailbox()->drain())->toBe([]);
});

it('is of no use once removed', function () {
    [$bar, $toolkit] = scrollBar();
    $bar->remove();
    $bar->simulateMove(5.0);

    expect($toolkit->mailbox()->drain())->toBe([])
        ->and(fn () => $bar->setValue(1.0))->toThrow(ToolkitException::class)
        ->and(fn () => $bar->setMaximum(1.0))->toThrow(ToolkitException::class)
        ->and(fn () => $bar->setPage(1.0))->toThrow(ToolkitException::class);
});

it('is a tag in a view, whose handler gets the value', function () {
    [$toolkit, $window] = scrollBarToolkit();
    $kit = $toolkit->kit($window);
    $class = scrollBarView(<<<'SHARP'
@template
<Column name="page">
    <ScrollBar name="rows" :horizontal="$across" :maximum="$maximum" :page="$seen" :value="$first" @change="moved" />
    <ScrollBar name="plain" horizontal maximum="50" page="5" value="7.5" />
</Column>
@endtemplate

@script
public bool $across = false;

public float $maximum = 100.0;

public float $seen = 25.0;

public float $first = 80.0;

/** @var list<array<int, mixed>> */
public array $heard = [];

public function moved(mixed ...$given): void
{
    $this->heard[] = $given;
    $this->first = $given[0];
}
@endscript
SHARP);

    $page = new $class();
    $view = new MountedView($page, $kit->column('root'), new Mount(kit: $kit), test()->app);
    $view->render();

    /** @var TestScrollBar $rows */
    $rows = $kit->content()->find('page.rows');
    $plain = $kit->content()->find('page.plain');

    expect($rows->isHorizontal())->toBeFalse()
        ->and([$rows->maximum(), $rows->page(), $rows->value()])->toBe([100.0, 25.0, 80.0])
        ->and($plain->isHorizontal())->toBeTrue()
        ->and([$plain->maximum(), $plain->page(), $plain->value()])->toBe([50.0, 5.0, 7.5]);

    $rows->simulateMove(60.0);
    foreach ($toolkit->mailbox()->drain() as $mail) {
        expect($view->dispatch($mail))->toBeTrue();
    }

    expect($page->heard)->toBe([[60.0]])
        ->and($rows->value())->toBe(60.0);

    // The content shrinks and grows back while the view goes on asking for the same place.
    $page->maximum = 10.0;
    $view->render();

    expect($rows->value())->toBe(10.0);

    $page->maximum = 100.0;
    $view->render();

    expect($rows->value())->toBe(60.0)
        ->and($kit->content()->find('page.rows'))->toBe($rows)
        ->and($toolkit->mailbox()->drain())->toBe([]);

    // A library fixes which way a bar runs when it is made, so another way is another bar.
    $page->across = true;
    $view->render();

    expect($rows->isRemoved())->toBeTrue()
        ->and($kit->content()->find('page')->children()[0]->isHorizontal())->toBeTrue();
});

it('is refused by a toolkit that has none, and left out of a view with one line in the log', function () {
    [, $window] = scrollBarToolkit();
    $toolkit = new class(test()->app) extends TestToolkitBridge {
        public function primitiveFor(string $contract): ?string
        {
            return $contract === ScrollBarContract::class ? null : parent::primitiveFor($contract);
        }
    };
    $kit = $toolkit->kit($window);
    $root = $kit->column('root');

    expect(fn () => $root->scrollBar('bar'))->toThrow(UnregisteredPrimitiveException::class);

    $class = scrollBarView(<<<'SHARP'
@template
<Column name="page">
    <ScrollBar name="one" maximum="10" />
    <ScrollBar name="two" maximum="10" />
    <Label name="after">Still here</Label>
</Column>
@endtemplate
SHARP);
    $view = new MountedView(new $class(), $root, new Mount(kit: $kit), test()->app);
    $view->render();

    $logged = array_filter(
        array_column(test()->app['log']->warnings, 'message'),
        static fn (string $line): bool => str_contains($line, 'TKScrollBar'),
    );

    expect($root->find('page.one'))->toBeNull()
        ->and($root->find('page.after'))->not->toBeNull()
        ->and($logged)->toHaveCount(1);
});
