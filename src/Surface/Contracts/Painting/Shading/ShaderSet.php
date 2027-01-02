<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * The shaders one owner ships, by name. A painter that takes shaders is handed a set.
 */
final readonly class ShaderSet
{
    /** @var array<string, Shader> */
    private array $shaders;

    public function __construct(
        public string $name,
        Shader ...$shaders,
    ) {
        $by_name = [];

        foreach ($shaders as $shader) {
            $by_name[$shader->name] = $shader;
        }

        $this->shaders = $by_name;
    }

    public function shader(string $name): ?Shader
    {
        return $this->shaders[$name] ?? null;
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->shaders);
    }

    /**
     * The set's shader for glyphs written in an encoding: the last one that reads it.
     */
    public function reading(string $encoding): ?Shader
    {
        $results = null;

        foreach ($this->shaders as $shader) {
            if ($shader->reads === $encoding) {
                $results = $shader;
            }
        }

        return $results;
    }

    /**
     * The set's shader for a drawing job: the last one that names the role.
     */
    public function filling(ShaderRole $role): ?Shader
    {
        $results = null;

        foreach ($this->shaders as $shader) {
            if ($shader->role === $role) {
                $results = $shader;
            }
        }

        return $results;
    }
}
