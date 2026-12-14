<?php

use Surface\Drawing\PixelSurface;
use Surface\Drawing\ShaderSurface;
use Surface\Contracts\Drawing\SurfaceBacking;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\StateMachines\AttachmentStatus;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Venusian\Topside\Tests\Fixtures\RecordingLog;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindow;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

/*
 * No test in this file opens a window on screen. TestWindow and TestWindowBridge call no windowing
 * library: stage() and open() only count and change state, and measure() and back() answer from fixed values.
 */

function testBridge(): TestWindowBridge
{
    $bridge = new TestWindowBridge(test()->app);
    $bridge->bringOnline();

    return $bridge;
}

function testWindow(?TestWindowBridge $bridge = null, string $name = 'main'): TestWindow
{
    return ($bridge ?? testBridge())->window($name);
}

function testLog(): RecordingLog
{
    return test()->app->make('log');
}

it('stages a plain window when no surface is queued', function() {
    $window = testWindow()->stage();

    expect($window->status())->toBe(ProvisioningStatus::STAGED)
        ->and($window->drawingSurface())->toBeNull()
        ->and($window->drawable())->toBeFalse();
});

it('attaches a queued surface at stage() with what the library measures and gives', function() {
    $surface = new PixelSurface();
    $window = testWindow()->queueSurface($surface)->stage();

    expect($window->status())->toBe(ProvisioningStatus::STAGED)
        ->and($window->drawingSurface())->toBe($surface)
        ->and($surface->status())->toBe(AttachmentStatus::ATTACHED)
        ->and($surface->host())->toBe($window)
        ->and($surface->geometry())->toEqual($window->measured)
        ->and($surface->backing())->toEqual($window->backing)
        ->and($surface->generation())->toBe(1)
        ->and($window->drawable())->toBeTrue();
});

it('closes a plain window back to unprovisioned', function() {
    $window = testWindow()->stage()->close();

    expect($window->status())->toBe(ProvisioningStatus::UNPROVISIONED)
        ->and($window->drawingSurface())->toBeNull();
});

it('detaches the surface at close() and keeps it queued', function() {
    $surface = new PixelSurface();
    $window = testWindow()->queueSurface($surface)->stage()->close();

    expect($window->status())->toBe(ProvisioningStatus::UNPROVISIONED)
        ->and($window->drawingSurface())->toBe($surface)
        ->and($surface->status())->toBe(AttachmentStatus::DETACHED)
        ->and($surface->host())->toBe($window)
        ->and($surface->generation())->toBe(2);
});

it('attaches the same surface again at the next stage() with a higher generation', function() {
    $surface = new PixelSurface();
    $window = testWindow()->queueSurface($surface)->stage()->close()->stage();

    expect($window->drawingSurface())->toBe($surface)
        ->and($surface->status())->toBe(AttachmentStatus::ATTACHED)
        ->and($surface->generation())->toBe(3);
});

it('opens a window with no surface queued', function() {
    $window = testWindow();

    expect($window->open())->toBeTrue()
        ->and($window->status())->toBe(ProvisioningStatus::HYBRID)
        ->and($window->drawingSurface())->toBeNull();

    $window->close();

    expect($window->status())->toBe(ProvisioningStatus::UNPROVISIONED);
});

it('refuses open() while a surface is queued for a stage', function() {
    $surface = new PixelSurface();
    $window = testWindow()->queueSurface($surface);

    expect($window->open())->toBeFalse()
        ->and($window->status())->toBe(ProvisioningStatus::UNPROVISIONED)
        ->and($window->drawingSurface())->toBe($surface)
        ->and($window->made)->toBe(0)
        ->and(testLog()->logged('a surface is queued for a stage'))->toBeTrue();
});

it('refuses to queue a surface on a staged window', function() {
    $window = testWindow()->stage();
    $surface = new PixelSurface();

    $window->queueSurface($surface);

    expect($window->drawingSurface())->toBeNull()
        ->and($surface->host())->toBeNull()
        ->and(testLog()->logged('did not queue a surface: it is staged'))->toBeTrue();
});

it('refuses to unqueue an attached surface', function() {
    $surface = new PixelSurface();
    $window = testWindow()->queueSurface($surface)->stage()->unqueueSurface();

    expect($window->drawingSurface())->toBe($surface)
        ->and($surface->status())->toBe(AttachmentStatus::ATTACHED)
        ->and(testLog()->logged('did not unqueue its surface: it is staged'))->toBeTrue();
});

it('refuses to queue on an open window', function() {
    $window = testWindow();
    $window->open();
    $window->queueSurface(new PixelSurface());

    expect($window->drawingSurface())->toBeNull()
        ->and(testLog()->logged('did not queue a surface: it is hybrid'))->toBeTrue();
});

it('unqueues a surface and releases it', function() {
    $surface = new PixelSurface();
    $window = testWindow()->queueSurface($surface)->unqueueSurface();

    expect($window->drawingSurface())->toBeNull()
        ->and($surface->host())->toBeNull();

    $window->stage();

    expect($window->drawingSurface())->toBeNull()
        ->and($surface->status())->toBe(AttachmentStatus::DETACHED);
});

it('releases the first surface when a second is queued', function() {
    $first = new PixelSurface();
    $second = new ShaderSurface();
    $window = testWindow()->queueSurface($first)->queueSurface($second);

    expect($window->drawingSurface())->toBe($second)
        ->and($second->host())->toBe($window)
        ->and($first->host())->toBeNull();
});

