<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * One stage of a shader, written in one shading language or compiled to one.
 */
final readonly class ShaderSource
{
    /**
     * @param string $language the name the painters and compilers that read it know it by
     * @param string $code its text, or its bytes where the language is a binary one
     * @param string $entry the function the stage starts in
     * @param array<int, string> $bindings the name of the block or sampler at each binding, for a
     *        language that has no binding numbers of its own, where a painter binds by name; empty
     *        for a language that carries its numbers
     * @param list<int> $group how many times a COMPUTE stage runs in each group, along x, y and z,
     *        for a language whose text does not say; empty where it does, and for the other stages
     */
    public function __construct(
        public string $language,
        public ShaderStage $stage,
        public string $code,
        public string $entry = 'main',
        public array $bindings = [],
        public array $group = [],
    ) {}
}
