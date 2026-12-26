<?php

use Surface\Toolkits\Kit;
use Surface\Drawing\PixelSurface;
use Surface\Toolkits\ToolkitAPI;
use Surface\Toolkits\UI\TKLabel;
use Surface\Toolkits\UI\TKPrimitive;
use Surface\Toolkits\Views\Mount;
use Surface\Toolkits\Views\Sharp;
use Surface\Toolkits\Views\MountedView;
use Surface\Toolkits\Views\Sharp\Compiler;
use Surface\Toolkits\Views\Sharp\SharpCompileError;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Contracts\Toolkits\UI\TKColumn;
use Surface\Contracts\Toolkits\UI\Transition;
use Surface\Contracts\Toolkits\UI\TKPrimitive as PrimitiveContract;
use Surface\Contracts\Toolkits\Exceptions\ToolkitException;
use Surface\Contracts\Toolkits\Mail\Views\FilesDropped;
use Surface\Contracts\Toolkits\Mail\Views\FileDragLeft;
use Surface\Contracts\Toolkits\Mail\Views\FileDragMoved;
use Surface\Contracts\Toolkits\Mail\Views\FileDragEntered;
use Surface\Contracts\Windowing\MixedFunctionWindow;
use Venusian\Topside\Tests\Fixtures\Toolkits\FakeHybridWindow;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestToolkitBridge;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

/**
 * A Kit on a window the test toolkit holds open, with its toolkit bridge. No window comes on screen.
 *
 * @return array{Kit, TestToolkitBridge, FakeHybridWindow}
 */
function fileDropKit(): array
{
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();

    $toolkitBridge = new TestToolkitBridge(test()->app);
    $window = new FakeHybridWindow('main', $windowBridge);

    return [$toolkitBridge->kit($window), $toolkitBridge, $window];
}

/**
 * A label that accepts files, and the toolkit bridge whose mailbox hears it.
 *
 * @return array{TKLabel, TestToolkitBridge}
 */
function acceptingLabel(): array
{
    [$kit, $toolkit] = fileDropKit();
    $label = $kit->column('root')->label('target', 'Drop here')->acceptFiles();
    $toolkit->mailbox()->drain();

    return [$label, $toolkit];
}

/**
 * @param list<object> $mail
 * @return list<class-string>
 */
function mailClasses(array $mail): array
{
    return array_map(static fn (object $piece): string => $piece::class, $mail);
}

it('accepts no files until asked, and tells the toolkit once for each change', function () {
    [$kit, $toolkit] = fileDropKit();
    $label = $kit->column('root')->label('target', 'Drop here');
    $watched = &$toolkit->api()->watchedFileDrops;

    expect($label->acceptsFiles())->toBeFalse()
        ->and($label->takesFiles())->toBeFalse()
        ->and($label->filesEntered(1.0, 2.0, 1))->toBeFalse()
        ->and($label->filesMoved(2.0, 2.0))->toBeFalse()
        ->and($label->filesDropped(['/a'], 2.0, 2.0))->toBeFalse()
        ->and($toolkit->mailbox()->drain())->toBe([]);

    $label->acceptFiles(false);
    expect($watched)->toBe([]);

    expect($label->acceptFiles()->acceptFiles())->toBe($label)
        ->and($label->acceptsFiles())->toBeTrue()
        ->and($label->takesFiles())->toBeTrue()
        ->and($watched)->toBe([['root.target', true]]);

    $label->acceptFiles(false);
    $label->acceptFiles();
    $label->remove();

    expect($watched)->toBe([['root.target', true], ['root.target', false], ['root.target', true], ['root.target', false]])
        ->and($label->takesFiles())->toBeFalse()
        ->and(fn () => $label->acceptFiles())->toThrow(ToolkitException::class, 'has been removed');
});

