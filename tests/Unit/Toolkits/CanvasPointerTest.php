<?php

use Surface\Toolkits\Kit;
use Surface\Drawing\PixelSurface;
use Surface\Drawing\ShaderSurface;
use Surface\Toolkits\UI\TKCanvas;
use Surface\Toolkits\Views\Mount;
use Surface\Toolkits\Views\Sharp;
use Surface\Toolkits\Views\MountedView;
use Surface\Toolkits\Views\Sharp\Compiler;
use Surface\Toolkits\Views\Sharp\SharpCompileError;
use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Input\PointerButton;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Drawing\SurfaceBacking;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Toolkits\UI\Cursor;
use Surface\Contracts\Toolkits\UI\CanvasEvent;
use Surface\Contracts\Toolkits\UI\CanvasCursor;
use Surface\Contracts\Toolkits\UI\CanvasTooltip;
use Surface\Contracts\Toolkits\Exceptions\ToolkitException;
use Surface\Contracts\Toolkits\Mail\Views\CanvasLeft;
use Surface\Contracts\Toolkits\Mail\Views\CanvasMoved;
use Surface\Contracts\Toolkits\Mail\Views\CanvasEntered;
use Surface\Contracts\Toolkits\Mail\Views\CanvasPressed;
use Surface\Contracts\Toolkits\Mail\Views\CanvasReleased;
use Surface\Contracts\Toolkits\Mail\Views\CanvasScrolled;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestCanvas;
use Venusian\Topside\Tests\Fixtures\Toolkits\FakeHybridWindow;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestToolkitBridge;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

/**
 * A Kit on a window the test toolkit holds open, with its toolkit bridge. No window comes on screen.
 *
 * @return array{Kit, TestToolkitBridge, FakeHybridWindow}
 */
function canvasPointerKit(): array
{
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();

    $toolkitBridge = new TestToolkitBridge(test()->app);
    $window = new FakeHybridWindow('main', $windowBridge);

    return [$toolkitBridge->kit($window), $toolkitBridge, $window];
}

/**
 * An attached canvas of 200 by 100 points, with nothing waiting in the mailbox.
 *
 * @return array{TestCanvas, TestToolkitBridge, Kit}
 */
function pointedCanvas(CanvasEvent ...$events): array
{
    [$kit, $toolkit] = canvasPointerKit();

    /** @var TestCanvas $canvas */
    $canvas = $kit->column('root')->canvas('stage', new PixelSurface());
    $canvas->layOut(400, 200)->listen(...$events);
    $kit->settle();
    $toolkit->mailbox()->drain();

    return [$canvas, $toolkit, $kit];
}

it('takes and posts nothing it does not listen for', function () {
    [$canvas, $toolkit] = pointedCanvas();
    $none = new Modifiers();

    expect($canvas->listening())->toBe([])
        ->and($canvas->listened)->toBe([])
        ->and($canvas->simulateEnter(1, 1, $none))->toBeFalse()
        ->and($canvas->simulateMove(2, 2, $none))->toBeFalse()
        ->and($canvas->simulatePress(PointerButton::LEFT, 2, 2, 1, $none))->toBeFalse()
        ->and($canvas->simulateRelease(PointerButton::LEFT, 2, 2, $none))->toBeFalse()
        ->and($canvas->simulateScroll(0, 1, false, 2, 2, $none))->toBeFalse()
        ->and($canvas->simulateLeave(3, 3, $none))->toBeFalse()
        ->and($toolkit->mailbox()->drain())->toBe([]);

    // Only the events asked for are posted, and asking for the same ones again tells the library nothing.
    $canvas->listen(CanvasEvent::SCROLL, CanvasEvent::PRESS)->listen(CanvasEvent::PRESS, CanvasEvent::SCROLL, CanvasEvent::PRESS);

    expect($canvas->listening())->toBe([CanvasEvent::PRESS, CanvasEvent::SCROLL])
        ->and($canvas->listened)->toBe([[CanvasEvent::PRESS, CanvasEvent::SCROLL]])
        ->and($canvas->simulateMove(2, 2, $none))->toBeFalse()
        ->and($canvas->simulatePress(PointerButton::LEFT, 2, 2, 1, $none))->toBeTrue()
        ->and($canvas->simulateMove(4, 4, $none))->toBeTrue()
        ->and($canvas->simulateRelease(PointerButton::LEFT, 4, 4, $none))->toBeTrue()
        ->and(array_map(fn (object $mail): string => $mail::class, $toolkit->mailbox()->drain()))->toBe([CanvasPressed::class]);

    $canvas->listen();

    expect($canvas->listening())->toBe([])
        ->and(end($canvas->listened))->toBe([]);
});

