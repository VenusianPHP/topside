<?php

namespace Venusian\Topside\Tests\Fixtures\Painting\Shading;

use Surface\Contracts\Painting\Shading\Shader;
use Surface\Contracts\Painting\Shading\ShaderSet;
use Surface\Contracts\Painting\Shading\ShaderRole;
use Surface\Contracts\Painting\Shading\ShaderStage;
use Surface\Contracts\Painting\Shading\ShaderSource;

/**
 * Shader sets as a package ships them, in the test painter's own language, so nothing is compiled
 * on the way. The code is a name, since nothing reads it.
 */
final class TestShaderSets
{
    /**
     * A shader for each role, and one with no role named 'glow'.
     */
    public static function everyRole(string $name = 'roles'): ShaderSet
    {
        $shaders = array_map(fn (ShaderRole $role) => self::shader($role->value, $role), ShaderRole::cases());

        return new ShaderSet($name, ...[...$shaders, self::shader('glow')]);
    }

    /**
     * @param list<ShaderRole> $roles
     */
    public static function only(string $name, array $roles, string $mark = ''): ShaderSet
    {
        return new ShaderSet($name, ...array_map(fn (ShaderRole $role) => self::shader($role->value, $role, $mark), $roles));
    }

    public static function shader(string $name, ?ShaderRole $role = null, string $mark = ''): Shader
    {
        return new Shader($name, $role, [
            new ShaderSource('test-language', ShaderStage::VERTEX, "vertex:{$name}{$mark}"),
            new ShaderSource('test-language', ShaderStage::FRAGMENT, "fragment:{$name}{$mark}"),
        ]);
    }
}
