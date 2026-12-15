<?php

namespace Surface\Input;

use ReflectionException;
use Voyager\Contracts\Core\FrameworkCore;
use Voyager\NutsAndBolts\ServiceProvider;

class InputServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->registerSingletons();
    }

    /**
     * @throws ReflectionException
     */
    protected function registerSingletons(): void
    {
        Input::make($this->app);

        $this->app->registerSingleton(
            InputManager::class,
            fn(FrameworkCore $app) => new InputManager($app),
        );
    }
}
