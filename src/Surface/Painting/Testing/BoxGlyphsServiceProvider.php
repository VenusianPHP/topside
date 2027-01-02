<?php

namespace Surface\Painting\Testing;

use Surface\Fonts\FontsServiceProvider;
use Surface\Fonts\TextSettingManager;
use Voyager\NutsAndBolts\ServiceProvider;

/**
 * Adds BoxGlyphs as the text setting driver "boxes", in an application and on its painting side alike. An
 * application that checks a painter with it names it in config.painting.text.
 */
class BoxGlyphsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(FontsServiceProvider::class);
        $this->app->make(TextSettingManager::class)->extend('boxes', static fn () => new BoxGlyphs());
    }
}
