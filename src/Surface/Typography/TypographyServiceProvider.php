<?php

namespace Surface\Typography;

use ReflectionException;
use Surface\Typography\Breakers\LineBreakerLibraryManager;
use Surface\Typography\Catalogs\FontCatalogLibraryManager;
use Surface\Typography\Faces\FontFaceLibraryManager;
use Surface\Typography\Orderers\TextOrdererLibraryManager;
use Surface\Typography\Rasterizers\RasterizerManager;
use Surface\Typography\Shapers\FontShaperLibraryManager;
use Surface\Typography\Typesetters\TypesetterManager;
use Voyager\Contracts\Core\FrameworkCore;
use Voyager\NutsAndBolts\ServiceProvider;

/**
 * The seven managers of the typography component, on which a library's package registers its driver, and the fonts an
 * application names.
 */
class TypographyServiceProvider extends ServiceProvider
{
    /** @var array<string, class-string<TypographyManager>> */
    private array $managers = [
        'typography.catalogs' => FontCatalogLibraryManager::class,
        'typography.shapers' => FontShaperLibraryManager::class,
        'typography.faces' => FontFaceLibraryManager::class,
        'typography.breakers' => LineBreakerLibraryManager::class,
        'typography.orderers' => TextOrdererLibraryManager::class,
        'typography.typesetters' => TypesetterManager::class,
        'typography.rasterizers' => RasterizerManager::class,
    ];

    /**
     * @throws ReflectionException
     */
    public function register(): void
    {
        foreach ($this->managers as $name => $manager) {
            $this->app->registerSingleton($name, fn (FrameworkCore $app) => new $manager($app));
            $this->app->alias($name, $manager);
        }

        $this->app->registerSingleton('typography', fn (FrameworkCore $app) => new FontRegistry(
            config('typography.fonts', []),
            config('typography.default'),
            static function () use ($app): array {
                $driver = $app->make('typography.catalogs')->driver();

                return [$driver->driver(), $driver->catalog()];
            },
            static fn (string $path): string => $app->basePath($path),
        ));
        $this->app->alias('typography', FontRegistry::class);

        $this->app->registerSingleton('typography.setter', fn (FrameworkCore $app) => new TextSetter(
            static fn (): array => [
                $app->make('typography.catalogs')->driver()->catalog(),
                $app->make('typography.shapers')->driver()->shaper(),
                $app->make('typography.faces')->driver(),
                $app->make('typography.typesetters')->driver(),
                $app->make('typography.breakers')->driver()->breaker(),
                $app->make('typography.orderers')->driver()->orderer(),
            ],
            (int) config('typography.kept', 512),
        ));
        $this->app->alias('typography.setter', TextSetter::class);
    }
}
