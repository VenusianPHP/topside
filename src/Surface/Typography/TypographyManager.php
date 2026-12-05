<?php

namespace Surface\Typography;

use ReflectionClass;
use ReflectionMethod;
use Surface\Contracts\Typography\TypographyException;
use Voyager\NutsAndBolts\Manager;

/**
 * What every manager of the typography component does the same way: it gives the driver its config key names, and
 * refuses a name no package registered, listing the names that are.
 */
abstract class TypographyManager extends Manager
{
    /** What the manager's drivers do, as a refusal names it: 'catalog', 'shaper'. */
    abstract protected function role(): string;

    /** The config key that names the driver it gives. */
    abstract protected function key(): string;

    /** @throws TypographyException When the config names no driver. */
    public function getDefaultDriver(): string
    {
        return config($this->key()) ?? throw TypographyException::noDriverNamed($this->role(), $this->key(), $this->registered());
    }

    /**
     * The names it can give: those packages registered with extend(), and those it makes itself.
     *
     * @return list<string>
     */
    public function registered(): array
    {
        $names = array_keys($this->customCreators);
        foreach ((new ReflectionClass($this))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if (preg_match('/^create(\w+)Driver$/', $method->getName(), $match) === 1) {
                $names[] = strtolower($match[1]);
            }
        }

        return array_values(array_unique($names));
    }

    /** @throws TypographyException When no package registered the name. */
    protected function createDriver(string $driver): mixed
    {
        if (! in_array($driver, $this->registered(), true)) {
            throw TypographyException::notRegistered($this->role(), $driver, $this->registered());
        }

        return parent::createDriver($driver);
    }
}
