<?php

use Surface\Core\Shells\ToolkitShell;
use Surface\Core\Shells\ActorStageShell;
use Surface\Core\Shells\WiredPanelShell;
use Surface\Core\Shells\MappedDisplayShell;
use Surface\Toolkits\ToolkitsServiceProvider;
use Surface\Toolkits\Views\Sharp;
use Surface\Core\Providers\TopsideServiceProvider;

// A windowed shell brings its library online as it is made, so these read the bindings and make no shell.
it('binds every shell', function () {
    test()->app->register(TopsideServiceProvider::class);

    foreach ([ToolkitShell::class, ActorStageShell::class, MappedDisplayShell::class, WiredPanelShell::class] as $shell) {
        expect(test()->app->isBound($shell))->toBeTrue();
    }
});

it('leaves the toolkit shell to the whole package, since the toolkits component is split without Core', function () {
    test()->app->register(ToolkitsServiceProvider::class);

    expect(test()->app->isBound(ToolkitShell::class))->toBeFalse();
});

// A packaged app runs from a phar, where the base path cannot be written: the storage path is the one the framework moves to the app's data directory.
it('compiles Sharp views under the storage path', function () {
    test()->app->register(ToolkitsServiceProvider::class);

    $cache = new ReflectionProperty(Sharp::class, 'cache')->getValue(test()->app->make(Sharp::class));

    expect($cache)->toBe(test()->app->storagePath('cache/sharp'));
});
