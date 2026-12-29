<?php

namespace Venusian\Topside\Tests\Fixtures\Painting;

use Voyager\NutsAndBolts\ServiceProvider;
use Surface\Painting\PaintingDrawerRepository;

/**
 * Registers the probe drawer as "probe", the way a package's provider registers its own.
 */
class ProbeDrawerProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->make(PaintingDrawerRepository::class)->register('probe', fn() => new ProbeDrawer());
    }
}
