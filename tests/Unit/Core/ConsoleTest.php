<?php

declare(strict_types=1);

use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Toolkits\Views\Sharp;
use Surface\Toolkits\ToolkitsServiceProvider;
use Surface\Core\Console\SharpCacheCommand;
use Surface\Core\Console\ControllerMakeCommand;
use Surface\Core\Console\MiddlewareMakeCommand;
use Surface\Toolkits\Navigation\Visit;
use Surface\Toolkits\Navigation\Navigator;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * A topside app in a fresh directory whose composer.json maps App\ to app/.
 */
function makeApp(): RenderedInstance
{
    $base = sys_get_temp_dir().'/topside-make-'.bin2hex(random_bytes(4));
    mkdir($base);
    file_put_contents("{$base}/composer.json", json_encode(['autoload' => ['psr-4' => ['App\\' => 'app/']]]));

    return topside(base_path: $base);
}

/**
 * Runs the $command generator in $app for $name: its exit status and the file it wrote.
 *
 * @param class-string $command
 * @return array{int, string}
 */
function make(RenderedInstance $app, string $command, string $name): array
{
    $generator = $app->make($command);
    $generator->setVenusian($app);
    $input = new ArrayInput(['name' => $name]);
    $input->setInteractive(false);

    return [$generator->run($input, new BufferedOutput()), $app->path()];
}

describe("topside's computer commands", function (): void {
    it('has sharp:cache when topside is installed', function (): void {
        expect($this->app->has(SharpCacheCommand::class))->toBeTrue()
            ->and($this->app->make(SharpCacheCommand::class)->getName())->toBe('sharp:cache');
    });

    it('has make:controller and make:middleware when topside is installed', function (): void {
        expect($this->app->make(ControllerMakeCommand::class)->getName())->toBe('make:controller')
            ->and($this->app->make(MiddlewareMakeCommand::class)->getName())->toBe('make:middleware');
    });

    it('makes a controller in app/Main/Controllers', function (): void {
        $class = 'Reports'.bin2hex(random_bytes(4)).'Controller';
        [$status, $app] = make(makeApp(), ControllerMakeCommand::class, $class);
        require "{$app}/Main/Controllers/{$class}.php";
        $index = new ReflectionMethod("App\\Main\\Controllers\\{$class}", 'index');

        expect($status)->toBe(0)
            ->and($index->isPublic())->toBeTrue()
            ->and((string) $index->getReturnType())->toBe('void');
    });

    it('makes a route middleware in app/Main/Middleware that passes the visit on', function (): void {
        $class = 'Ensure'.bin2hex(random_bytes(4));
        [$status, $app] = make(makeApp(), MiddlewareMakeCommand::class, $class);
        require "{$app}/Main/Middleware/{$class}.php";
        $middleware = "App\\Main\\Middleware\\{$class}";
        $handle = new ReflectionMethod($middleware, 'handle');
        $visit = new Visit('reports', [], new Navigator());

        expect($status)->toBe(0)
            ->and(array_map(fn (ReflectionParameter $p): string => (string) $p->getType(), $handle->getParameters()))
            ->toBe([Visit::class, Closure::class])
            ->and((string) $handle->getReturnType())->toBe('mixed')
            ->and(new $middleware()->handle($visit, fn (Visit $given): Visit => $given))->toBe($visit);
    });

    it('leaves it out of the toolkits component alone, which still has Sharp', function (): void {
        $app = new RenderedInstance(sys_get_temp_dir());
        $app->registerInstance('config', new Repository([]));
        $app->register(ToolkitsServiceProvider::class);

        $commands = array_filter(
            array_keys((new ReflectionProperty($app, 'bindings'))->getValue($app)),
            fn (string $bound): bool => str_ends_with($bound, 'Command'),
        );

        expect($commands)->toBe([])->and($app->has(Sharp::class))->toBeTrue();
    });
});