it('tells the toolkit before the native widget goes, and says nothing for one that never accepted', function () {
    [$kit, $toolkit] = fileDropKit();
    $root = $kit->column('root');
    $box = $root->column('box');
    $label = $box->label('target', 'Drop here')->acceptFiles();
    $box->label('plain', 'Not here');
    $node = $label->native();
    $toolkit->api()->onWatchFileDrops = static fn (): bool => isset($node->destroyed);

    $box->remove();

    expect($toolkit->api()->watchedFileDrops)->toBe([['root.box.target', true], ['root.box.target', false]])
        ->and($toolkit->api()->heardFileDrops)->toBe([false])
        ->and($node->destroyed)->toBeTrue();
});

it('leaves a toolkit that has not taken it up working', function () {
    $api = new class extends ToolkitAPI {
        public function mountRootContent(MixedFunctionWindow $window, TKColumn $content): void {}
        public function unmountRootContent(MixedFunctionWindow $window, TKColumn $content): void {}
        public function applyStyle(PrimitiveContract $primitive, Style $style, Style $before): void {}
        public function beginTransition(PrimitiveContract $primitive, Transition $transition, bool $appearing): void {}
        public function endTransition(PrimitiveContract $primitive, bool $appeared): void {}
    };
    [$label] = acceptingLabel();

    $api->watchFileDrops($label, true);
    $api->watchFileDrops($label, false);

    expect($label->acceptsFiles())->toBeTrue();
});

it('posts a drag that enters, moves and is dropped, with the paths in their order', function () {
    [$label, $toolkit] = acceptingLabel();
    $from = ['main', 'root.target', $label->uuid()];

    expect($label->filesEntered(1.5, 2.0, 3))->toBeTrue()
        ->and($label->filesMoved(4.0, 5.25))->toBeTrue()
        ->and($label->filesDropped(['/z', '/a folder', '/m.txt'], 6.0, 7.0))->toBeTrue()
        ->and($toolkit->mailbox()->drain())->toEqual([
            new FileDragEntered(...[...$from, 1.5, 2.0, 3]),
            new FileDragMoved(...[...$from, 4.0, 5.25, 3]),
            new FilesDropped(...[...$from, ['/z', '/a folder', '/m.txt'], 6.0, 7.0]),
        ]);

    // The drop ended the drag: a library that says it left as well is not heard.
    $label->filesLeft();

    expect($toolkit->mailbox()->drain())->toBe([]);
});

it('keeps a count the library does not know as unknown', function () {
    [$label, $toolkit] = acceptingLabel();

    $label->filesEntered(1.0, 1.0, null);
    $label->filesMoved(2.0, 1.0);
    $mail = $toolkit->mailbox()->drain();

    expect($mail)->toHaveCount(2)
        ->and($mail[0]->count)->toBeNull()
        ->and($mail[1]->count)->toBeNull();
});

it('takes a move with no entering before it as entering', function () {
    [$label, $toolkit] = acceptingLabel();

    expect($label->filesMoved(3.0, 4.0))->toBeTrue()
        ->and($toolkit->mailbox()->drain())->toEqual([
            new FileDragEntered('main', 'root.target', $label->uuid(), 3.0, 4.0, null),
        ]);
});

it('posts once for a drag reported again where it rests, and once for leaving', function () {
    [$label, $toolkit] = acceptingLabel();

    $label->filesLeft();
    $label->filesEntered(1.0, 1.0, 2);
    $label->filesMoved(1.0, 1.0);
    $label->filesMoved(1.0, 1.0);
    $label->filesLeft();
    $label->filesLeft();

    expect($toolkit->mailbox()->drain())->toEqual([
        new FileDragEntered('main', 'root.target', $label->uuid(), 1.0, 1.0, 2),
        new FileDragLeft('main', 'root.target', $label->uuid()),
    ]);
});

