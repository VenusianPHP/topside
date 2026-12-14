<?php

use Surface\Drawing\PixelSurface;
use Surface\Drawing\ShaderSurface;
use Surface\Toolkits\Kit;
use Surface\Toolkits\Views\Mount;
use Surface\Toolkits\Views\Sharp;
use Surface\Toolkits\Views\MountedView;
use Surface\Toolkits\Views\Sharp\Compiler;
use Surface\Toolkits\Views\Sharp\SharpCompileError;
use Surface\Contracts\Drawing\NativeHandleKind;
use Surface\Contracts\Drawing\StateMachines\AttachmentStatus;
use Surface\Contracts\Toolkits\Mail\Views\CanvasResized;
use Surface\Contracts\Toolkits\Mail\Views\CanvasAttached;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestCanvas;
use Venusian\Topside\Tests\Fixtures\Toolkits\FakeHybridWindow;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestToolkitBridge;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

/**
 * A Kit on a window the test toolkit holds open, with its toolkit bridge. No window comes on screen.
 *
 * @return array{Kit, TestToolkitBridge, FakeHybridWindow}
 */
function canvasKit(string $window = 'main'): array
{
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();

    $toolkitBridge = new TestToolkitBridge(test()->app);
    $hybrid = new FakeHybridWindow($window, $windowBridge);

    return [$toolkitBridge->kit($hybrid), $toolkitBridge, $hybrid];
}

it('claims its surface when built and attaches it on the first turn its widget is in a window', function () {
    [$kit, $toolkit, $window] = canvasKit();
    $surface = new ShaderSurface();

    /** @var TestCanvas $canvas */
    $canvas = $kit->column('root')->canvas('stage', $surface);

    expect($canvas->native()->madeFor)->toBe($surface)
        ->and($canvas->drawingSurface())->toBe($surface)
        ->and($surface->host())->toBe($canvas)
        ->and($surface->status())->toBe(AttachmentStatus::DETACHED);

    $kit->settle();

    expect($surface->status())->toBe(AttachmentStatus::DETACHED)
        ->and($canvas->backed)->toBe(0)
        ->and($toolkit->mailbox()->drain())->toBe([]);

    $canvas->layOut(800, 600);
    $kit->settle();

    $mail = $toolkit->mailbox()->drain();

    expect($surface->status())->toBe(AttachmentStatus::ATTACHED)
        ->and($canvas->drawable())->toBeTrue()
        ->and([$surface->geometry()->width, $surface->geometry()->height, $surface->geometry()->scale])->toBe([800, 600, 2.0])
        ->and($surface->backing()->handle->kind)->toBe(NativeHandleKind::COCOA_LAYER)
        ->and($surface->backing()->memory)->toBeNull()
        ->and($mail)->toHaveCount(1)
        ->and($mail[0])->toBeInstanceOf(CanvasAttached::class)
        ->and([$mail[0]->window, $mail[0]->path, $mail[0]->uuid])->toBe(['main', 'root.stage', $canvas->uuid()])
        ->and([$mail[0]->width, $mail[0]->height, $mail[0]->scale])->toBe([800, 600, 2.0]);

    $window->close();
});

it('attaches a pixel surface with its geometry and neither a handle nor memory', function () {
    [$kit, , $window] = canvasKit();
    $surface = new PixelSurface();

    /** @var TestCanvas $canvas */
    $canvas = $kit->column('root')->canvas('stage', $surface);
    $canvas->layOut(320, 240);
    $kit->settle();

    expect($surface->status())->toBe(AttachmentStatus::ATTACHED)
        ->and($surface->drawable())->toBeTrue()
        ->and($surface->backing()->handle)->toBeNull()
        ->and($surface->backing()->memory)->toBeNull();

    $window->close();
});

it('reshapes the surface and posts one CanvasResized only when its size or scale changes', function () {
    [$kit, $toolkit, $window] = canvasKit();
    $surface = new ShaderSurface();

    /** @var TestCanvas $canvas */
    $canvas = $kit->column('root')->canvas('stage', $surface);
    $canvas->layOut(800, 600);
    $kit->settle();
    $toolkit->mailbox()->drain();

    $attachedAt = $surface->generation();

    $kit->settle();

    expect($surface->generation())->toBe($attachedAt)
        ->and($toolkit->mailbox()->drain())->toBe([]);

    $canvas->layOut(1024, 768);
    $canvas->refresh();
    $canvas->layOut(1280, 720);
    $canvas->refresh();

    $mail = $toolkit->mailbox()->drain();

    expect($surface->generation())->toBe($attachedAt + 2)
        ->and([$surface->geometry()->width, $surface->geometry()->height])->toBe([1280, 720])
        ->and($mail)->toHaveCount(1)
        ->and($mail[0])->toBeInstanceOf(CanvasResized::class)
        ->and([$mail[0]->width, $mail[0]->height, $mail[0]->scale])->toBe([1280, 720, 2.0]);

    $canvas->scale = 1.0;
    $kit->settle();

    $mail = $toolkit->mailbox()->drain();

    expect($surface->geometry()->scale)->toBe(1.0)
        ->and($mail)->toHaveCount(1)
        ->and($mail[0]->scale)->toBe(1.0);

    $window->close();
});