it('leaves a toolkit that has taken up none of the hooks working', function () {
    [$kit, , $window] = canvasPointerKit();

    $canvas = new class('plain', $kit, null, new PixelSurface()) extends TKCanvas {
        public function native(): object { return $this; }
        protected function bootstrapNative(): void {}
        protected function applyVisible(bool $visible): void {}
        protected function applyEnabled(bool $enabled): void {}
        protected function destroyNative(): void {}
        protected function unsuited(DrawingSurface $surface): ?string { return null; }
        protected function realized(): bool { return true; }
        protected function measure(): SurfaceGeometry { return new SurfaceGeometry(10, 10); }
        protected function back(DrawingSurface $surface): ?SurfaceBacking { return new SurfaceBacking(); }
    };
    $kit->settle();

    $cursors = [new CanvasCursor(new Rect(0, 0, 5, 5), Cursor::TEXT)];
    $tooltips = [new CanvasTooltip(new Rect(0, 0, 5, 5), 'Whole text')];
    $canvas->listen(CanvasEvent::PRESS)->setCursors($cursors)->setTooltips($tooltips);

    expect($canvas->listening())->toBe([CanvasEvent::PRESS])
        ->and($canvas->cursors())->toBe($cursors)
        ->and($canvas->tooltips())->toBe($tooltips);

    $canvas->remove();
    $window->close();
});

it('posts a press, the moves past its edge and the release, in its own points', function () {
    [$canvas, $toolkit] = pointedCanvas(CanvasEvent::PRESS, CanvasEvent::MOVE, CanvasEvent::RELEASE);
    $shift = new Modifiers(shift: true);
    $none = new Modifiers();
    $from = ['main', 'root.stage', $canvas->uuid()];

    expect($canvas->simulatePress(PointerButton::LEFT, 10.5, 20.25, 3, $shift))->toBeTrue()
        ->and($canvas->simulateMove(-4.0, 130.0, $shift))->toBeTrue()
        ->and($canvas->simulateRelease(PointerButton::LEFT, 260.0, -8.5, $none))->toBeTrue()
        ->and($toolkit->mailbox()->drain())->toEqual([
            new CanvasPressed(...$from, x: 10.5, y: 20.25, button: PointerButton::LEFT, clicks: 3, modifiers: $shift),
            new CanvasMoved(...$from, x: -4.0, y: 130.0, buttons: [PointerButton::LEFT], modifiers: $shift),
            new CanvasReleased(...$from, x: 260.0, y: -8.5, button: PointerButton::LEFT, clicks: 3, modifiers: $none),
        ]);

    // Two buttons are held at once, each with the count of its own press.
    $canvas->simulatePress(PointerButton::LEFT, 1, 1, 1, $none);
    $canvas->simulatePress(PointerButton::RIGHT, 1, 1, 2, $none);
    $canvas->simulateMove(2, 2, $none);
    $canvas->simulateRelease(PointerButton::LEFT, 2, 2, $none);
    $canvas->simulateMove(3, 3, $none);
    $canvas->simulateRelease(PointerButton::RIGHT, 3, 3, $none);
    $mail = $toolkit->mailbox()->drain();

    expect($mail[2]->buttons)->toBe([PointerButton::LEFT, PointerButton::RIGHT])
        ->and($mail[3]->clicks)->toBe(1)
        ->and($mail[4]->buttons)->toBe([PointerButton::RIGHT])
        ->and($mail[5]->clicks)->toBe(2);
});

