<?php

namespace Surface\Core\Console;

use Throwable;
use RuntimeException;
use Voyager\Console\Command;
use Voyager\Filesystem\Filesystem;
use Voyager\Core\ApplicationKernel;
use Surface\Toolkits\ToolkitShell;
use Surface\Core\Kernel\ToolkitApplication;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

use function Laravel\Prompts\text;
use function Laravel\Prompts\select;

/**
 * Turns a fresh venusian/venusian app into a toolkit app: navigation routes, resources, the
 * topside config, app/Main/Controllers and app/Main/Middleware, the entry script and main
 * application named as asked, the main application's kernel, and the 'toolkit' shell mode.
 *
 * --entry, --application and --kernel answer its questions, so a run with no terminal (an
 * installer's) need not take the defaults.
 *
 * It is there only while the skeleton's shell provider has no 'toolkit' mode, the last thing it
 * writes: once it has run, it is gone. It reads every file it changes before it writes any, and
 * puts back what it wrote when a step fails.
 */
#[AsCommand(name: 'install:topside')]
class TopsideInstallCommand extends Command
{
    /** The skeleton's shell match, opened on an empty line where its first arm goes. */
    public const string SHELLS = '/(registerSingleton\(ApplicationShell::class, fn \(\) => match \(\$this->mode\(\)\) \{)\n[ \t]*\n/';

    /** The skeleton's activate(), with nothing in it but a comment: it would stand in for ToolkitApplication's. */
    public const string ACTIVATE = '/\n    protected function activate\(\): void\n    \{\n[ \t]*\/\/[^\n]*\n    \}\n/';

    protected ?string $name = 'install:topside';

    protected string $description = 'Set up a fresh application for toolkit windows: routes, resources, the topside config, controllers, middleware and the toolkit shell';

    /** @var list<array{0: string, 1: ?string, 2?: int}> each path written, with what it held before (null: it was not there) and its mode */
    private array $written = [];

    /** @var list<string> each directory made */
    private array $made = [];

    public function __construct(protected Filesystem $files)
    {
        parent::__construct();
    }

    /**
     * Listed only in an app whose shell provider is the skeleton's and has no 'toolkit' mode yet.
     */
    public function isEnabled(): bool
    {
        $provider = $this->venusian->basePath('app/Providers/AppShellServiceProvider.php');

        if (! is_file($provider)) {
            return false;
        }

        $code = (string) file_get_contents($provider);

        return preg_match(self::SHELLS, $code) === 1 && ! str_contains($code, 'ToolkitShell');
    }

