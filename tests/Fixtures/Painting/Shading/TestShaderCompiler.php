<?php

namespace Venusian\Topside\Tests\Fixtures\Painting\Shading;

use Surface\Contracts\Painting\Shading\ShaderSource;
use Surface\Contracts\Painting\Shading\ShaderCompiler;
use Surface\Contracts\Painting\Shading\ShaderConversion;

/**
 * A shader compiler that calls no library: it answers the code it was handed with the language it
 * was asked for written in front, and keeps what it was asked. A language named in $refuses is
 * refused.
 */
class TestShaderCompiler implements ShaderCompiler
{
    /** @var list<array{source: ShaderSource, to: string}> */
    public array $compiled = [];

    public bool $released = false;

    /** @var list<string> */
    public array $refuses = [];

    /** @var list<ShaderConversion> */
    private array $conversions;

    private ?string $refusal = null;

    public function __construct(ShaderConversion ...$conversions)
    {
        $this->conversions = array_values($conversions);
    }

    public function conversions(): array
    {
        return $this->conversions;
    }

    public function compile(ShaderSource $source, string $to): ?ShaderSource
    {
        $this->compiled[] = ['source' => $source, 'to' => $to];
        $refused = in_array($to, $this->refuses, true);
        $this->refusal = $refused ? "line 1: no {$to} for you" : null;

        return $refused ? null : new ShaderSource($to, $source->stage, "{$to}({$source->code})", $source->entry);
    }

    public function refusal(): ?string
    {
        return $this->refusal;
    }

    public function release(): void
    {
        $this->released = true;
    }
}
