<?php

declare(strict_types=1);

use Surface\Core\Console\Presentation;
use Surface\Core\Console\SkeletonSetup;
use Surface\Core\Console\TopsideInstallCommand;
use Surface\Core\Kernels\DisplayApplication;
use Surface\Core\Kernels\WindowedMVCApplication;
use Surface\Core\Kernels\WindowStageApplication;
use Surface\Core\Providers\TopsideServiceProvider;
use Voyager\Filesystem\Filesystem;

/**
 * A fresh copy of the venusian/venusian 0.12 skeleton's files that topside:install changes
 * (tests/Fixtures/Skeleton, each kept under a .skeleton name), in a folder of its own.
 */
function skeleton(): string
{
    $base = sys_get_temp_dir().'/topside-install-'.bin2hex(random_bytes(4));
    $source = dirname(__DIR__, 2).'/Fixtures/Skeleton';

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS)) as $file) {
        $target = $base.'/'.substr(preg_replace('/\.skeleton$/', '', $file->getPathname()), strlen($source) + 1);
        is_dir(dirname($target)) || mkdir(dirname($target), 0755, true);
        copy($file->getPathname(), $target);
    }
    chmod("{$base}/main", 0755);

    return $base;
}

/**
 * Every file under $base with its contents, by its path relative to it.
 *
 * @return array<string, string>
 */
function contents(string $base): array
{
    $files = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS)) as $file) {
        $files[substr($file->getPathname(), strlen($base) + 1)] = (string) file_get_contents($file->getPathname());
    }
    ksort($files);

    return $files;
}

afterEach(function () {
    foreach (glob(sys_get_temp_dir().'/topside-install-*') ?: [] as $base) {
        new Filesystem()->deleteDirectory($base);
    }
});

it('is bound and registered by the whole package', function () {
    test()->app->register(TopsideServiceProvider::class);

    expect(test()->app->isBound(TopsideInstallCommand::class))->toBeTrue()
        ->and(test()->app->make(TopsideInstallCommand::class)->getName())->toBe('topside:install');
});

it('names the kernel and the shells of each presentation mode', function () {
    expect(Presentation::TOOLKIT->kernel())->toBe(WindowedMVCApplication::class)
        ->and(Presentation::STAGED->kernel())->toBe(WindowStageApplication::class)
        ->and(Presentation::MAPPED->kernel())->toBe(DisplayApplication::class)
        ->and(Presentation::PANEL->kernel())->toBe(DisplayApplication::class)
        ->and(array_keys(Presentation::TOOLKIT->shells()))->toBe(['toolkit'])
        ->and(array_keys(Presentation::STAGED->shells()))->toBe(['staged'])
        ->and(array_keys(Presentation::PANEL->shells()))->toBe(['mapped', 'panel'])
        ->and(Presentation::named('Staged'))->toBe(Presentation::STAGED)
        ->and(Presentation::named('window'))->toBeNull();
});

it('sets the skeleton up as a toolkit app: kernel, shell, mode, and a first route, controller and view', function () {
    $base = skeleton();
    $setup = new SkeletonSetup(new Filesystem(), $base);

    expect($setup->pending())->toBeTrue();

    $setup->check();
    $done = $setup->apply('main', 'MainApplication', Presentation::TOOLKIT);

    $application = file_get_contents("{$base}/app/MainApplication.php");
    $provider = file_get_contents("{$base}/app/Providers/AppShellServiceProvider.php");

    expect($application)->toContain('use Surface\Core\Kernels\WindowedMVCApplication;')
        ->and($application)->toContain('class MainApplication extends WindowedMVCApplication')
        ->and($application)->toContain('protected array $app_bootstrappers = [];')
        ->and($application)->not->toContain('function activate')
        ->and($application)->not->toContain('function shutdown')
        ->and($application)->not->toContain('function startup')
        ->and($provider)->toContain("use Surface\\Core\\Shells\\ToolkitShell;\nuse Voyager\\Contracts\\NutsAndBolts\\ApplicationShell;")
        ->and($provider)->toContain("match (\$this->mode()) {\n            'toolkit' => \$this->app->make(ToolkitShell::class),\n\n            default =>")
        ->and(file_get_contents("{$base}/config/main.php"))->toContain("'mode' => 'toolkit'")
        ->and(file_get_contents("{$base}/routes/navigation.php"))->toContain("Route::get('/', [WelcomeController::class, 'index']);")
        ->and(file_get_contents("{$base}/app/Main/Controllers/WelcomeController.php"))->toContain("View::render('welcome');")
        ->and(file_get_contents("{$base}/resources/welcome.sharp.php"))->toContain('@template')
        ->and(is_dir("{$base}/app/Main/Middleware"))->toBeTrue()
        ->and($setup->pending())->toBeFalse()
        ->and($done)->toContain('Writing [app/MainApplication.php], a WindowedMVCApplication')
        ->and($done)->toContain('Adding the toolkit shell to [app/Providers/AppShellServiceProvider.php]');

    // What it wrote is PHP the app can load.
    foreach (['app/MainApplication.php', 'app/Providers/AppShellServiceProvider.php', 'routes/navigation.php', 'app/Main/Controllers/WelcomeController.php', 'bootstrap/main.php'] as $file) {
        exec(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg("{$base}/{$file}").' 2>&1', $output, $status);
        expect($status)->toBe(0, $file);
    }
});