    public function handle(): int
    {
        try {
            $skeleton = $this->skeleton();
            $given = $this->given();

            $this->copy(dirname(__DIR__, 2).'/Toolkits/routes/navigation.php', $this->venusian->basePath('routes/navigation.php'));
            $this->directory($this->venusian->basePath('resources'));
            $this->publishConfig();
            $this->directory($this->venusian->path('Main/Controllers'));
            $this->directory($this->venusian->path('Main/Middleware'));

            $entry = $given['entry'] ?? $this->askEntry();
            $application = $given['application'] ?? $this->askApplication();
            $kernel = isset($given['kernel']) ? self::kernels()[$given['kernel']] : $this->askKernel($application);

            $this->name($entry, $application, $kernel, $skeleton);
            $this->addToolkitShell($skeleton['provider']);
        } catch (Throwable $e) {
            $this->rollBack();
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info("The toolkit is set up: [{$entry}] starts App\\{$application}.");

        return self::SUCCESS;
    }

    /**
     * The skeleton's files this changes, each checked for what the change expects to find.
     *
     * @return array{entry: string, application: string, bootstrap: string, provider: string}
     */
    protected function skeleton(): array
    {
        $expected = [
            'entry' => [$this->venusian->basePath('main'), []],
            'application' => [$this->venusian->path('MainApplication.php'), [
                'use '.ApplicationKernel::class.';',
                'class MainApplication extends ApplicationKernel',
            ]],
            'bootstrap' => [$this->venusian->bootstrapPath('main.php'), [
                'use App\MainApplication;',
                '->withMainApplication(MainApplication::class)',
            ]],
            'provider' => [$this->venusian->path('Providers/AppShellServiceProvider.php'), [
                'use Voyager\Contracts\NutsAndBolts\ApplicationShell;',
            ]],
        ];

        $skeleton = [];
        foreach ($expected as $file => [$path, $needles]) {
            $relative = $this->relative($path);

            if (! $this->files->isFile($path)) {
                throw new RuntimeException("[{$relative}] is missing: install:topside sets up the venusian/venusian skeleton.");
            }

            foreach ($needles as $needle) {
                if (! str_contains($this->files->get($path), $needle)) {
                    throw new RuntimeException("[{$relative}] has no [{$needle}]: it is not the venusian/venusian skeleton's.");
                }
            }

            $skeleton[$file] = $path;
        }

        if (preg_match(self::SHELLS, $this->files->get($skeleton['provider'])) !== 1) {
            throw new RuntimeException('[app/Providers/AppShellServiceProvider.php] has no ApplicationShell match to add the toolkit to.');
        }

        return $skeleton;
    }

    /**
     * The answers given as options, each checked as its prompt checks it.
     *
     * @return array{entry: ?string, application: ?string, kernel: ?string}
     */
    protected function given(): array
    {
        $given = [
            'entry' => $this->option('entry'),
            'application' => $this->option('application'),
            'kernel' => $this->option('kernel'),
        ];

        $errors = array_filter([
            is_null($given['entry']) ? null : $this->entryError($given['entry']),
            is_null($given['application']) ? null : $this->applicationError($given['application']),
            is_null($given['kernel']) || isset(self::kernels()[$given['kernel']]) ? null : "[{$given['kernel']}] is not ".implode(' or ', array_keys(self::kernels())).'.',
        ]);

        if ($errors !== []) {
            throw new RuntimeException(implode(' ', $errors));
        }

        return $given;
    }

    protected function askEntry(): string
    {
        return text(
            label: 'What should the entry script be called?',
            default: 'main',
            required: true,
            validate: fn (string $name): ?string => $this->entryError($name),
        );
    }

    protected function askApplication(): string
    {
        return text(
            label: 'What should the main application class be called?',
            default: 'MainApplication',
            required: true,
            validate: fn (string $name): ?string => $this->applicationError($name),
        );
    }

    /**
     * @return class-string<ApplicationKernel>
     */
    protected function askKernel(string $application): string
    {
        return self::kernels()[(string) select(
            label: "What should {$application} extend?",
            options: array_combine(array_keys(self::kernels()), array_keys(self::kernels())),
            default: 'ToolkitApplication',
        )];
    }

    /**
     * What --kernel and the kernel prompt take, and the class each names.
     *
     * @return array<string, class-string<ApplicationKernel>>
     */
    public static function kernels(): array
    {
        return [
            'ApplicationKernel' => ApplicationKernel::class,
            'ToolkitApplication' => ToolkitApplication::class,
        ];
    }

    protected function entryError(string $name): ?string
    {
        if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $name)) {
            return "[{$name}] is no entry script name: use letters, digits, dots, dashes and underscores, starting with a letter or digit.";
        }

