<?php

namespace Surface\Images;

use ReflectionException;
use Surface\Images\Converters\PixelConverterManager;
use Surface\Images\Decoders\ImageDecoderManager;
use Voyager\Contracts\Core\FrameworkCore;
use Voyager\NutsAndBolts\ServiceProvider;

/** The images component's managers. They build nothing. */
class ImagesServiceProvider extends ServiceProvider
{
    /**
     * @throws ReflectionException
     */
    public function register(): void
    {
        $this->app->registerSingleton('images.converters', fn (FrameworkCore $app) => new PixelConverterManager($app));
        $this->app->alias('images.converters', PixelConverterManager::class);

        $this->app->registerSingleton('images.decoders', fn (FrameworkCore $app) => new ImageDecoderManager($app));
        $this->app->alias('images.decoders', ImageDecoderManager::class);
    }
}
