<?php

namespace Surface\Core\Bootstrap;

use Surface\Painting\Shading\ShaderSetRepository;
use Voyager\Contracts\Core\FrameworkCore as Application;
use Surface\Contracts\Painting\Exceptions\PaintingException;
use Surface\Contracts\Core\Bootstrap\TopsideBootstrapper;

/**
 * Stops the application as it boots when config.painting.shaders names a set no package registered,
 * or asks for one in a way there is none of: the painters it would be handed to could draw nothing
 * that needs it.
 */
class ConnectPaintingShaders implements TopsideBootstrapper
{
    public function bootstrap(Application $app): void
    {
        $sets = $app->make(ShaderSetRepository::class);

        foreach ($app['config']['painting.shaders'] ?? [] as $set => $mode) {
            if (!$sets->registered((string) $set)) {
                throw new PaintingException("Shader set [{$set}] is named in config.painting.shaders, and no package registered it.");
            }

            if (!in_array($mode, ['whole', 'lazily'], true)) {
                throw new PaintingException("Shader set [{$set}] is to be loaded [{$mode}] in config.painting.shaders: it can be loaded 'whole' or 'lazily'.");
            }
        }
    }
}
