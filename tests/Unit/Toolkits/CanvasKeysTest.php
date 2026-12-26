<?php

use Surface\Toolkits\Kit;
use Surface\Drawing\PixelSurface;
use Surface\Toolkits\UI\TKCanvas;
use Surface\Toolkits\Views\Mount;
use Surface\Toolkits\Views\Sharp;
use Surface\Toolkits\UI\KeyboardFocus;
use Surface\Toolkits\Views\MountedView;
use Surface\Toolkits\Views\Sharp\Compiler;
use Surface\Toolkits\Views\Sharp\SharpCompileError;
use Surface\Contracts\Input\Key;
use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Drawing\SurfaceBacking;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Toolkits\UI\TextMotion;
use Surface\Contracts\Toolkits\UI\TextCommand;
use Surface\Contracts\Toolkits\UI\CanvasEvent;
use Surface\Contracts\Toolkits\Exceptions\ToolkitException;
use Surface\Contracts\Toolkits\Mail\Views\CanvasBlurred;
use Surface\Contracts\Toolkits\Mail\Views\CanvasFocused;
use Surface\Contracts\Toolkits\Mail\Views\CanvasCommanded;
use Surface\Contracts\Toolkits\Mail\Views\CanvasKeyPressed;
use Surface\Contracts\Toolkits\Mail\Views\CanvasKeyReleased;
use Surface\Contracts\Toolkits\Mail\Views\CanvasTextEntered;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestCanvas;
use Venusian\Topside\Tests\Fixtures\Toolkits\FakeHybridWindow;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestToolkitBridge;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

/**
 * A Kit on a window the test toolkit holds open, with its toolkit bridge. No window comes on screen.
 *
 * @return array{Kit, TestToolkitBridge, FakeHybridWindow}
 */
function canvasKeysKit(): array
{
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();

    $toolkitBridge = new TestToolkitBridge(test()->app);
    $window = new FakeHybridWindow('main', $windowBridge);

    return [$toolkitBridge->kit($window), $toolkitBridge, $window];
}

/**
 * An attached canvas that takes the focus, with nothing waiting in the mailbox.
 *
 * @return array{TestCanvas, TestToolkitBridge, FakeHybridWindow, Kit}
 */
function keyedCanvas(CanvasEvent ...$events): array
{
    [$kit, $toolkit, $window] = canvasKeysKit();

    /** @var TestCanvas $canvas */
    $canvas = $kit->column('root')->canvas('stage', new PixelSurface());
    $canvas->layOut(400, 200)->listen(...$events)->setFocusable(true);
    $kit->settle();
    $toolkit->mailbox()->drain();

    return [$canvas, $toolkit, $window, $kit];
}

/**
 * @return list<string> the short class names of the mail waiting, in order
 */
function canvasKeysMail(TestToolkitBridge $toolkit): array
{
    return array_map(fn (object $mail): string => (new ReflectionClass($mail))->getShortName(), $toolkit->mailbox()->drain());
}

/**
 * @return list<string> each warning logged so far
 */
function canvasKeysLog(): array
{
    return array_column(test()->app['log']->warnings, 'message');
}

it('takes no key, text or command, and no focus, until it is focusable', function () {
    [$canvas, $toolkit] = keyedCanvas(...CanvasEvent::cases());
    $canvas->setFocusable(false);

    expect($canvas->focusable())->toBeFalse()
        ->and($canvas->focus())->toBeFalse()
        ->and(canvasKeysLog())->toContain('Canvas [root.stage] did not take the focus: it is not focusable.')
        ->and($canvas->focusAsked)->toBe([])
        ->and($canvas->simulateKeyPress(Key::KEY_A))->toBeFalse()
        ->and($canvas->simulateText('a'))->toBeFalse()
        ->and($canvas->simulateCommand(TextCommand::MOVE, TextMotion::LEFT))->toBeFalse();

    // Focusable, but without the focus.
    $canvas->setFocusable(true);

    expect($canvas->focused())->toBeFalse()
        ->and($canvas->simulateKeyPress(Key::KEY_A))->toBeFalse()
        ->and($canvas->simulateText('a'))->toBeFalse()
        ->and($canvas->simulateCommand(TextCommand::NEW_LINE))->toBeFalse()
        ->and(canvasKeysMail($toolkit))->toBe([]);
});