it('takes no release whose press was not its own, and releases a button before it is pressed again', function () {
    [$canvas, $toolkit] = pointedCanvas(CanvasEvent::PRESS, CanvasEvent::RELEASE);
    $none = new Modifiers();

    expect($canvas->simulateRelease(PointerButton::LEFT, 5, 5, $none))->toBeFalse()
        ->and($toolkit->mailbox()->drain())->toBe([]);

    $canvas->simulatePress(PointerButton::LEFT, 5, 5, 1, $none);
    $canvas->simulatePress(PointerButton::LEFT, 6, 6, 2, $none);
    $mail = $toolkit->mailbox()->drain();

    expect(array_map(fn (object $piece): string => $piece::class, $mail))
        ->toBe([CanvasPressed::class, CanvasReleased::class, CanvasPressed::class])
        ->and([$mail[1]->x, $mail[1]->clicks])->toBe([6.0, 1])
        ->and($mail[2]->clicks)->toBe(2);
});

it('keeps only the latest move of a run, and keeps every run in its place', function () {
    [$canvas, $toolkit] = pointedCanvas(...CanvasEvent::cases());
    $none = new Modifiers();

    $canvas->simulateMove(1, 1, $none);
    $canvas->simulateMove(2, 2, $none);
    $canvas->simulatePress(PointerButton::LEFT, 2, 2, 1, $none);
    $canvas->simulateMove(3, 3, $none);
    $canvas->simulateMove(4, 4, $none);
    $mail = $toolkit->mailbox()->drain();

    expect(array_map(fn (object $piece): array => [$piece::class, $piece->x], $mail))
        ->toBe([[CanvasMoved::class, 2.0], [CanvasPressed::class, 2.0], [CanvasMoved::class, 4.0]]);

    // A move to where the pointer was already reported is none.
    expect($canvas->simulateMove(4, 4, $none))->toBeTrue()
        ->and($toolkit->mailbox()->drain())->toBe([]);
});

it('posts every scroll, and where the pointer came over it and went off', function () {
    [$canvas, $toolkit] = pointedCanvas(CanvasEvent::ENTER, CanvasEvent::LEAVE, CanvasEvent::SCROLL);
    $alt = new Modifiers(alt: true);
    $from = ['main', 'root.stage', $canvas->uuid()];

    expect($canvas->simulateEnter(0, 9, $alt))->toBeTrue()
        ->and($canvas->simulateScroll(0.0, 1.0, false, 5, 6, $alt))->toBeTrue()
        ->and($canvas->simulateScroll(-2.5, 7.25, true, 5, 6, $alt))->toBeTrue()
        ->and($canvas->simulateLeave(-1, 9, $alt))->toBeTrue()
        ->and($toolkit->mailbox()->drain())->toEqual([
            new CanvasEntered(...$from, x: 0.0, y: 9.0, modifiers: $alt),
            new CanvasScrolled(...$from, dx: 0.0, dy: 1.0, precise: false, x: 5.0, y: 6.0, modifiers: $alt),
            new CanvasScrolled(...$from, dx: -2.5, dy: 7.25, precise: true, x: 5.0, y: 6.0, modifiers: $alt),
            new CanvasLeft(...$from, x: -1.0, y: 9.0, modifiers: $alt),
        ]);

    // A touchpad says when fingers rest on it and leave it, with no distance: the canvas's, and no scroll.
    expect($canvas->simulateScroll(0.0, -0.0, true, 5, 6, $alt))->toBeTrue()
        ->and($toolkit->mailbox()->drain())->toBe([]);

    $canvas->setEnabled(false);

    expect($canvas->simulateScroll(0.0, 0.0, true, 5, 6, $alt))->toBeFalse();
});