it('keeps only the latest of a run of moves, and the order of the rest', function () {
    [$label, $toolkit] = acceptingLabel();

    $label->filesEntered(0.0, 0.0, 1);
    $label->filesMoved(1.0, 0.0);
    $label->filesMoved(2.0, 0.0);
    $label->filesLeft();
    $label->filesEntered(3.0, 0.0, 1);
    $label->filesMoved(4.0, 0.0);
    $label->filesMoved(5.0, 0.0);
    $label->filesDropped(['/a'], 5.0, 0.0);

    $mail = $toolkit->mailbox()->drain();

    expect(mailClasses($mail))->toBe([
        FileDragEntered::class, FileDragMoved::class, FileDragLeft::class,
        FileDragEntered::class, FileDragMoved::class, FilesDropped::class,
    ])
        ->and($mail[1]->x)->toBe(2.0)
        ->and($mail[4]->x)->toBe(5.0);
});

it('posts nothing when the program ends a drag over it, and takes nothing meanwhile', function (Closure $end, Closure $resume) {
    [$label, $toolkit] = acceptingLabel();
    $label->filesEntered(1.0, 1.0, 2);
    $toolkit->mailbox()->drain();

    $end($label);
    $label->filesLeft();

    expect($label->takesFiles())->toBeFalse()
        ->and($label->filesMoved(2.0, 2.0))->toBeFalse()
        ->and($label->filesDropped(['/a'], 2.0, 2.0))->toBeFalse()
        ->and($toolkit->mailbox()->drain())->toBe([]);

    $resume($label);

    expect($label->takesFiles())->toBeTrue()
        ->and($label->filesEntered(2.0, 2.0, 2))->toBeTrue()
        ->and(mailClasses($toolkit->mailbox()->drain()))->toBe([FileDragEntered::class]);
})->with([
    'disabled' => [fn (TKPrimitive $label) => $label->setEnabled(false), fn (TKPrimitive $label) => $label->setEnabled(true)],
    'hidden' => [fn (TKPrimitive $label) => $label->hide(), fn (TKPrimitive $label) => $label->show()],
    'hidden at once' => [fn (TKPrimitive $label) => $label->hideAtOnce(), fn (TKPrimitive $label) => $label->show()],
    'no longer accepting' => [fn (TKPrimitive $label) => $label->acceptFiles(false), fn (TKPrimitive $label) => $label->acceptFiles()],
]);

it('posts nothing for a drag over what is removed', function () {
    [$label, $toolkit] = acceptingLabel();
    $label->filesEntered(1.0, 1.0, 2);
    $toolkit->mailbox()->drain();

    $label->remove();
    $label->filesLeft();

    expect($label->filesMoved(2.0, 2.0))->toBeFalse()
        ->and($label->filesDropped(['/a'], 2.0, 2.0))->toBeFalse()
        ->and($toolkit->mailbox()->drain())->toBe([]);
});

it('takes no drop with no file in it: the drag has left, and it is logged', function () {
    [$label, $toolkit] = acceptingLabel();
    $label->filesEntered(1.0, 1.0, null);

    expect($label->filesDropped([], 1.0, 1.0))->toBeFalse()
        ->and(mailClasses($toolkit->mailbox()->drain()))->toBe([FileDragEntered::class, FileDragLeft::class])
        ->and(test()->app['log']->logged('Primitive [root.target] took no drop: it carried no files.'))->toBeTrue();
});

it('has a window accept files through the column that fills it', function () {
    [$kit, $toolkit] = fileDropKit();
    $root = $kit->column('root');
    $kit->content()->acceptFiles();

    $root->filesDropped(['/a'], 10.0, 20.0);

    expect($toolkit->mailbox()->drain())->toEqual([
        new FilesDropped('main', 'root', $root->uuid(), ['/a'], 10.0, 20.0),
    ]);
});

