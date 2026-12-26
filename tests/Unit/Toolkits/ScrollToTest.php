<?php

use Surface\Toolkits\Kit;
use Surface\Toolkits\Views\Mount;
use Surface\Toolkits\Views\Sharp;
use Surface\Toolkits\UI\ScrollPosition;
use Surface\Toolkits\Views\MountedView;
use Surface\Toolkits\Views\Sharp\Compiler;
use Surface\Toolkits\Views\Sharp\SharpCompileError;
use Surface\Contracts\Toolkits\Exceptions\ToolkitException;
use Surface\Contracts\Toolkits\Mail\Views\ScrollViewMoved;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestScrollView;
use Venusian\Topside\Tests\Fixtures\Toolkits\FakeHybridWindow;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestToolkitBridge;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

/**
 * A Kit on a window the test toolkit holds open. No window comes on screen.
 *
 * @return array{Kit, TestToolkitBridge}
 */
function scrollToKit(): array
{
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();
    $toolkit = new TestToolkitBridge(test()->app);

    return [$toolkit->kit(new FakeHybridWindow('main', $windowBridge)), $toolkit];
}

/**
 * A scroll view that shows 100 by 100 points of its content, with nothing waiting in the mailbox.
 *
 * @return array{TestScrollView, TestToolkitBridge, Kit}
 */
function scrollToView(int $width = 100, int $height = 1000, bool $horizontal = false): array
{
    [$kit, $toolkit] = scrollToKit();

    /** @var TestScrollView $view */
    $view = $kit->column('root')->scrollView('list', $horizontal);
    $view->extent = [$width, $height];
    $view->simulateScroll(0, 0, 100, 100);
    $toolkit->mailbox()->drain();

    return [$view, $toolkit, $kit];
}