it('lets its surface go when removed, so the next canvas can claim it', function () {
    [$kit, $toolkit, $window] = canvasKit();
    $surface = new ShaderSurface();
    $root = $kit->column('root');

    /** @var TestCanvas $first */
    $first = $root->canvas('first', $surface);
    $first->layOut(400, 300);
    $kit->settle();
    $toolkit->mailbox()->drain();

    $first->remove();

    expect($surface->status())->toBe(AttachmentStatus::DETACHED)
        ->and($surface->host())->toBeNull()
        ->and($first->drawingSurface())->toBeNull()
        ->and($first->drawable())->toBeFalse()
        ->and($first->native()->destroyed)->toBeTrue();

    $backedBefore = $first->backed;
    $kit->settle();

    expect($first->backed)->toBe($backedBefore);

    /** @var TestCanvas $second */
    $second = $root->canvas('second', $surface);
    $second->layOut(400, 300);
    $kit->settle();

    expect($surface->host())->toBe($second)
        ->and($surface->status())->toBe(AttachmentStatus::ATTACHED);

    $window->close();

    expect($second->isRemoved())->toBeTrue()
        ->and($surface->status())->toBe(AttachmentStatus::DETACHED)
        ->and($surface->host())->toBeNull();
});

it('is built with nothing to host when another host has the surface or the toolkit cannot suit it', function () {
    [$kit, $toolkit, $window] = canvasKit();
    $root = $kit->column('root');
    $surface = new ShaderSurface();

    /** @var TestCanvas $holder */
    $holder = $root->canvas('holder', $surface);

    /** @var TestCanvas $second */
    $second = $root->canvas('second', $surface);

    expect($second->drawingSurface())->toBeNull()
        ->and($surface->host())->toBe($holder)
        ->and(test()->app['log']->logged('Canvas [root.second] did not take its surface: another host has it.'))->toBeTrue();

    $named = new ShaderSurface('vulkan');

    /** @var TestCanvas $unsuited */
    $unsuited = $root->canvas('unsuited', $named);

    expect($unsuited->drawingSurface())->toBeNull()
        ->and($unsuited->native()->madeFor)->toBeNull()
        ->and($named->host())->toBeNull()
        ->and(test()->app['log']->logged('Canvas [root.unsuited] did not take its surface: the test toolkit has no creation switch for [vulkan].'))->toBeTrue();

    $suited = new ShaderSurface('test');

    expect($root->canvas('suited', $suited)->drawingSurface())->toBe($suited);

    /** @var TestCanvas $bare */
    $bare = $root->canvas('bare');
    $bare->layOut(100, 100);
    $kit->settle();

    expect($bare->drawingSurface())->toBeNull()
        ->and($bare->drawable())->toBeFalse()
        ->and($bare->backed)->toBe(0);

    $window->close();
});

it('refuses another surface once built, and refuses to unqueue the one it holds', function () {
    [$kit, , $window] = canvasKit();
    $surface = new PixelSurface();
    $other = new PixelSurface();

    $canvas = $kit->column('root')->canvas('stage', $surface);

    expect($canvas->queueSurface($other)->drawingSurface())->toBe($surface)
        ->and($other->host())->toBeNull()
        ->and(test()->app['log']->logged('Canvas [root.stage] did not queue a surface: a canvas takes its surface when it is built.'))->toBeTrue();

    $logged = count(test()->app['log']->warnings);

    expect($canvas->queueSurface($surface)->drawingSurface())->toBe($surface)
        ->and(test()->app['log']->warnings)->toHaveCount($logged);

    expect($canvas->unqueueSurface()->drawingSurface())->toBe($surface)
        ->and($surface->host())->toBe($canvas)
        ->and(test()->app['log']->logged('Canvas [root.stage] did not unqueue its surface: it holds it until it is removed.'))->toBeTrue();

    $window->close();
});

it('leaves the surface claimed and detached, and asks once, when its library cannot back it', function () {
    [$kit, $toolkit, $window] = canvasKit();
    $surface = new ShaderSurface();

    /** @var TestCanvas $canvas */
    $canvas = $kit->column('root')->canvas('stage', $surface);
    $canvas->backs = false;
    $canvas->layOut(640, 480);

    $kit->settle();
    $kit->settle();

    expect($surface->status())->toBe(AttachmentStatus::DETACHED)
        ->and($surface->host())->toBe($canvas)
        ->and($canvas->backed)->toBe(1)
        ->and($canvas->drawable())->toBeFalse()
        ->and($toolkit->mailbox()->drain())->toBe([])
        ->and(test()->app['log']->logged('Canvas [root.stage] did not attach its surface: its library cannot give the surface what it asks for.'))->toBeTrue();

    $window->close();
});

