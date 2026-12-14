<?php

use Surface\Toolkits\Views\Mount;
use Surface\Toolkits\Views\Sharp;
use Surface\Toolkits\Views\Component;
use Surface\Toolkits\Views\MountedView;
use Surface\Toolkits\Navigation\Navigator;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;
use Surface\Contracts\Toolkits\UI\TKVideo;
use Venusian\Topside\Tests\Fixtures\Toolkits\FakeHybridWindow;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestToolkitBridge;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

require_once dirname(__DIR__, 2).'/Fixtures/Toolkits/reference/stubs.php';

it('compiles and loads all 32 Stargazer reference templates (Gate G1)', function () {
    $referenceDir = dirname(__DIR__, 2).'/Fixtures/Toolkits/reference';
    $cacheDir = sys_get_temp_dir().'/topside-g1-'.bin2hex(random_bytes(4));

    $sharp = new Sharp($referenceDir, $cacheDir, componentFolders: ['components', 'layouts']);

    try {
        $compiledFiles = $sharp->compileAll();
        expect($compiledFiles)->toHaveCount(32);

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($referenceDir));
        $loaded = 0;

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if (!$file->isFile() || !str_ends_with($file->getFilename(), '.sharp.php')) {
                continue;
            }

            $relative = ltrim(substr($file->getPathname(), strlen($referenceDir)), '/');
            $viewName = str_replace('/', '.', substr($relative, 0, -strlen('.sharp.php')));

            $fqcn = $sharp->view($viewName);
            expect(class_exists($fqcn))->toBeTrue()
                ->and(is_subclass_of($fqcn, Component::class))->toBeTrue();
            $loaded++;
        }

        expect($loaded)->toBe(32);
    } finally {
        if (is_dir($cacheDir)) {
            array_map('unlink', glob("{$cacheDir}/*") ?: []);
            @rmdir($cacheDir);
        }
    }
});

it('mounts reference page templates on the recording bridge, applies styles, and takes unregistered path for Video (Gate G2)', function () {
    $referenceDir = dirname(__DIR__, 2).'/Fixtures/Toolkits/reference';
    $cacheDir = sys_get_temp_dir().'/topside-g2-'.bin2hex(random_bytes(4));

    $sharp = new Sharp($referenceDir, $cacheDir, componentFolders: ['components', 'layouts']);

    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();
    $toolkitBridge = new TestToolkitBridge(test()->app);
    $window = new FakeHybridWindow('main', $windowBridge);
    $kit = $toolkitBridge->kit($window);
    $navigator = (new Navigator(test()->app))->attach($kit);

    $pages = [
        'settings.index' => fn(string $c): Component => new $c(),
        'settings.credits' => fn(string $c): Component => new $c(),
        'settings.timezone' => fn(string $c): Component => new $c(new \App\Toast\Toaster()),
        'settings.api-key' => fn(string $c): Component => new $c(new \App\Toast\Toaster()),
        'offline.index' => fn(string $c): Component => new $c(),
        'dscovr.index' => fn(string $c): Component => new $c(),
        'neo.index' => fn(string $c): Component => new $c(),
        'apod.index' => fn(string $c): Component => new $c(),
        'discover.index' => fn(string $c): Component => new $c(),
        'library.index' => fn(string $c): Component => new $c(),
        'search.index' => fn(string $c): Component => new $c(),
    ];

    try {
        foreach ($pages as $name => $factory) {
            $root = $kit->column('root_'.str_replace(['.', '-'], '_', $name));
            $class = $sharp->view($name);
            $component = $factory($class);

            $beforeStyles = count($toolkitBridge->api()->appliedStyles);
            $view = new MountedView($component, $root, new Mount(kit: $kit, navigator: $navigator), test()->app);
            $view->render();

            expect($root->children())->not->toBe([])
                ->and(count($toolkitBridge->api()->appliedStyles))->toBeGreaterThan($beforeStyles);

            $view->unmount();
        }

        // Verify <Video> inside StoryDrawer takes the unregistered-primitive path and calls @failed="cannotPlay"
        $storyClass = $sharp->view('components.story-drawer');
        /** @var Component $drawer */
        $drawer = new $storyClass();
        $drawer->story = new \App\Apod\StoryDay(kind: 'video', video: '/tmp/test.mp4', player: null);

        $root = $kit->column('root_video');
        $view = new MountedView($drawer, $root, new Mount(kit: $kit, navigator: $navigator), test()->app);
        $view->render();

        expect($toolkitBridge->primitiveFor(TKVideo::class))->toBeNull()
            ->and($drawer->unplayable())->toBeTrue();

        $view->unmount();
        $window->close();
    } finally {
        if (is_dir($cacheDir)) {
            array_map('unlink', glob("{$cacheDir}/*") ?: []);
            @rmdir($cacheDir);
        }
    }
});