function scrollToPage(string $source): string
{
    $tmp = sys_get_temp_dir().'/topside-scroll-to-'.bin2hex(random_bytes(4));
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

it('scrolls from code and posts nothing, and still posts what a person scrolls', function () {
    [$view, $toolkit] = scrollToView();

    expect($view->scrollTo(0, 250))->toBe($view)
        ->and($view->offset())->toBe([0, 250])
        ->and($toolkit->mailbox()->drain())->toBe([]);

    $view->simulateScroll(0, 260, 100, 100);

    expect($toolkit->mailbox()->drain())->toEqual([
        new ScrollViewMoved('main', 'root.list', $view->uuid(), 0, 260, 100, 100),
    ]);
});

it('does nothing for the offset it is at, takes a negative one as 0, and keeps an axis it does not scroll', function () {
    [$view] = scrollToView();

    $view->scrollTo(0, 0)->scrollTo(-10, -10)->scrollTo(70, 0);

    expect($view->asked)->toBe([])
        ->and($view->scrollTo(70, 30)->offset())->toBe([0, 30])
        ->and($view->asked)->toBe([[0, 30]]);

    [$wide] = scrollToView(width: 500, horizontal: true);

    expect($wide->scrollTo(70, 30)->offset())->toBe([70, 30]);
});

it('stops at the end of the content', function () {
    [$view, $toolkit, $kit] = scrollToView(height: 300);
    $view->scrollTo(0, 5000);

    expect($view->offset())->toBe([0, 200]);

    $kit->settle();
    $kit->settle();

    // Asked for once more when the turn ended, and then let go of.
    expect($view->asked)->toBe([[0, 5000], [0, 5000]])
        ->and($toolkit->mailbox()->drain())->toBe([]);
});

it('gets to an offset asked for before its content was there, once', function () {
    [$view, $toolkit, $kit] = scrollToView(height: 100);
    $view->scrollTo(0, 400);

    expect($view->offset())->toBe([0, 0]);

    $view->extent = [100, 1000];
    $kit->settle();

    expect($view->offset())->toBe([0, 400])
        ->and($toolkit->mailbox()->drain())->toBe([]);

    $view->asked = [];
    $kit->settle();

    expect($view->asked)->toBe([]);
});

it('forgets the offset it is waiting to reach when a person scrolls, another is asked for or it is removed', function () {
    [$view, , $kit] = scrollToView(height: 150);

    $view->scrollTo(0, 400);
    $view->simulateScroll(0, 20, 100, 100);
    $view->extent = [100, 1000];
    $kit->settle();

    expect($view->offset())->toBe([0, 20]);

    $view->extent = [100, 150];
    $view->scrollTo(0, 400)->scrollTo(0, 10);
    $view->extent = [100, 1000];
    $kit->settle();

    expect($view->offset())->toBe([0, 10]);

    $view->extent = [100, 150];
    $view->scrollTo(0, 400);
    $view->asked = [];
    $view->remove();
    $kit->settle();

    expect($view->asked)->toBe([])
        ->and(fn () => $view->scrollTo(0, 1))->toThrow(ToolkitException::class);
});

it('still posts the size of what is seen when it changes while PHP scrolls', function () {
    [$view, $toolkit] = scrollToView();
    $view->shows = [100, 80];
    $view->scrollTo(0, 50);

    expect($toolkit->mailbox()->drain())->toEqual([
        new ScrollViewMoved('main', 'root.list', $view->uuid(), 0, 50, 100, 80),
    ]);
});

it('stays where it is, with one line in the log, when its toolkit does not scroll it from code', function () {
    [$view, $toolkit, $kit] = scrollToView();
    $view->takesOffset = false;
    $view->scrollTo(0, 50)->scrollTo(0, 60);
    $kit->settle();

    expect($view->offset())->toBe([0, 0])
        ->and($toolkit->mailbox()->drain())->toBe([])
        ->and(array_column(test()->app['log']->warnings, 'message'))
        ->toBe(['Scroll view [root.list] did not scroll: its toolkit does not scroll it from code.']);
});

it('lets two scroll views of a view follow each other, with a hold on each', function () {
    [$kit, $toolkit] = scrollToKit();
    $class = scrollToPage(<<<'SHARP'
@script
use Surface\Toolkits\UI\ScrollPosition;

public ?ScrollPosition $left = null;

public ?ScrollPosition $right = null;

/** @var list<array<int, mixed>> */
public array $heard = [];

public function mounted(): void
{
    parent::mounted();
    $this->left = new ScrollPosition();
    $this->right = new ScrollPosition();
    $this->right->scrollTo(0, 40);
}

public function leftScrolled(mixed ...$given): void
{
    $this->heard[] = ['left', ...$given];
    $this->right->scrollTo($given[0], $given[1]);
}

public function rightScrolled(mixed ...$given): void
{
    $this->heard[] = ['right', ...$given];
    $this->left->scrollTo($given[0], $given[1]);
}
@endscript

@template
<Row name="pair">
    <ScrollView name="left" :position="$left" @scroll="leftScrolled"><Label>One</Label></ScrollView>
    <ScrollView name="right" :position="$right" @scroll="rightScrolled"><Label>Two</Label></ScrollView>
</Row>
@endtemplate
SHARP);

    $page = new $class();
    $view = new MountedView($page, $kit->column('root'), new Mount(kit: $kit), test()->app);
    $view->render();

    /** @var TestScrollView $left */
    $left = $kit->content()->find('pair.left');
    /** @var TestScrollView $right */
    $right = $kit->content()->find('pair.right');
    $left->extent = $right->extent = [100, 1000];
    $left->shows = $right->shows = [100, 100];

    // Asked for in mounted(), before there was a scroll view or anything in it.
    $kit->settle();

    expect($right->offset())->toBe([0, 40])
        ->and($page->right->offset())->toBe([0, 40]);
    $toolkit->mailbox()->drain();

    $deliver = function () use ($toolkit, $view): int {
        $mail = $toolkit->mailbox()->drain();
        array_walk($mail, fn (object $piece) => $view->dispatch($piece));

        return count($mail);
    };

    $left->simulateScroll(0, 300, 100, 100);

    expect($deliver())->toBe(1)
        ->and($right->offset())->toBe([0, 300])
        ->and($deliver())->toBe(0);

    $right->simulateScroll(0, 120, 100, 100);

    expect($deliver())->toBe(1)
        ->and($left->offset())->toBe([0, 120])
        ->and($deliver())->toBe(0)
        ->and($page->heard)->toBe([['left', 0, 300, 100, 100], ['right', 0, 120, 100, 100]]);
});

it('holds no view until a render gives it one', function () {
    $position = new ScrollPosition();

    expect($position->offset())->toBe([0, 0]);

    [$view] = scrollToView();
    $position->scrollTo(0, 10);
    $position->scrollTo(0, 25);
    $position->bind($view);

    expect($position->offset())->toBe([0, 25]);

    $view->simulateScroll(0, 60, 100, 100);
    $position->bind($view);

    // Handed over again on the next render, it does not take the view back.
    expect($view->offset())->toBe([0, 60]);
});

it('is only bound in a template', function () {
    expect(fn () => (new Compiler())->compile("@template\n<ScrollView position=\"10\" />\n@endtemplate", 'ScrollLiteralPosition'))
        ->toThrow(SharpCompileError::class, '<ScrollView> takes [position] only bound, as [:position]');
});