it('lets go of what it held, with no mail, when the program ends the drag', function (Closure $end) {
    [$canvas, $toolkit] = pointedCanvas(CanvasEvent::PRESS, CanvasEvent::RELEASE, CanvasEvent::MOVE);
    $none = new Modifiers();
    $canvas->simulatePress(PointerButton::LEFT, 5, 5, 1, $none);
    $toolkit->mailbox()->drain();

    $end($canvas);

    expect($canvas->simulateRelease(PointerButton::LEFT, 5, 5, $none))->toBeFalse()
        ->and($toolkit->mailbox()->drain())->toBe([]);
})->with([
    'disabled' => [fn (TestCanvas $canvas) => $canvas->setEnabled(false)],
    'disabled and enabled again' => [fn (TestCanvas $canvas) => $canvas->setEnabled(false)->setEnabled(true)],
    'hidden' => [fn (TestCanvas $canvas) => $canvas->hide()],
    'hidden at once' => [fn (TestCanvas $canvas) => $canvas->hideAtOnce()],
    'told to listen for no button' => [fn (TestCanvas $canvas) => $canvas->listen(CanvasEvent::SCROLL)],
    'removed' => [fn (TestCanvas $canvas) => $canvas->remove()],
]);

it('takes nothing while it is disabled', function () {
    [$canvas, $toolkit] = pointedCanvas(...CanvasEvent::cases());
    $none = new Modifiers();
    $canvas->setEnabled(false);

    expect($canvas->simulateEnter(1, 1, $none))->toBeFalse()
        ->and($canvas->simulateMove(2, 2, $none))->toBeFalse()
        ->and($canvas->simulatePress(PointerButton::LEFT, 2, 2, 1, $none))->toBeFalse()
        ->and($canvas->simulateScroll(0, 1, false, 2, 2, $none))->toBeFalse()
        ->and($canvas->simulateLeave(1, 1, $none))->toBeFalse()
        ->and($toolkit->mailbox()->drain())->toBe([]);
});

it('keeps cursor areas side by side or nested, and leaves out the ones that partly overlap or are empty', function () {
    [$canvas] = pointedCanvas();
    $log = test()->app['log'];

    $outer = new CanvasCursor(new Rect(0, 0, 100, 50), Cursor::TEXT);
    $inner = new CanvasCursor(new Rect(10, 10, 5, 5), Cursor::POINTER);
    $beside = new CanvasCursor(new Rect(100, 0, 4, 50), Cursor::RESIZE_HORIZONTAL);
    $partly = new CanvasCursor(new Rect(90, 40, 30, 30), Cursor::NOT_ALLOWED);
    $declared = [$outer, $inner, $beside, $partly];

    expect($canvas->setCursors($declared)->cursors())->toBe([$outer, $inner, $beside])
        ->and($canvas->appliedCursors)->toBe([[$outer, $inner, $beside]])
        ->and($log->logged('Canvas [root.stage] left out a cursor area: it partly overlaps another.'))->toBeTrue();

    // The same list again is no change, so it is not refused and logged with every render.
    $logged = count($log->warnings);
    $canvas->setCursors($declared);

    expect($log->warnings)->toHaveCount($logged)
        ->and($canvas->appliedCursors)->toHaveCount(1);

    $canvas->setCursors([$outer, new CanvasCursor(new Rect(0, 0, 100, 50), Cursor::POINTER)]);

    expect($canvas->cursors())->toBe([$outer]);

    $canvas->setCursors([new CanvasCursor(new Rect(0, 0, 0, 50), Cursor::TEXT)]);

    expect($canvas->cursors())->toBe([])
        ->and($log->logged('Canvas [root.stage] left out a cursor area: it is empty.'))->toBeTrue();
});

it('leaves out tooltip areas that overlap, nested ones too, or have nothing to show', function () {
    [$canvas] = pointedCanvas();
    $log = test()->app['log'];

    $first = new CanvasTooltip(new Rect(0, 0, 100, 20), 'First');
    $second = new CanvasTooltip(new Rect(0, 20, 100, 20), 'Second');
    $nested = new CanvasTooltip(new Rect(10, 5, 5, 5), 'Nested');

    expect($canvas->setTooltips([$first, $second, $nested])->tooltips())->toBe([$first, $second])
        ->and($canvas->appliedTooltips)->toBe([[$first, $second]])
        ->and($log->logged('Canvas [root.stage] left out a tooltip area: it overlaps another.'))->toBeTrue();

    // Texts PHP takes for the same number still read differently.
    $canvas->setTooltips([new CanvasTooltip(new Rect(0, 0, 10, 10), '1')]);
    $canvas->setTooltips([new CanvasTooltip(new Rect(0, 0, 10, 10), '1.0')]);

    expect($canvas->tooltips()[0]->text)->toBe('1.0');

    $canvas->setTooltips([new CanvasTooltip(new Rect(0, 0, 10, 10), ''), new CanvasTooltip(new Rect(0, 0, 10, -1), 'Flat')]);

    expect($canvas->tooltips())->toBe([])
        ->and($log->logged('Canvas [root.stage] left out a tooltip area: it is empty.'))->toBeTrue();
});