it('compiles the drop events on any element and hands each handler its arguments', function () {
    $tmp = sys_get_temp_dir().'/file_drop_'.uniqid();
    $resources = "{$tmp}/resources";
    $cache = "{$tmp}/cache";
    mkdir($resources, 0777, true);
    mkdir($cache, 0777, true);

    file_put_contents("{$resources}/dropped.sharp.php", <<<'SHARP'
@script
use Surface\Drawing\PixelSurface;

public ?PixelSurface $surface = null;
public bool $open = true;
public array $heard = [];

public function over(mixed ...$given): void { $this->heard[] = ['over', ...$given]; }
public function moved(mixed ...$given): void { $this->heard[] = ['moved', ...$given]; }
public function gone(mixed ...$given): void { $this->heard[] = ['gone', ...$given]; }
public function dropped(mixed ...$given): void { $this->heard[] = ['dropped', ...$given]; }
@endscript

@template
<Column name="page" @drop="dropped" @dragEnter="over" @dragMove="moved" @dragLeave="gone">
    @if ($open)
        <Label name="label" key="label" @drop="dropped">Drop here</Label>
    @else
        <Label name="label" key="label">Closed</Label>
    @endif
    <Canvas name="stage" key="stage" :surface="$surface" @drop="dropped" @enter="over" />
    <Label name="plain" key="plain">Not here</Label>
</Column>
@endtemplate
SHARP);

    $class = (new Sharp($resources, $cache))->view('dropped');

    [$kit, $toolkit, $window] = fileDropKit();
    $root = $kit->column('root');
    $component = new $class();
    $component->surface = new PixelSurface();

    $view = new MountedView($component, $root, new Mount(kit: $kit), test()->app);
    $view->render();

    $page = $root->find('page');
    $label = $root->find('page.label');

    expect($page->acceptsFiles())->toBeTrue()
        ->and($label->acceptsFiles())->toBeTrue()
        ->and($root->find('page.stage')->acceptsFiles())->toBeTrue()
        ->and($root->find('page.plain')->acceptsFiles())->toBeFalse()
        ->and($root->acceptsFiles())->toBeFalse();

    $page->filesEntered(1.0, 2.0, 2);
    $page->filesMoved(3.0, 4.0);
    $page->filesLeft();
    $page->filesDropped(['/a', '/b'], 5.0, 6.0);

    foreach ($toolkit->mailbox()->drain() as $mail) {
        expect($view->dispatch($mail))->toBeTrue();
    }

    expect($component->heard)->toBe([
        ['over', 1.0, 2.0, 2],
        ['moved', 3.0, 4.0, 2],
        ['gone'],
        ['dropped', ['/a', '/b'], 5.0, 6.0],
    ]);

    // Accepting follows the handler as it comes and goes between renders, on the same primitive.
    $component->open = false;
    $view->render();

    expect($root->find('page.label'))->toBe($label)
        ->and($label->acceptsFiles())->toBeFalse();

    $component->open = true;
    $view->render();

    expect($root->find('page.label'))->toBe($label)
        ->and($label->acceptsFiles())->toBeTrue()
        ->and(array_values(array_filter($toolkit->api()->watchedFileDrops, static fn (array $told): bool => $told[0] === 'root.page.label')))
        ->toBe([['root.page.label', true], ['root.page.label', false], ['root.page.label', true]]);

    $view->unmount();
    $window->close();
    array_map('unlink', glob("{$cache}/*") ?: []);
    @unlink("{$resources}/dropped.sharp.php");
    @rmdir($cache);
    @rmdir($resources);
    @rmdir($tmp);
});

it('refuses a template that hears a drag of files and not its drop', function (string $event) {
    $source = <<<SHARP
@template
<Column>
    <Label @{$event}="heard">Drop here</Label>
</Column>
@endtemplate
SHARP;

    expect(fn () => (new Compiler())->compile($source, 'DragWithoutDrop'))
        ->toThrow(SharpCompileError::class, "<Label> hears [@{$event}] and has no [@drop]");
})->with(['dragEnter', 'dragMove', 'dragLeave']);
