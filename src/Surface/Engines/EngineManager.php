<?php

namespace Surface\Engines;

use ReflectionException;
use Voyager\NutsAndBolts\Manager;
use Surface\Contracts\Engines\EngineException;

class EngineManager extends Manager
{
    /**
     * @throws ReflectionException
     */
    public function getDefaultDriver(): string
    {
        return config('engines.default') ?? throw EngineException::noEngineNamed(array_keys($this->customCreators));
    }
}