it('refuses a list holding something else, and any call once it is removed', function () {
    [$canvas] = pointedCanvas(CanvasEvent::PRESS);
    $cursor = new CanvasCursor(new Rect(0, 0, 5, 5), Cursor::TEXT);
    $canvas->setCursors([$cursor]);

    expect(fn () => $canvas->setCursors([new Rect(0, 0, 1, 1)]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $canvas->setTooltips(['text']))->toThrow(InvalidArgumentException::class)
        ->and($canvas->cursors())->toBe([$cursor]);

    $canvas->remove();

    expect($canvas->simulatePress(PointerButton::LEFT, 1, 1, 1, new Modifiers()))->toBeFalse()
        ->and(fn () => $canvas->listen(CanvasEvent::PRESS))->toThrow(ToolkitException::class)
        ->and(fn () => $canvas->setCursors([]))->toThrow(ToolkitException::class)
        ->and(fn () => $canvas->setTooltips([]))->toThrow(ToolkitException::class);
});

it('hands its areas to the library once attached, when they change, and after a resize', function () {
    [$kit] = canvasPointerKit();

    /** @var TestCanvas $canvas */
    $canvas = $kit->column('root')->canvas('stage', new ShaderSurface());
    $cursors = [new CanvasCursor(new Rect(0, 0, 50, 50), Cursor::TEXT)];
    $tooltips = [new CanvasTooltip(new Rect(0, 0, 50, 50), 'Whole text')];
    $canvas->setCursors($cursors)->setTooltips($tooltips);
    $kit->settle();

    expect($canvas->appliedCursors)->toBe([])
        ->and($canvas->appliedTooltips)->toBe([])
        ->and($canvas->cursors())->toBe($cursors);

    $canvas->layOut(400, 200);
    $kit->settle();

    expect($canvas->appliedCursors)->toBe([$cursors])
        ->and($canvas->appliedTooltips)->toBe([$tooltips]);

    $canvas->setCursors([new CanvasCursor(new Rect(0, 0, 50, 50), Cursor::TEXT)]);
    $canvas->setTooltips([new CanvasTooltip(new Rect(0, 0, 50, 50), 'Whole text')]);
    $kit->settle();

    expect($canvas->appliedCursors)->toHaveCount(1)
        ->and($canvas->appliedTooltips)->toHaveCount(1);

    $canvas->layOut(600, 300);
    $kit->settle();

    expect($canvas->appliedCursors)->toBe([$cursors, $cursors])
        ->and($canvas->appliedTooltips)->toBe([$tooltips, $tooltips]);

    $canvas->setCursors([])->setTooltips([]);

    expect(end($canvas->appliedCursors))->toBe([])
        ->and(end($canvas->appliedTooltips))->toBe([]);
});

it('runs a Sharp view\'s pointer handlers and takes its areas, listening only for the events it handles', function () {
    $tmp = sys_get_temp_dir().'/topside-canvas-pointer-'.bin2hex(random_bytes(4));
    $resources = "{$tmp}/resources";
    $cache = "{$tmp}/cache";
    mkdir($resources, 0775, true);

    file_put_contents("{$resources}/pointed.sharp.php", <<<'SHARP'
@script
use Surface\Contracts\Drawing\DrawingSurface;

public ?DrawingSurface $surface = null;

public array $cursors = [];

public array $tooltips = [];

/** @var list<array<int, mixed>> */
public array $heard = [];

public function press(mixed ...$given): void { $this->heard[] = ['press', ...$given]; }

public function release(mixed ...$given): void { $this->heard[] = ['release', ...$given]; }

public function move(mixed ...$given): void { $this->heard[] = ['move', ...$given]; }

public function enter(mixed ...$given): void { $this->heard[] = ['enter', ...$given]; }

public function leave(mixed ...$given): void { $this->heard[] = ['leave', ...$given]; }

public function scroll(mixed ...$given): void { $this->heard[] = ['scroll', ...$given]; }
@endscript

@template
<Column name="page">
    <Canvas name="stage" key="stage" :surface="$surface" :cursors="$cursors" :tooltips="$tooltips"
        @press="press" @release="release" @move="move" @enter="enter" @leave="leave" @scroll="scroll" />
    <Canvas name="wheel" key="wheel" @scroll="scroll" :surface="null" />
</Column>
@endtemplate
SHARP);

    $class = (new Sharp($resources, $cache))->view('pointed');

    [$kit, $toolkit, $window] = canvasPointerKit();
    $root = $kit->column('root');
    $component = new $class();
    $component->surface = new PixelSurface();
    $component->cursors = [new CanvasCursor(new Rect(0, 0, 50, 50), Cursor::TEXT)];
    $component->tooltips = [new CanvasTooltip(new Rect(0, 0, 50, 50), 'Whole text')];

    $view = new MountedView($component, $root, new Mount(kit: $kit), test()->app);
    $view->render();

    /** @var TestCanvas $canvas */
    $canvas = $root->find('page.stage');
    $canvas->layOut(400, 200);
    $kit->settle();
    $toolkit->mailbox()->drain();

    expect($canvas->listening())->toBe([
        CanvasEvent::PRESS, CanvasEvent::RELEASE, CanvasEvent::MOVE, CanvasEvent::ENTER, CanvasEvent::LEAVE, CanvasEvent::SCROLL,
    ])
        ->and($root->find('page.wheel')->listening())->toBe([CanvasEvent::SCROLL])
        ->and($canvas->cursors())->toBe($component->cursors)
        ->and($canvas->tooltips())->toBe($component->tooltips);

    $shift = new Modifiers(shift: true);
    $canvas->simulateEnter(1, 2, $shift);
    $canvas->simulatePress(PointerButton::LEFT, 3, 4, 2, $shift);
    $canvas->simulateMove(5, 6, $shift);
    $canvas->simulateRelease(PointerButton::LEFT, 7, 8, $shift);
    $canvas->simulateScroll(0.5, -1.5, true, 9, 10, $shift);
    $canvas->simulateLeave(11, 12, $shift);

    foreach ($toolkit->mailbox()->drain() as $mail) {
        expect($view->dispatch($mail))->toBeTrue();
    }

    expect($component->heard)->toBe([
        ['enter', 1.0, 2.0, $shift],
        ['press', 3.0, 4.0, PointerButton::LEFT, 2, $shift],
        ['move', 5.0, 6.0, [PointerButton::LEFT], $shift],
        ['release', 7.0, 8.0, PointerButton::LEFT, 2, $shift],
        ['scroll', 0.5, -1.5, true, 9.0, 10.0, $shift],
        ['leave', 11.0, 12.0, $shift],
    ])
        ->and($root->find('page.stage'))->toBe($canvas)
        ->and($canvas->listened)->toHaveCount(1)
        ->and($canvas->appliedCursors)->toHaveCount(1);

    // A view that declares other areas has them set by its next render.
    $component->cursors = [];
    $view->render();

    expect($canvas->cursors())->toBe([])
        ->and($canvas->appliedCursors)->toHaveCount(2)
        ->and($canvas->appliedTooltips)->toHaveCount(1);

    $view->unmount();
    $window->close();
    array_map('unlink', glob("{$cache}/*") ?: []);
    @unlink("{$resources}/pointed.sharp.php");
    @rmdir($cache);
    @rmdir($resources);
    @rmdir($tmp);
});

it('refuses areas written as text in a template', function (string $attribute) {
    $source = <<<SHARP
@template
<Column>
    <Canvas :surface="\$surface" {$attribute} />
</Column>
@endtemplate
SHARP;

    expect(fn () => (new Compiler())->compile($source, 'CanvasLiteralAreas'))
        ->toThrow(SharpCompileError::class, '<Canvas> takes ['.strtok($attribute, '=').'] only bound');
})->with(['cursors="text"', 'tooltips="Whole text"', 'cursors']);