it('keeps the surface attached with nothing to draw through when a resize loses its backing', function () {
    [$kit, $toolkit, $window] = canvasKit();
    $surface = new ShaderSurface();

    /** @var TestCanvas $canvas */
    $canvas = $kit->column('root')->canvas('stage', $surface);
    $canvas->layOut(640, 480);
    $kit->settle();

    $canvas->backs = false;
    $canvas->layOut(700, 500);
    $kit->settle();

    expect($surface->status())->toBe(AttachmentStatus::ATTACHED)
        ->and([$surface->geometry()->width, $surface->geometry()->height])->toBe([700, 500])
        ->and($surface->backing()->handle)->toBeNull()
        ->and(test()->app['log']->logged("Canvas [root.stage] lost its surface's backing on a resize"))->toBeTrue();

    $window->close();
});

it('mounts <Canvas> from a Sharp view, keeps it across renders, rebuilds it for another surface, and runs its handlers', function () {
    $tmp = sys_get_temp_dir().'/topside-canvas-'.bin2hex(random_bytes(4));
    $resources = "{$tmp}/resources";
    $cache = "{$tmp}/cache";
    mkdir($resources, 0775, true);

    file_put_contents("{$resources}/drawing.sharp.php", <<<'SHARP'
@script
use Surface\Contracts\Drawing\DrawingSurface;

public ?DrawingSurface $surface = null;

/** @var list<array{string, int, int, float}> */
public array $heard = [];

public function ready(int $width, int $height, float $scale): void
{
    $this->heard[] = ['attached', $width, $height, $scale];
}

public function sized(int $width, int $height, float $scale): void
{
    $this->heard[] = ['resized', $width, $height, $scale];
}
@endscript

@template
<Column name="page">
    <Canvas name="stage" :surface="$surface" fill @attached="ready" @resized="sized" />
</Column>
@endtemplate
SHARP);

    $class = (new Sharp($resources, $cache))->view('drawing');

    [$kit, $toolkit, $window] = canvasKit();
    $root = $kit->column('root');

    $first = new ShaderSurface();
    $component = new $class();
    $component->surface = $first;

    $view = new MountedView($component, $root, new Mount(kit: $kit), test()->app);
    $view->render();

    /** @var TestCanvas $canvas */
    $canvas = $root->find('page.stage');

    expect($canvas)->toBeInstanceOf(TestCanvas::class)
        ->and($canvas->drawingSurface())->toBe($first);

    $canvas->layOut(500, 400);
    $kit->settle();

    foreach ($toolkit->mailbox()->drain() as $mail) {
        $view->dispatch($mail);
    }

    expect($root->find('page.stage'))->toBe($canvas)
        ->and($first->status())->toBe(AttachmentStatus::ATTACHED);

    $canvas->layOut(600, 400);
    $kit->settle();

    foreach ($toolkit->mailbox()->drain() as $mail) {
        $view->dispatch($mail);
    }

    expect($component->heard)->toBe([['attached', 500, 400, 2.0], ['resized', 600, 400, 2.0]])
        ->and($root->find('page.stage'))->toBe($canvas);

    $second = new PixelSurface();
    $component->surface = $second;
    $view->render();

    /** @var TestCanvas $rebuilt */
    $rebuilt = $root->find('page.stage');

    expect($rebuilt)->not->toBe($canvas)
        ->and($canvas->isRemoved())->toBeTrue()
        ->and($first->host())->toBeNull()
        ->and($first->status())->toBe(AttachmentStatus::DETACHED)
        ->and($rebuilt->drawingSurface())->toBe($second);

    $view->unmount();

    expect($second->host())->toBeNull();

    $window->close();
    array_map('unlink', glob("{$cache}/*") ?: []);
    @unlink("{$resources}/drawing.sharp.php");
    @rmdir($cache);
    @rmdir($resources);
    @rmdir($tmp);
});

it('refuses a <Canvas> with no bound surface, and an event it does not have', function () {
    $compiler = new Compiler();

    expect(fn () => $compiler->compile(<<<'SHARP'
@template
<Column>
    <Canvas surface="mine" />
</Column>
@endtemplate
SHARP, 'CanvasUnbound'))
        ->toThrow(SharpCompileError::class, '<Canvas> requires a bound [:surface]');

    expect(fn () => $compiler->compile(<<<'SHARP'
@template
<Column>
    <Canvas :surface="$surface" @click="tapped" />
</Column>
@endtemplate
SHARP, 'CanvasEvent'))
        ->toThrow(SharpCompileError::class, '@click');
});
