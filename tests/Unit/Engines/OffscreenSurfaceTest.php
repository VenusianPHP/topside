<?php

declare(strict_types=1);

use Surface\Engines\PixelMemory;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Engines\OffscreenSurface;
use Surface\Contracts\Engines\EngineException;
use Venusian\Topside\Tests\Fakes\Engines\FakeEngine;

it('has a size and a scale and lends nothing', function (): void {
    $surface = new OffscreenSurface(64, 32, 2.0);

    expect($surface->size())->toBe([64, 32])
        ->and($surface->scale())->toBe(2.0)
        ->and($surface->lends())->toBe([]);
});

it('answers the formats it is given, most wanted first', function (): void {
    $formats = [FormatSpec::rgba8Premultiplied(), FormatSpec::bgra8Premultiplied()];

    expect((new OffscreenSurface(64, 32, 1.0, $formats))->formats())->toBe($formats);
});

it('answers no formats when it is given none', function (): void {
    expect((new OffscreenSurface(64, 32))->formats())->toBe([]);
});

it('refuses to lend its place in any form', function (): void {
    expect(fn () => (new OffscreenSurface(1, 1))->lend(PixelMemory::class))
        ->toThrow(EngineException::class, 'This surface does not lend its place as '.PixelMemory::class.'. It lends: nothing.');
});

it('gives an engine its size, for a frame drawn into a place of its own', function (): void {
    expect((new FakeEngine())->frame(new OffscreenSurface(64, 32))->size())->toBe([64, 32]);
});
