<?php

namespace Surface\Painting\Testing;

use Surface\Contracts\Painting\Shading\Shader;
use Surface\Contracts\Painting\Shading\ShaderSet;
use Surface\Contracts\Painting\Shading\ShaderRole;
use Surface\Contracts\Painting\Shading\ShaderStage;
use Surface\Contracts\Painting\Shading\ShaderSource;

/**
 * A plain shader for each role, for a shader painter's package to check the painting scenes with.
 * It is test equipment: no provider registers it, and no application is handed it.
 *
 * The sources in Shaders/ are written for the PaintBlock and the two inputs every role is given.
 * The test that asks for the set says what its compilers call the language they are written in.
 */
final class RoleShaders
{
    /**
     * @param string $language the name the caller's compilers and painter know the sources' language by
     */
    public static function set(string $language, string $name = 'testing-roles'): ShaderSet
    {
        $vertex = new ShaderSource($language, ShaderStage::VERTEX, self::source('role.vert'));

        return new ShaderSet($name, ...array_map(
            fn (ShaderRole $role) => new Shader($role->value, $role, [
                $vertex,
                new ShaderSource($language, ShaderStage::FRAGMENT, self::source("{$role->value}.frag")),
            ]),
            ShaderRole::cases(),
        ));
    }

    private static function source(string $file): string
    {
        return (string) file_get_contents(__DIR__."/Shaders/{$file}");
    }
}
