<?php

namespace Surface\Painting\Shading;

use Surface\Contracts\Painting\Shading\ShaderSet;

/**
 * The shader sets by name. Topside holds none of its own: a package that ships shaders registers
 * its set, and config.painting.shaders names the ones the application's painters are given.
 */
class ShaderSetRepository
{
    /** @var array<string, ShaderSet> */
    private array $sets = [];

    public function register(ShaderSet $set): static
    {
        $this->sets[$set->name] = $set;

        return $this;
    }

    public function set(string $name): ?ShaderSet
    {
        return $this->sets[$name] ?? null;
    }

    public function registered(string $name): bool
    {
        return isset($this->sets[$name]);
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->sets);
    }
}