it('refuses the focus while disabled, hidden or without a surface, and when its library does not give it', function () {
    [$canvas, $toolkit, , $kit] = keyedCanvas(CanvasEvent::FOCUS);

    expect($canvas->setEnabled(false)->focus())->toBeFalse()
        ->and($canvas->setEnabled(true)->setVisible(false)->focus())->toBeFalse();

    $canvas->setVisible(true)->givesFocus = false;

    expect($canvas->focus())->toBeFalse()
        ->and($canvas->focused())->toBeFalse()
        ->and($canvas->focusAsked)->toBe([true])
        ->and($kit->content()->canvas('empty')->setFocusable(true)->focus())->toBeFalse()
        ->and(canvasKeysLog())->toContain('Canvas [root.stage] did not take the focus: it is disabled.')
        ->toContain('Canvas [root.stage] did not take the focus: it is hidden.')
        ->toContain('Canvas [root.stage] did not take the focus: its library did not give it.')
        ->toContain('Canvas [root.empty] did not take the focus: it has no surface.')
        ->and(canvasKeysMail($toolkit))->toBe([]);

    $canvas->remove();

    expect(fn () => $canvas->focus())->toThrow(ToolkitException::class)
        ->and(fn () => $canvas->setFocusable(false))->toThrow(ToolkitException::class)
        ->and(fn () => $canvas->setTakesTab(true))->toThrow(ToolkitException::class);
});

it('leaves a toolkit that has taken up none of the hooks working, without the focus', function () {
    [$kit, $toolkit] = canvasKeysKit();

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
    $canvas->listen(...CanvasEvent::cases())->setFocusable(true)->setTakesTab(true);
    $kit->settle();
    $toolkit->mailbox()->drain();

    expect($canvas->focusable())->toBeTrue()
        ->and($canvas->takesTab())->toBeTrue()
        ->and($canvas->focus())->toBeFalse()
        ->and(canvasKeysLog())->toContain('Canvas [plain] did not take the focus: its library did not give it.');

    $canvas->setEnabled(false)->setVisible(false)->setFocusable(false);
    $canvas->remove();

    expect($toolkit->mailbox()->drain())->toBe([]);
});

it('takes the focus asked for before it is in a window once it is attached', function () {
    [$kit, $toolkit] = canvasKeysKit();
    /** @var TestCanvas $canvas */
    $canvas = $kit->column('root')->canvas('stage', new PixelSurface());
    $canvas->listen(CanvasEvent::FOCUS)->setFocusable(true);

    expect($canvas->focus())->toBeTrue()
        ->and($canvas->focused())->toBeFalse()
        ->and($canvas->appliedFocusable)->toBe([])
        ->and($canvas->focusAsked)->toBe([]);

    $canvas->layOut(100, 100);
    $kit->settle();

    expect($canvas->focused())->toBeTrue()
        ->and($canvas->appliedFocusable)->toBe([true])
        ->and($canvas->focusAsked)->toBe([true])
        ->and(canvasKeysMail($toolkit))->toBe(['CanvasAttached', 'CanvasFocused']);
});

it('posts each change of the focus once, whoever moved it', function () {
    [$canvas, $toolkit] = keyedCanvas(CanvasEvent::FOCUS, CanvasEvent::BLUR);

    expect($canvas->focus())->toBeTrue()
        ->and($canvas->focus())->toBeTrue()
        ->and($canvas->focusAsked)->toBe([true]);

    $canvas->simulateFocus(true);
    $canvas->simulateFocus(false);
    $canvas->simulateFocus(false);

    expect($toolkit->mailbox()->drain())->toEqual([
        new CanvasFocused('main', 'root.stage', $canvas->uuid()),
        new CanvasBlurred('main', 'root.stage', $canvas->uuid()),
    ])->and($canvas->focused())->toBeFalse();
});

