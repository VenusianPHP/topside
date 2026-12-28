<?php

namespace Surface\Core\Console;

use RuntimeException;
use Voyager\Core\ApplicationKernel;
use Voyager\Filesystem\Filesystem;

/**
 * What topside:install does to the files of a fresh venusian/venusian app: the main application's
 * kernel and name, the entry script's name, the shells in the shell provider, the presentation mode,
 * and for a toolkit app its first route, controller and view.
 *
 * It checks every file it changes before it writes any, and rollBack() puts back what it wrote.
 */
class SkeletonSetup
{
    /** @var list<array{0: string, 1: ?string, 2?: int}> each path written, with what it held before (null: it was not there) and its mode */
    private array $written = [];

    /** @var list<string> each directory made */
    private array $made = [];

    public function __construct(
        private readonly Filesystem $files,
        private readonly string $base,
        private readonly string $stubs = __DIR__.'/stubs',
    ) {}

    /**
     * Whether the shell provider is the skeleton's and maps no Topside shell yet: the state
     * topside:install starts from, and the one it leaves behind is the mark that it has run.
     */
    public function pending(): bool
    {
        $provider = $this->path('app/Providers/AppShellServiceProvider.php');

        if (! $this->files->isFile($provider)) {
            return false;
        }

        $code = $this->files->get($provider);

        return preg_match($this->shellsPattern(), $code) === 1 && ! str_contains($code, 'Surface\Core\Shells');
    }

    /**
     * Refuses an app whose files are not the skeleton's, naming the file and what it lacks.
     */
    public function check(): void
    {
        $expected = [
            'main' => [],
            'app/MainApplication.php' => [
                'use '.ApplicationKernel::class.';',
                'class MainApplication extends ApplicationKernel',
            ],
            'bootstrap/main.php' => [
                'use App\MainApplication;',
                '->withMainApplication(MainApplication::class)',
            ],
            'app/Providers/AppShellServiceProvider.php' => [
                'use Voyager\Contracts\NutsAndBolts\ApplicationShell;',
            ],
            'config/main.php' => [],
        ];

        foreach ($expected as $relative => $needles) {
            $path = $this->path($relative);

            if (! $this->files->isFile($path)) {
                throw new RuntimeException("[{$relative}] is missing: topside:install sets up the venusian/venusian skeleton.");
            }

            foreach ($needles as $needle) {
                if (! str_contains($this->files->get($path), $needle)) {
                    throw new RuntimeException("[{$relative}] has no [{$needle}]: it is not the venusian/venusian skeleton's.");
                }
            }
        }

        if (preg_match($this->shellsPattern(), $this->files->get($this->path('app/Providers/AppShellServiceProvider.php'))) !== 1) {
            throw new RuntimeException('[app/Providers/AppShellServiceProvider.php] has no ApplicationShell match to add a shell to.');
        }

        $application = $this->withoutEmptyHooks($this->files->get($this->path('app/MainApplication.php')));

        foreach (['activate', 'shutdown'] as $hook) {
            if (preg_match('/function '.$hook.'\s*\(/', $application) === 1) {
                throw new RuntimeException('[app/MainApplication.php] has '.($hook === 'activate' ? 'an' : 'a')." {$hook}() of its own, which would stand in for the one a Topside kernel runs.");
            }
        }
    }