it('queues the surface it already has without releasing it', function() {
    $surface = new PixelSurface();
    $window = testWindow()->queueSurface($surface)->queueSurface($surface);

    expect($window->drawingSurface())->toBe($surface)
        ->and($surface->host())->toBe($window);
});

it('refuses a surface another window has', function() {
    $bridge = testBridge();
    $surface = new PixelSurface();
    $first = testWindow($bridge, 'first')->queueSurface($surface);
    $second = testWindow($bridge, 'second')->queueSurface($surface);

    expect($second->drawingSurface())->toBeNull()
        ->and($surface->host())->toBe($first)
        ->and(testLog()->logged('another host has it'))->toBeTrue();
});

it('closes the window it made and keeps the surface queued when the library cannot back it', function() {
    $surface = new PixelSurface();
    $window = testWindow();
    $window->backing = null;
    $window->queueSurface($surface)->stage();

    expect($window->status())->toBe(ProvisioningStatus::UNPROVISIONED)
        ->and($window->made)->toBe(1)
        ->and($window->closed)->toBe(1)
        ->and($window->drawingSurface())->toBe($surface)
        ->and($surface->status())->toBe(AttachmentStatus::DETACHED)
        ->and($surface->generation())->toBe(0)
        ->and(testLog()->logged('cannot give the surface what it asks for'))->toBeTrue();
});

it('refuses a graphics API the library has no creation switch for, and keeps the surface queued', function() {
    $surface = new ShaderSurface('opengl');
    $window = testWindow()->queueSurface($surface)->stage();

    expect($window->status())->toBe(ProvisioningStatus::UNPROVISIONED)
        ->and($window->drawingSurface())->toBe($surface)
        ->and($surface->status())->toBe(AttachmentStatus::DETACHED)
        ->and(testLog()->logged('no creation switch for [opengl]'))->toBeTrue();
});

it('stages for a graphics API the library has a creation switch for', function() {
    $surface = new ShaderSurface('vulkan');
    $window = testWindow()->queueSurface($surface)->stage();

    expect($window->status())->toBe(ProvisioningStatus::STAGED)
        ->and($surface->status())->toBe(AttachmentStatus::ATTACHED);
});

it('refuses to stage while its library is offline, and keeps the surface queued', function() {
    $bridge = testBridge();
    $surface = new PixelSurface();
    $window = testWindow($bridge)->queueSurface($surface);
    $bridge->takeOffline();
    $window->stage();

    expect($window->status())->toBe(ProvisioningStatus::UNPROVISIONED)
        ->and($window->drawingSurface())->toBe($surface)
        ->and(testLog()->logged('its library is not online'))->toBeTrue();
});

it('leaves the surface alone on a commit when the window measures the same', function() {
    $bridge = testBridge();
    $surface = new PixelSurface();
    testWindow($bridge)->queueSurface($surface)->stage();

    expect($bridge->commit())->toBeTrue()
        ->and($bridge->commits)->toBe(1)
        ->and($surface->generation())->toBe(1);
});

it('reshapes the surface on a commit after the window is resized', function() {
    $bridge = testBridge();
    $surface = new PixelSurface();
    $window = testWindow($bridge)->queueSurface($surface)->stage();

    $window->measured = new SurfaceGeometry(1920, 1080, 2.0);
    $bridge->commit();

    expect($surface->geometry())->toEqual(new SurfaceGeometry(1920, 1080, 2.0))
        ->and($surface->generation())->toBe(2);
});

it('makes the surface drawable on the commit where a size of 0 becomes a real size', function() {
    $bridge = testBridge();
    $surface = new ShaderSurface();
    $window = testWindow($bridge);
    $window->measured = new SurfaceGeometry(0, 0);
    $window->queueSurface($surface)->stage();

    expect($surface->status())->toBe(AttachmentStatus::ATTACHED)
        ->and($window->drawable())->toBeFalse();

    $window->measured = new SurfaceGeometry(640, 480);
    $bridge->commit();

    expect($window->drawable())->toBeTrue();
});

it('picks up a move to a display with another scale on a commit', function() {
    $bridge = testBridge();
    $surface = new PixelSurface();
    $window = testWindow($bridge)->queueSurface($surface)->stage();

    $window->measured = new SurfaceGeometry(640, 480, 1.0);
    $bridge->commit();

    expect($surface->geometry()->scale)->toBe(1.0)
        ->and($surface->generation())->toBe(2);
});

it('drops the backing and logs when the library cannot back a resized surface', function() {
    $bridge = testBridge();
    $surface = new PixelSurface();
    $window = testWindow($bridge)->queueSurface($surface)->stage();

    $window->measured = new SurfaceGeometry(1920, 1080, 2.0);
    $window->backing = null;
    $bridge->commit();

    expect($surface->backing())->toEqual(new SurfaceBacking())
        ->and($surface->geometry())->toEqual(new SurfaceGeometry(1920, 1080, 2.0))
        ->and($surface->generation())->toBe(2)
        ->and(testLog()->logged('lost its surface\'s backing'))->toBeTrue();
});

it('does not refresh a closed window on a commit', function() {
    $bridge = testBridge();
    $surface = new PixelSurface();
    $window = testWindow($bridge)->queueSurface($surface)->stage()->close();

    $window->measured = new SurfaceGeometry(1920, 1080, 2.0);
    $bridge->commit();

    expect($surface->status())->toBe(AttachmentStatus::DETACHED)
        ->and($surface->generation())->toBe(2);
});

it('handles nothing on a commit while its library is offline', function() {
    $bridge = testBridge();
    $bridge->takeOffline();

    expect($bridge->commit())->toBeFalse()
        ->and($bridge->commits)->toBe(0);
});