it('posts keys with their modifiers, and a repeat only of a key seen going down', function () {
    [$canvas, $toolkit] = keyedCanvas(CanvasEvent::KEY_PRESS, CanvasEvent::KEY_RELEASE);
    $canvas->simulateFocus(true);
    $shift = new Modifiers(shift: true);
    $id = ['main', 'root.stage', $canvas->uuid()];

    // A library may say a modifier key's own modifier as it was before the key, or after it.
    expect($canvas->simulateKeyPress(Key::SHIFT_LEFT))->toBeTrue()
        ->and($canvas->simulateKeyPress(Key::KEY_A, $shift, true))->toBeTrue()
        ->and($canvas->simulateKeyPress(Key::KEY_A, $shift, true))->toBeTrue()
        ->and($canvas->simulateKeyPress(Key::KEY_A, $shift))->toBeTrue()
        ->and($canvas->simulateKeyRelease(Key::KEY_A, $shift))->toBeTrue()
        ->and($canvas->simulateKeyRelease(Key::KEY_A, $shift))->toBeFalse()
        ->and($canvas->simulateKeyRelease(Key::SHIFT_LEFT, $shift))->toBeTrue()
        ->and($toolkit->mailbox()->drain())->toEqual([
            new CanvasKeyPressed(...$id, key: Key::SHIFT_LEFT, modifiers: $shift, repeat: false),
            new CanvasKeyPressed(...$id, key: Key::KEY_A, modifiers: $shift, repeat: false),
            new CanvasKeyPressed(...$id, key: Key::KEY_A, modifiers: $shift, repeat: true),
            new CanvasKeyPressed(...$id, key: Key::KEY_A, modifiers: $shift, repeat: true),
            new CanvasKeyReleased(...$id, key: Key::KEY_A, modifiers: $shift),
            new CanvasKeyReleased(...$id, key: Key::SHIFT_LEFT, modifiers: new Modifiers()),
        ]);

    // A canvas told of releases alone still knows which keys went down on it.
    $canvas->listen(CanvasEvent::KEY_RELEASE);
    $canvas->simulateKeyPress(Key::KEY_B);
    $canvas->simulateKeyRelease(Key::KEY_B);

    expect(canvasKeysMail($toolkit))->toBe(['CanvasKeyReleased']);

    // One that stops listening for keys lets go of them without a word.
    $canvas->simulateKeyPress(Key::KEY_B);
    $canvas->listen();
    $canvas->listen(CanvasEvent::KEY_RELEASE);

    expect($canvas->simulateKeyRelease(Key::KEY_B))->toBeFalse()
        ->and(canvasKeysMail($toolkit))->toBe([]);
});

it('releases the keys held when it loses the focus or its window loses the keyboard', function () {
    [$canvas, $toolkit, $window] = keyedCanvas(CanvasEvent::BLUR, CanvasEvent::KEY_RELEASE);
    $canvas->simulateFocus(true);
    $canvas->simulateKeyPress(Key::KEY_A);
    $canvas->simulateKeyPress(Key::KEY_B);
    $window->simulateFocus(false);

    // The canvas still has its window's focus: only the keys are let go.
    expect(canvasKeysMail($toolkit))->toBe(['CanvasKeyReleased', 'CanvasKeyReleased', 'WindowFocusLost'])
        ->and($canvas->focused())->toBeTrue()
        ->and($canvas->simulateKeyRelease(Key::KEY_A))->toBeFalse();

    $canvas->simulateKeyPress(Key::KEY_C);
    $canvas->simulateFocus(false);

    expect(canvasKeysMail($toolkit))->toBe(['CanvasKeyReleased', 'CanvasBlurred']);

    // A canvas that is gone no longer hears of its window.
    $canvas->simulateFocus(true);
    $canvas->simulateKeyPress(Key::KEY_D);
    $canvas->remove();
    $window->simulateFocus(false);

    expect(canvasKeysMail($toolkit))->toBe(['WindowFocusLost']);
});

it('posts committed text without its control characters', function () {
    [$canvas, $toolkit] = keyedCanvas(CanvasEvent::TEXT);
    $canvas->simulateFocus(true);

    expect($canvas->simulateText("\u{E9}"))->toBeTrue()
        ->and($canvas->simulateText("a\rb\x7F\u{85}"))->toBeTrue()
        ->and($canvas->simulateText("\x1B"))->toBeTrue()
        ->and($toolkit->mailbox()->drain())->toEqual([
            new CanvasTextEntered('main', 'root.stage', $canvas->uuid(), "\u{E9}"),
            new CanvasTextEntered('main', 'root.stage', $canvas->uuid(), 'ab'),
        ]);
});

