<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * A shader as its owner ships it: a portable source for each stage, which is compiled for whichever
 * language a painter reads, and any source its owner wrote by hand for one language, which is used
 * in place of the compiled one.
 */
final readonly class Shader
{
    /** @var array<string, ShaderSource> by stage */
    private array $portable;

    /** @var array<string, array<string, ShaderSource>> by language, then stage */
    private array $written;

    /**
     * @param ShaderRole|null $role the drawing job it fills, or null when its owner draws with it
     * @param list<ShaderSource> $portable at most one source for each stage
     * @param list<ShaderSource> $written at most one source for each stage of each language
     * @param string|null $reads for a shader that draws glyphs: the encoding their shapes are written in, by
     *        the name ShapedGlyphs gives it
     */
    public function __construct(
        public string $name,
        public ?ShaderRole $role = null,
        array $portable = [],
        array $written = [],
        public ?string $reads = null,
    ) {
        $by_stage = [];
        $by_language = [];

        foreach ($portable as $source) {
            $by_stage[$source->stage->value] = $source;
        }

        foreach ($written as $source) {
            $by_language[$source->language][$source->stage->value] = $source;
        }

        $this->portable = $by_stage;
        $this->written = $by_language;
    }

    /**
     * Whether it is run for its numbers and drawn with by nothing: it has a source for COMPUTE.
     */
    public function computes(): bool
    {
        return isset($this->portable[ShaderStage::COMPUTE->value])
            || array_any($this->written, fn (array $stages) => isset($stages[ShaderStage::COMPUTE->value]));
    }

    public function portable(ShaderStage $stage): ?ShaderSource
    {
        return $this->portable[$stage->value] ?? null;
    }

    public function written(string $language, ShaderStage $stage): ?ShaderSource
    {
        return $this->written[$language][$stage->value] ?? null;
    }
}
