<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * A library that turns a shader source in one language into the same stage in another. Its package
 * adds it to the ShaderCompilerManager.
 */
interface ShaderCompiler
{
    /**
     * What the library compiles in one go. The answer does not change.
     *
     * @return list<ShaderConversion>
     */
    public function conversions(): array;

    /**
     * The source's stage in $to, or null when the library refused it.
     */
    public function compile(ShaderSource $source, string $to): ?ShaderSource;

    /**
     * What the library said about the last source it refused, or null when it said nothing.
     */
    public function refusal(): ?string;

    /**
     * Lets the library go.
     */
    public function release(): void;
}