        return $name !== 'main' && $this->files->exists($this->venusian->basePath($name)) ? "[{$name}] already exists." : null;
    }

    protected function applicationError(string $name): ?string
    {
        $tokens = token_get_all("<?php {$name}");

        if (count($tokens) !== 2 || ! is_array($tokens[1]) || $tokens[1][0] !== T_STRING) {
            return "[{$name}] is not a class name PHP takes.";
        }

        return $name !== 'MainApplication' && $this->files->exists($this->venusian->path("{$name}.php")) ? "[app/{$name}.php] already exists." : null;
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    protected function getOptions(): array
    {
        return [
            ['entry', null, InputOption::VALUE_REQUIRED, 'What to call the entry script (main), instead of asking'],
            ['application', null, InputOption::VALUE_REQUIRED, 'What to call the main application class (MainApplication), instead of asking'],
            ['kernel', null, InputOption::VALUE_REQUIRED, 'What the main application extends, ApplicationKernel or ToolkitApplication, instead of asking'],
        ];
    }

    /**
     * Gives the entry script and main application their names and the application its kernel.
     *
     * @param class-string<ApplicationKernel> $kernel
     * @param array{entry: string, application: string, bootstrap: string, provider: string} $skeleton
     */
    protected function name(string $entry, string $application, string $kernel, array $skeleton): void
    {
        $code = $this->files->get($skeleton['application']);

        if ($kernel === ToolkitApplication::class) {
            if (preg_match(self::ACTIVATE, $code) !== 1) {
                throw new RuntimeException('[app/MainApplication.php] has an activate() of its own, which would stand in for the one ToolkitApplication opens its window with.');
            }

            $code = str_replace(
                ['use '.ApplicationKernel::class.';', 'extends ApplicationKernel'],
                ['use '.ToolkitApplication::class.';', 'extends ToolkitApplication'],
                (string) preg_replace(self::ACTIVATE, '', $code),
            );
        }

        $code = str_replace('class MainApplication ', "class {$application} ", $code);

        $this->move($skeleton['entry'], $this->venusian->basePath($entry));
        if ($application !== 'MainApplication') {
            $this->remove($skeleton['application']);
        }
        $this->put($this->venusian->path("{$application}.php"), $code);
        $this->components->task("Writing [app/{$application}.php], a {$this->shortName($kernel)}");

        $this->put($skeleton['bootstrap'], str_replace(
            ['use App\MainApplication;', '->withMainApplication(MainApplication::class)'],
            ["use App\\{$application};", "->withMainApplication({$application}::class)"],
            $this->files->get($skeleton['bootstrap']),
        ));
    }

    /**
     * Adds the 'toolkit' mode to the shell provider's match: the mark that this has run.
     */
    protected function addToolkitShell(string $provider): void
    {
        $code = str_replace(
            'use Voyager\Contracts\NutsAndBolts\ApplicationShell;',
            'use '.ToolkitShell::class.";\nuse Voyager\\Contracts\\NutsAndBolts\\ApplicationShell;",
            $this->files->get($provider),
        );

        $this->put($provider, (string) preg_replace(self::SHELLS, "\$1\n            'toolkit' => new ToolkitShell(),\n", $code, 1));
        $this->components->task("Adding the toolkit shell to [{$this->relative($provider)}]");
    }

    /**
     * Publishes topside's config files that the app does not have yet.
     */
    protected function publishConfig(): void
    {
        $before = $this->configFiles();
        $this->files->isDirectory($this->venusian->configPath()) || $this->made[] = $this->venusian->configPath();

        $status = $this->call('vendor:publish', ['--tag' => 'surface-config']);

        foreach (array_diff($this->configFiles(), $before) as $published) {
            $this->written[] = [$published, null];
        }

        if ($status !== self::SUCCESS) {
            throw new RuntimeException('The topside config could not be published.');
        }
    }

    /**
     * @return list<string>
     */
    protected function configFiles(): array
    {
        return $this->files->isDirectory($this->venusian->configPath())
            ? array_map(fn ($file): string => $file->getPathname(), $this->files->files($this->venusian->configPath()))
            : [];
    }

    protected function copy(string $from, string $to): void
    {
        if ($this->files->exists($to)) {
            $this->components->twoColumnDetail("File [{$this->relative($to)}] already exists", '<fg=yellow;options=bold>SKIPPED</>');

            return;
        }

        $this->directory(dirname($to), quiet: true);
        $this->put($to, $this->files->get($from));
        $this->components->task("Copying file [{$this->relative($to)}]");
    }

    protected function directory(string $path, bool $quiet = false): void
    {
        if ($this->files->isDirectory($path)) {
            $quiet || $this->components->twoColumnDetail("Directory [{$this->relative($path)}] already exists", '<fg=yellow;options=bold>SKIPPED</>');

            return;
        }

        // Each missing parent is made, and taken away again on a roll back, before the directory.
        $missing = [];
        for ($dir = $path; ! $this->files->isDirectory($dir); $dir = dirname($dir)) {
            array_unshift($missing, $dir);
        }

        foreach ($missing as $dir) {
            $this->files->makeDirectory($dir);
            $this->made[] = $dir;
        }

        $quiet || $this->components->task("Creating directory [{$this->relative($path)}]");
    }

    protected function move(string $from, string $to): void
    {
        if ($from === $to) {
            return;
        }

        $this->put($to, $this->files->get($from));
        $this->files->chmod($to, $this->mode($from));
        $this->remove($from);
        $this->components->task("Renaming [{$this->relative($from)}] to [{$this->relative($to)}]");
    }

    protected function put(string $path, string $contents): void
    {
        $this->written[] = [$path, $this->files->exists($path) ? $this->files->get($path) : null];
        $this->files->put($path, $contents);
    }

    protected function remove(string $path): void
    {
        $this->written[] = [$path, $this->files->get($path), $this->mode($path)];
        $this->files->delete($path);
    }

    /**
     * Puts every file back as it was and takes away every directory made, last change first.
     */
    protected function rollBack(): void
    {
        foreach (array_reverse($this->written) as $change) {
            [$path, $contents] = $change;

            if ($contents === null) {
                $this->files->delete($path);
            } else {
                $this->files->put($path, $contents);
                isset($change[2]) && $this->files->chmod($path, $change[2]);
            }
        }

        foreach (array_reverse($this->made) as $dir) {
            $this->files->deleteDirectory($dir);
        }

        $this->written = $this->made = [];
    }

    protected function mode(string $path): int
    {
        return (int) octdec((string) $this->files->chmod($path));
    }

    protected function relative(string $path): string
    {
        return str_replace($this->venusian->basePath().'/', '', $path);
    }

    protected function shortName(string $class): string
    {
        return substr($class, strrpos($class, '\\') + 1);
    }
}