it('posts an editing command with its motion', function () {
    [$canvas, $toolkit] = keyedCanvas(CanvasEvent::COMMAND);
    $canvas->simulateFocus(true);

    expect($canvas->simulateCommand(TextCommand::DELETE, TextMotion::WORD_BACKWARD))->toBeTrue()
        ->and($canvas->simulateCommand(TextCommand::NEW_LINE))->toBeTrue()
        ->and($canvas->simulateText('a'))->toBeFalse()
        ->and($toolkit->mailbox()->drain())->toEqual([
            new CanvasCommanded('main', 'root.stage', $canvas->uuid(), TextCommand::DELETE, TextMotion::WORD_BACKWARD),
            new CanvasCommanded('main', 'root.stage', $canvas->uuid(), TextCommand::NEW_LINE, null),
        ]);
});

it('keeps the order of keys, text, commands and focus among a pointer\'s moves', function () {
    [$canvas, $toolkit] = keyedCanvas(...CanvasEvent::cases());
    $none = new Modifiers();

    $canvas->simulateMove(1, 1, $none);
    $canvas->simulateFocus(true);
    $canvas->simulateMove(2, 2, $none);
    $canvas->simulateKeyPress(Key::KEY_A);
    $canvas->simulateMove(3, 3, $none);
    $canvas->simulateText('a');
    $canvas->simulateMove(4, 4, $none);
    $canvas->simulateCommand(TextCommand::CANCEL);
    $canvas->simulateMove(5, 5, $none);
    $canvas->simulateKeyRelease(Key::KEY_A);
    $canvas->simulateMove(6, 6, $none);
    $canvas->simulateMove(7, 7, $none);

    expect(canvasKeysMail($toolkit))->toBe([
        'CanvasMoved', 'CanvasFocused', 'CanvasMoved', 'CanvasKeyPressed', 'CanvasMoved', 'CanvasTextEntered',
        'CanvasMoved', 'CanvasCommanded', 'CanvasMoved', 'CanvasKeyReleased', 'CanvasMoved',
    ]);
});

it('gives the focus up, with a blur, when it can no longer have it', function (string $how) {
    [$canvas, $toolkit] = keyedCanvas(CanvasEvent::BLUR, CanvasEvent::KEY_RELEASE);
    $canvas->focus();
    $canvas->simulateKeyPress(Key::KEY_A);

    match ($how) {
        'disabled' => $canvas->setEnabled(false),
        'hidden' => $canvas->setVisible(false),
        'hidden at once' => $canvas->hideAtOnce(),
        'not focusable' => $canvas->setFocusable(false),
    };

    expect($canvas->focused())->toBeFalse()
        ->and($canvas->focusAsked)->toBe([true, false])
        ->and(canvasKeysMail($toolkit))->toBe(['CanvasKeyReleased', 'CanvasBlurred']);
})->with(['disabled', 'hidden', 'hidden at once', 'not focusable']);

it('posts nothing when it is removed with the focus', function () {
    [$canvas, $toolkit] = keyedCanvas(...CanvasEvent::cases());
    $canvas->focus();
    $canvas->simulateKeyPress(Key::KEY_A);
    $toolkit->mailbox()->drain();
    $canvas->remove();
    $canvas->simulateFocus(false);

    expect($canvas->focused())->toBeFalse()
        ->and($toolkit->mailbox()->drain())->toBe([]);
});

it('tells its library whether it takes the focus only when that changes', function () {
    [$canvas] = keyedCanvas();
    $canvas->setFocusable(true)->setFocusable(false)->setFocusable(false);

    expect($canvas->appliedFocusable)->toBe([true, false]);
});

it('keeps a wish for the focus until a canvas is bound to the handle', function () {
    [$canvas, $toolkit] = keyedCanvas(CanvasEvent::FOCUS);
    $focus = new KeyboardFocus();

    expect($focus->held())->toBeFalse()
        ->and($focus->take())->toBeTrue();

    $focus->bind($canvas);

    expect($focus->held())->toBeTrue()
        ->and(canvasKeysMail($toolkit))->toBe(['CanvasFocused']);

    // Bound again without a wish, it takes nothing.
    $canvas->simulateFocus(false);
    $focus->bind($canvas);

    expect($focus->held())->toBeFalse();

    $canvas->remove();

    expect($focus->held())->toBeFalse()
        ->and($focus->take())->toBeTrue();
});

