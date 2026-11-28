<?php

declare(strict_types=1);

use Voyager\Core\RenderedInstance;
use Voyager\Filesystem\Filesystem;
use Voyager\Core\Console\VendorPublishCommand;
use Surface\Core\Console\TopsideInstallCommand;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * A topside app in a fresh copy of the venusian/venusian skeleton's files (tests/Fakes/Skeleton).
 */
function skeletonApp(): RenderedInstance
{
    $base = sys_get_temp_dir().'/topside-install-'.bin2hex(random_bytes(4));
    new Filesystem()->copyDirectory(dirname(__DIR__, 2).'/Fakes/Skeleton', $base);
    chmod("{$base}/main", 0755);

    $app = topside(base_path: $base);
    $app->registerInstance('env', 'testing');

    return $app;
}

/**
 * A console holding vendor:publish and install:topside, as an app's computer does.
 */
function console(RenderedInstance $app): Application
{
    $console = new Application();
    foreach ([VendorPublishCommand::class, TopsideInstallCommand::class] as $class) {
        $command = $app->make($class);
        $command->setVenusian($app);
        $console->addCommand($command);
    }

    return $console;
}

/**
 * Runs install:topside in $app with $options, typing $answers to the questions it asks ('' takes
 * the default): its exit status and output.
 *
 * @param list<string> $answers
 * @param array<string, string> $options
 * @return array{int, string}
 */
function installTopside(RenderedInstance $app, array $answers = ['', '', ''], array $options = []): array
{
    $input = new ArrayInput(['command' => 'install:topside', ...$options]);
    $stream = fopen('php://memory', 'r+');
    fwrite($stream, implode("\n", $answers)."\n");
    rewind($stream);
    $input->setStream($stream);

    $status = console($app)->find('install:topside')->run($input, $output = new BufferedOutput());

    return [$status, $output->fetch()];
}

/**
 * The files under $base, relative to it, sorted.
 *
 * @return list<string>
 */
function tree(string $base): array
{
    $paths = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $path) {
        $paths[] = substr($path->getPathname(), strlen($base) + 1);
    }
    sort($paths);

    return $paths;
}

function parses(string $file): bool
{
    exec(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($file).' 2>&1', $output, $status);

    return $status === 0;
}

