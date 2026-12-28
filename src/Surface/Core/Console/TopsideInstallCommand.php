<?php

namespace Surface\Core\Console;

use Throwable;
use RuntimeException;
use Voyager\Console\Command;
use Voyager\Filesystem\Filesystem;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

use function Laravel\Prompts\text;
use function Laravel\Prompts\select;

/**
 * Turns a fresh venusian/venusian app into a Topside app: the topside config published, the main
 * application on a Topside kernel under the name asked for, the entry script named as asked, the
 * kernel's shells in the shell provider, the presentation mode, and for a toolkit app its first
 * route, controller and view, so the entry script opens a window once a toolkit is installed and
 * named in ui-toolkits.default.
 *
 * --entry, --application and --mode answer its questions, so a run with no terminal (an
 * installer's) need not take the defaults.
 *
 * It is listed only while the shell provider is the skeleton's and maps no Topside shell: once it
 * has run, it is gone. A step that fails leaves the app as it was.
 */
#[AsCommand(name: 'topside:install')]
class TopsideInstallCommand extends Command
{
    protected ?string $name = 'topside:install';

    protected string $description = 'Set up a fresh application for Topside: its config, the main application\'s kernel, the shell and the presentation mode';

    public function __construct(protected Filesystem $files)
    {
        parent::__construct();
    }

    public function isEnabled(): bool
    {
        return $this->setup()->pending();
    }

    public function handle(): int
    {
        $setup = $this->setup();

        try {
            $setup->check();
            $given = $this->given($setup);

            $this->publishConfig($setup);

            $entry = $given['entry'] ?? $this->askEntry($setup);
            $application = $given['application'] ?? $this->askApplication($setup);
            $mode = $given['mode'] ?? $this->askMode($application);

            foreach ($setup->apply($entry, $application, $mode) as $line) {
                $this->components->task($line);
            }
        } catch (Throwable $e) {
            $setup->rollBack();
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $kernel = substr($mode->kernel(), strrpos($mode->kernel(), '\\') + 1);
        $this->components->info("Topside is set up: [{$entry}] starts App\\{$application}, a {$kernel} in [{$mode->value}] mode.");

        return self::SUCCESS;
    }

    protected function setup(): SkeletonSetup
    {
        return new SkeletonSetup($this->files, $this->venusian->basePath());
    }

    /**
     * The answers given as options, each checked as its prompt checks it.
     *
     * @return array{entry: ?string, application: ?string, mode: ?Presentation}
     */
    protected function given(SkeletonSetup $setup): array
    {
        $entry = $this->option('entry');
        $application = $this->option('application');
        $mode = $this->option('mode');
        $presentation = is_null($mode) ? null : Presentation::named($mode);

        $errors = array_filter([
            is_null($entry) ? null : $setup->entryError($entry),
            is_null($application) ? null : $setup->applicationError($application),
            is_null($mode) || ! is_null($presentation) ? null : "[{$mode}] is not a presentation mode: ".Presentation::names().'.',
        ]);

        if ($errors !== []) {
            throw new RuntimeException(implode(' ', $errors));
        }

        return ['entry' => $entry, 'application' => $application, 'mode' => $presentation];
    }

    protected function askEntry(SkeletonSetup $setup): string
    {
        return text(
            label: 'What should the entry script be called?',
            default: 'main',
            required: true,
            validate: fn (string $name): ?string => $setup->entryError($name),
        );
    }

    protected function askApplication(SkeletonSetup $setup): string
    {
        return text(
            label: 'What should the main application class be called?',
            default: 'MainApplication',
            required: true,
            validate: fn (string $name): ?string => $setup->applicationError($name),
        );
    }

    protected function askMode(string $application): Presentation
    {
        $options = [];
        foreach (Presentation::cases() as $mode) {
            $options[$mode->value] = "{$mode->value} — {$mode->description()}";
        }

        return Presentation::from((string) select(
            label: "How does {$application} present itself?",
            options: $options,
            default: Presentation::TOOLKIT->value,
        ));
    }

    /**
     * Publishes topside's config files that the app does not have yet.
     */
    protected function publishConfig(SkeletonSetup $setup): void
    {
        $before = $this->configFiles();

        $status = $this->call('vendor:publish', ['--tag' => 'surface-config']);

        foreach (array_diff($this->configFiles(), $before) as $published) {
            $setup->created($published);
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

    /**
     * @return array<int, array<int, mixed>>
     */
    protected function getOptions(): array
    {
        return [
            ['entry', null, InputOption::VALUE_REQUIRED, 'What to call the entry script (main), instead of asking'],
            ['application', null, InputOption::VALUE_REQUIRED, 'What to call the main application class (MainApplication), instead of asking'],
            ['mode', null, InputOption::VALUE_REQUIRED, 'How the application presents itself: '.Presentation::names().', instead of asking'],
        ];
    }
}