    /**
     * Why $name cannot be the entry script's name, or null when it can.
     */
    public function entryError(string $name): ?string
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $name) !== 1) {
            return "[{$name}] is no entry script name: use letters, digits, dots, dashes and underscores, starting with a letter or digit.";
        }

        return $name !== 'main' && $this->files->exists($this->path($name)) ? "[{$name}] already exists." : null;
    }

    /**
     * Why $name cannot be the main application's class name, or null when it can.
     */
    public function applicationError(string $name): ?string
    {
        $tokens = token_get_all("<?php {$name}");

        if (count($tokens) !== 2 || ! is_array($tokens[1]) || $tokens[1][0] !== T_STRING) {
            return "[{$name}] is not a class name PHP takes.";
        }

        return $name !== 'MainApplication' && $this->files->exists($this->path("app/{$name}.php")) ? "[app/{$name}.php] already exists." : null;
    }

    /**
     * Makes the changes, after check() has passed.
     *
     * @return list<string> one line for each thing done
     */
    public function apply(string $entry, string $application, Presentation $mode): array
    {
        $done = [];
        $kernel = $mode->kernel();
        $short = $this->shortName($kernel);

        $code = str_replace(
            ['use '.ApplicationKernel::class.';', 'extends ApplicationKernel', 'class MainApplication '],
            ['use '.$kernel.';', "extends {$short}", "class {$application} "],
            $this->withoutEmptyHooks($this->files->get($this->path('app/MainApplication.php'))),
        );

        if ($entry !== 'main') {
            $this->move($this->path('main'), $this->path($entry));
            $done[] = "Renaming [main] to [{$entry}]";
        }

        if ($application !== 'MainApplication') {
            $this->remove($this->path('app/MainApplication.php'));
        }
        $this->put($this->path("app/{$application}.php"), $code);
        $done[] = "Writing [app/{$application}.php], a {$short}";

        $bootstrap = $this->path('bootstrap/main.php');
        $this->put($bootstrap, str_replace(
            ['use App\MainApplication;', '->withMainApplication(MainApplication::class)'],
            ["use App\\{$application};", "->withMainApplication({$application}::class)"],
            $this->files->get($bootstrap),
        ));

        $this->addShells($mode);
        $done[] = 'Adding the '.implode(' and ', array_keys($mode->shells())).' '.(count($mode->shells()) === 1 ? 'shell' : 'shells').' to [app/Providers/AppShellServiceProvider.php]';

        foreach ($this->setMode($mode) as $relative) {
            $done[] = "Setting the presentation mode to [{$mode->value}] in [{$relative}]";
        }

        if ($mode === Presentation::TOOLKIT) {
            foreach ([
                'routes/navigation.php' => 'navigation.stub',
                'app/Main/Controllers/WelcomeController.php' => 'welcome.controller.stub',
                'resources/welcome.sharp.php' => 'welcome.sharp.stub',
            ] as $relative => $stub) {
                if ($this->files->exists($this->path($relative))) {
                    continue;
                }

                $this->directory(dirname($this->path($relative)));
                $this->put($this->path($relative), $this->files->get("{$this->stubs}/{$stub}"));
                $done[] = "Writing [{$relative}]";
            }

            $this->directory($this->path('app/Main/Middleware'));
        }

        return $done;
    }

    /**
     * Counts a file something else wrote during the install (a published config file) as written here,
     * so rollBack() takes it away.
     */
    public function created(string $path): void
    {
        $this->written[] = [$path, null];
    }

    /**
     * Puts every file back as it was and takes away every directory made, last change first.
     */
    public function rollBack(): void
    {
        foreach (array_reverse($this->written) as $change) {
            [$path, $contents] = $change;

            if (is_null($contents)) {
                $this->files->delete($path);
            } else {
                $this->files->put($path, $contents);
                isset($change[2]) && $this->files->chmod($path, $change[2]);
            }
        }

        foreach (array_reverse($this->made) as $directory) {
            $this->files->deleteDirectory($directory);
        }

        $this->written = $this->made = [];
    }

    /**
     * The skeleton's shell match, from its opening line through the blank and comment lines under it,
     * where the first arm goes.
     */
    private function shellsPattern(): string
    {
        return '/(registerSingleton\(ApplicationShell::class, fn \(\) => match \(\$this->mode\(\)\) \{)\n(?:[ \t]*(?:\/\/[^\n]*)?\n)+/';
    }

    /**
     * The main application without the startup(), activate() and shutdown() the skeleton ships with
     * nothing in them but a comment: left there, the last two would stand in for the kernel's.
     */
    private function withoutEmptyHooks(string $code): string
    {
        foreach (['startup', 'activate', 'shutdown'] as $hook) {
            $code = (string) preg_replace('/\n    protected function '.$hook.'\(\): void\n    \{\n[ \t]*\/\/[^\n]*\n    \}\n/', '', $code);
        }

        return $code;
    }

    /**
     * Adds the mode's shells to the shell provider's match, each made by the container, which holds
     * one of each for the application.
     */
    private function addShells(Presentation $mode): void
    {
        $provider = $this->path('app/Providers/AppShellServiceProvider.php');
        $imports = '';
        $arms = '';

        foreach ($mode->shells() as $name => $shell) {
            $imports .= "use {$shell};\n";
            $arms .= "            '{$name}' => \$this->app->make({$this->shortName($shell)}::class),\n";
        }

        $code = str_replace(
            'use Voyager\Contracts\NutsAndBolts\ApplicationShell;',
            $imports.'use Voyager\Contracts\NutsAndBolts\ApplicationShell;',
            $this->files->get($provider),
        );

        $this->put($provider, (string) preg_replace_callback(
            $this->shellsPattern(),
            fn (array $match): string => "{$match[1]}\n{$arms}\n",
            $code,
            1,
        ));
    }

    /**
     * Sets main.presentation.mode where the app reads it: config/main.php, and the published
     * config/main.presentation.php over it when that is there.
     *
     * @return list<string> the files changed, relative to the app
     */
    private function setMode(Presentation $mode): array
    {
        $changed = [];
        $patterns = [
            'config/main.php' => "/('presentation'\s*=>\s*\[\s*'mode'\s*=>\s*)'[A-Za-z-]*'/",
            'config/main.presentation.php' => "/('mode'\s*=>\s*env\('MAIN_PRESENTATION_MODE',\s*)'[A-Za-z-]*'/",
        ];

        foreach ($patterns as $relative => $pattern) {
            $path = $this->path($relative);

            if (! $this->files->isFile($path)) {
                continue;
            }

            $before = $this->files->get($path);
            $after = (string) preg_replace($pattern, "\$1'{$mode->value}'", $before, 1);

            if ($after !== $before) {
                $this->put($path, $after);
                $changed[] = $relative;
            }
        }

        return $changed;
    }

    private function directory(string $path): void
    {
        // Each missing parent is made, and taken away again on a roll back, before the directory.
        $missing = [];
        for ($directory = $path; ! $this->files->isDirectory($directory); $directory = dirname($directory)) {
            array_unshift($missing, $directory);
        }

        foreach ($missing as $directory) {
            $this->files->makeDirectory($directory);
            $this->made[] = $directory;
        }
    }

    private function move(string $from, string $to): void
    {
        $mode = $this->mode($from);
        $this->put($to, $this->files->get($from));
        $this->files->chmod($to, $mode);
        $this->remove($from);
    }

    private function put(string $path, string $contents): void
    {
        $this->written[] = [$path, $this->files->exists($path) ? $this->files->get($path) : null];
        $this->files->put($path, $contents);
    }

    private function remove(string $path): void
    {
        $this->written[] = [$path, $this->files->get($path), $this->mode($path)];
        $this->files->delete($path);
    }

    private function mode(string $path): int
    {
        return (int) octdec((string) $this->files->chmod($path));
    }

    private function path(string $relative): string
    {
        return rtrim($this->base, '/').'/'.$relative;
    }

    private function shortName(string $class): string
    {
        return substr($class, strrpos($class, '\\') + 1);
    }
}