it('renames the entry script and the main application as asked, keeping the script executable', function () {
    $base = skeleton();
    $setup = new SkeletonSetup(new Filesystem(), $base);
    $setup->check();
    $setup->apply('stargazer', 'Stargazer', Presentation::STAGED);

    expect(file_exists("{$base}/main"))->toBeFalse()
        ->and(is_executable("{$base}/stargazer"))->toBeTrue()
        ->and(file_exists("{$base}/app/MainApplication.php"))->toBeFalse()
        ->and(file_get_contents("{$base}/app/Stargazer.php"))->toContain('class Stargazer extends WindowStageApplication')
        ->and(file_get_contents("{$base}/bootstrap/main.php"))->toContain('use App\Stargazer;')
        ->and(file_get_contents("{$base}/bootstrap/main.php"))->toContain('->withMainApplication(Stargazer::class)')
        ->and(file_get_contents("{$base}/app/Providers/AppShellServiceProvider.php"))->toContain("'staged' => \$this->app->make(ActorStageShell::class),")
        ->and(file_get_contents("{$base}/config/main.php"))->toContain("'mode' => 'staged'")
        ->and(file_exists("{$base}/routes/navigation.php"))->toBeFalse();
});

it('gives a display app both display shells, and sets the mode in the published config over main.php', function () {
    $base = skeleton();
    file_put_contents("{$base}/config/main.presentation.php", (string) file_get_contents(dirname(__DIR__, 3).'/config/presentation.php'));
    $setup = new SkeletonSetup(new Filesystem(), $base);
    $setup->check();
    $setup->apply('main', 'MainApplication', Presentation::PANEL);

    $provider = file_get_contents("{$base}/app/Providers/AppShellServiceProvider.php");

    expect(file_get_contents("{$base}/app/MainApplication.php"))->toContain('class MainApplication extends DisplayApplication')
        ->and($provider)->toContain("'mapped' => \$this->app->make(MappedDisplayShell::class),\n            'panel' => \$this->app->make(WiredPanelShell::class),")
        ->and(file_get_contents("{$base}/config/main.presentation.php"))->toContain("env('MAIN_PRESENTATION_MODE','panel')")
        ->and(file_get_contents("{$base}/config/main.php"))->toContain("'mode' => 'panel'");
});

it('puts the app back as it was when rolled back, published files included', function () {
    $base = skeleton();
    $before = contents($base);
    $setup = new SkeletonSetup(new Filesystem(), $base);
    $setup->check();

    file_put_contents("{$base}/config/ui-toolkits.php", '<?php return [];');
    $setup->created("{$base}/config/ui-toolkits.php");
    $setup->apply('window', 'Window', Presentation::TOOLKIT);
    $setup->rollBack();

    expect(contents($base))->toBe($before)
        ->and(is_executable("{$base}/main"))->toBeTrue()
        ->and(is_dir("{$base}/routes"))->toBeFalse()
        ->and(is_dir("{$base}/app/Main"))->toBeFalse()
        ->and($setup->pending())->toBeTrue();
});

it('refuses an app that is not the skeleton, or whose main application has an activate() of its own', function () {
    $base = skeleton();
    $application = (string) file_get_contents("{$base}/app/MainApplication.php");
    file_put_contents("{$base}/app/MainApplication.php", preg_replace('/(function activate\(\): void\n    \{\n)[^\n]*\n/', "$1        \$this->ready = true;\n", $application));

    expect(fn () => new SkeletonSetup(new Filesystem(), $base)->check())
        ->toThrow(RuntimeException::class, '[app/MainApplication.php] has an activate() of its own, which would stand in for the one a Topside kernel runs.');

    unlink("{$base}/bootstrap/main.php");

    expect(fn () => new SkeletonSetup(new Filesystem(), $base)->check())
        ->toThrow(RuntimeException::class, '[bootstrap/main.php] is missing: topside:install sets up the venusian/venusian skeleton.');
});

it('checks the names it is given', function () {
    $base = skeleton();
    touch("{$base}/computer");
    $setup = new SkeletonSetup(new Filesystem(), $base);

    expect($setup->entryError('main'))->toBeNull()
        ->and($setup->entryError('my app'))->toContain('is no entry script name')
        ->and($setup->entryError('computer'))->toBe('[computer] already exists.')
        ->and($setup->applicationError('MainApplication'))->toBeNull()
        ->and($setup->applicationError('9Lives'))->toBe('[9Lives] is not a class name PHP takes.');
});