it('runs a Sharp view\'s keyboard handlers, and gives its canvas the focus its handle asked for', function () {
    $tmp = sys_get_temp_dir().'/topside-canvas-keys-'.bin2hex(random_bytes(4));
    $resources = "{$tmp}/resources";
    $cache = "{$tmp}/cache";
    mkdir($resources, 0775, true);

    file_put_contents("{$resources}/keyed.sharp.php", <<<'SHARP'
@script
use Surface\Toolkits\UI\KeyboardFocus;
use Surface\Contracts\Drawing\DrawingSurface;

public ?DrawingSurface $surface = null;

public ?KeyboardFocus $keyboard = null;

public bool $tabs = false;

/** @var list<array<int, mixed>> */
public array $heard = [];

public function mounted(): void
{
    parent::mounted();
    $this->keyboard = new KeyboardFocus();
    $this->keyboard->take();
}

public function focused(mixed ...$given): void { $this->heard[] = ['focus', ...$given]; }

public function blurred(mixed ...$given): void { $this->heard[] = ['blur', ...$given]; }

public function press(mixed ...$given): void { $this->heard[] = ['keyPress', ...$given]; }

public function release(mixed ...$given): void { $this->heard[] = ['keyRelease', ...$given]; }

public function insert(mixed ...$given): void { $this->heard[] = ['text', ...$given]; }

public function command(mixed ...$given): void { $this->heard[] = ['command', ...$given]; }
@endscript

@template
<Column name="page">
    <Canvas name="stage" key="stage" :surface="$surface" focusable :takesTab="$tabs" :focus="$keyboard"
        @focus="focused" @blur="blurred" @keyPress="press" @keyRelease="release" @text="insert" @command="command" />
    <Canvas name="plain" key="plain" :surface="null" />
</Column>
@endtemplate
SHARP);

    $class = (new Sharp($resources, $cache))->view('keyed');

    [$kit, $toolkit, $window] = canvasKeysKit();
    $root = $kit->column('root');
    $component = new $class();
    $component->surface = new PixelSurface();

    $view = new MountedView($component, $root, new Mount(kit: $kit), test()->app);
    $view->render();

    /** @var TestCanvas $canvas */
    $canvas = $root->find('page.stage');
    $canvas->layOut(400, 200);
    $kit->settle();

    expect($canvas->listening())->toBe([
        CanvasEvent::FOCUS, CanvasEvent::BLUR, CanvasEvent::KEY_PRESS, CanvasEvent::KEY_RELEASE, CanvasEvent::TEXT, CanvasEvent::COMMAND,
    ])
        ->and($canvas->focusable())->toBeTrue()
        ->and($canvas->takesTab())->toBeFalse()
        ->and($component->keyboard->held())->toBeTrue()
        ->and($root->find('page.plain')->focusable())->toBeFalse()
        ->and($root->find('page.plain')->listening())->toBe([]);

    $control = new Modifiers(control: true);
    $canvas->simulateKeyPress(Key::KEY_K, $control);
    $canvas->simulateCommand(TextCommand::DELETE, TextMotion::PARAGRAPH_END);
    $canvas->simulateKeyRelease(Key::KEY_K, $control);
    $canvas->simulateText('k');
    $canvas->simulateFocus(false);
    $component->tabs = true;

    foreach (array_slice($toolkit->mailbox()->drain(), 1) as $mail) {
        expect($view->dispatch($mail))->toBeTrue();
    }

    expect($component->heard)->toEqual([
        ['focus'],
        ['keyPress', Key::KEY_K, $control, false],
        ['command', TextCommand::DELETE, TextMotion::PARAGRAPH_END],
        ['keyRelease', Key::KEY_K, $control],
        ['text', 'k'],
        ['blur'],
    ])
        ->and($canvas->takesTab())->toBeTrue()
        ->and($canvas->listened)->toHaveCount(1)
        ->and($canvas->focusAsked)->toBe([true]);

    $view->unmount();
    $window->close();
    array_map('unlink', glob("{$cache}/*") ?: []);
    @unlink("{$resources}/keyed.sharp.php");
    @rmdir($cache);
    @rmdir($resources);
    @rmdir($tmp);
});

it('refuses a focus handle written as text in a template', function () {
    $source = <<<'SHARP'
@template
<Column>
    <Canvas :surface="$surface" focus="keyboard" />
</Column>
@endtemplate
SHARP;

    expect(fn () => (new Compiler())->compile($source, 'CanvasLiteralFocus'))
        ->toThrow(SharpCompileError::class, '<Canvas> takes [focus] only bound');
});