describe('install:topside', function (): void {
    it('is listed in the skeleton and gone once it has run', function (): void {
        $app = skeletonApp();

        expect(console($app)->has('install:topside'))->toBeTrue();

        installTopside($app);

        expect(console($app)->has('install:topside'))->toBeFalse();
    });

    it('is not listed in an app with no skeleton shell provider', function (): void {
        expect(console(topside())->has('install:topside'))->toBeFalse();
    });

    it('sets up the skeleton for toolkit windows with the names it has', function (): void {
        $app = skeletonApp();
        $base = $app->basePath();
        $provider = file("{$base}/app/Providers/AppShellServiceProvider.php", FILE_IGNORE_NEW_LINES);

        [$status] = installTopside($app);
        $installed = file("{$base}/app/Providers/AppShellServiceProvider.php", FILE_IGNORE_NEW_LINES);
        $application = file_get_contents("{$base}/app/MainApplication.php");

        expect($status)->toBe(0)
            ->and(file_get_contents("{$base}/routes/navigation.php"))
            ->toBe(file_get_contents(dirname(__DIR__, 3).'/src/Surface/Toolkits/routes/navigation.php'))
            ->and(is_dir("{$base}/resources"))->toBeTrue()
            ->and(is_dir("{$base}/app/Main/Controllers"))->toBeTrue()
            ->and(is_dir("{$base}/app/Main/Middleware"))->toBeTrue()
            ->and((require "{$base}/config/toolkits.php"))->toBe(require dirname(__DIR__, 3).'/config/toolkits.php')
            ->and((require "{$base}/config/main.presentation.php")['mode'])->toBe('toolkit')
            ->and(is_executable("{$base}/main"))->toBeTrue()
            ->and($application)->toContain("use Surface\\Core\\Kernel\\ToolkitApplication;\n")
            ->toContain('class MainApplication extends ToolkitApplication')
            ->not->toContain('function activate()')
            ->toContain('function startup()')
            ->and(array_values(array_diff($installed, $provider)))
            ->toBe(['use Surface\Toolkits\ToolkitShell;', "            'toolkit' => new ToolkitShell(),"])
            ->and(count($installed))->toBe(count($provider) + 1)
            ->and(parses("{$base}/app/MainApplication.php"))->toBeTrue()
            ->and(parses("{$base}/app/Providers/AppShellServiceProvider.php"))->toBeTrue();
    });

    it('renames the entry script and main application and keeps ApplicationKernel when asked', function (): void {
        $app = skeletonApp();
        $base = $app->basePath();

        [$status] = installTopside($app, ['observatory', 'Observatory', 'ApplicationKernel']);
        $application = file_get_contents("{$base}/app/Observatory.php");
        $bootstrap = file_get_contents("{$base}/bootstrap/main.php");

        expect($status)->toBe(0)
            ->and(file_exists("{$base}/main"))->toBeFalse()
            ->and(is_executable("{$base}/observatory"))->toBeTrue()
            ->and(file_exists("{$base}/app/MainApplication.php"))->toBeFalse()
            ->and($application)->toContain('class Observatory extends ApplicationKernel')
            ->toContain('function activate()')
            ->and($bootstrap)->toContain("use App\\Observatory;\n")
            ->toContain('->withMainApplication(Observatory::class)')
            ->not->toContain('App\\MainApplication')
            ->not->toContain('(MainApplication::class)')
            ->and(parses("{$base}/app/Observatory.php"))->toBeTrue()
            ->and(parses("{$base}/bootstrap/main.php"))->toBeTrue();
    });

    it('takes its answers from --entry, --application and --kernel without asking', function (): void {
        $app = skeletonApp();
        $base = $app->basePath();

        [$status, $output] = installTopside($app, [], ['--entry' => 'observatory', '--application' => 'Observatory', '--kernel' => 'ToolkitApplication']);

        expect($status)->toBe(0)
            ->and($output)->not->toContain('What should')
            ->and(is_executable("{$base}/observatory"))->toBeTrue()
            ->and(file_get_contents("{$base}/app/Observatory.php"))->toContain('class Observatory extends ToolkitApplication')
            ->and(file_get_contents("{$base}/bootstrap/main.php"))->toContain('->withMainApplication(Observatory::class)');
    });

    it('asks only what its options leave out', function (): void {
        $app = skeletonApp();
        $base = $app->basePath();

        [$status, $output] = installTopside($app, ['ApplicationKernel'], ['--entry' => 'observatory', '--application' => 'Observatory']);

        expect($status)->toBe(0)
            ->and($output)->toContain('What should Observatory extend?')
            ->not->toContain('What should the entry script be called?')
            ->and(file_get_contents("{$base}/app/Observatory.php"))->toContain('class Observatory extends ApplicationKernel');
    });

    it('writes nothing when an option is no answer it takes', function (): void {
        $app = skeletonApp();
        $base = $app->basePath();
        $before = tree($base);

        [$status, $output] = installTopside($app, [], ['--entry' => '../observatory', '--application' => 'Observatory', '--kernel' => 'Kernel']);

        expect($status)->toBe(1)
            ->and($output)->toContain('[../observatory] is no entry script name')
            ->toContain('[Kernel] is not ApplicationKernel or ToolkitApplication.')
            ->and(tree($base))->toBe($before);
    });

    it('puts everything back when the main application has an activate() of its own', function (): void {
        $app = skeletonApp();
        $base = $app->basePath();
        $file = "{$base}/app/MainApplication.php";
        file_put_contents($file, str_replace("    {\n        // TODO: Implement activate() method.\n", "    {\n        \$this->open();\n", file_get_contents($file)));
        $before = tree($base);
        $contents = array_map(fn (string $path): string => is_file("{$base}/{$path}") ? file_get_contents("{$base}/{$path}") : '', $before);

        [$status, $output] = installTopside($app, ['observatory', 'Observatory', 'ToolkitApplication']);

        expect($status)->toBe(1)
            ->and($output)->toContain('has an activate() of its own')
            ->and(tree($base))->toBe($before)
            ->and(array_map(fn (string $path): string => is_file("{$base}/{$path}") ? file_get_contents("{$base}/{$path}") : '', $before))->toBe($contents)
            ->and(is_executable("{$base}/main"))->toBeTrue()
            ->and(console($app)->has('install:topside'))->toBeTrue();
    });

    it('writes nothing when a skeleton file is missing', function (): void {
        $app = skeletonApp();
        $base = $app->basePath();
        unlink("{$base}/bootstrap/main.php");
        $before = tree($base);

        [$status, $output] = installTopside($app);

        expect($status)->toBe(1)
            ->and($output)->toContain('[bootstrap/main.php] is missing')
            ->and(tree($base))->toBe($before);
    });
});
