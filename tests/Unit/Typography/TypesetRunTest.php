<?php

declare(strict_types=1);

use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\Typography\MaskDepth;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FontSource;
use Surface\NutsAndBolts\GlyphMemory;
use Surface\NutsAndBolts\PathMemory;
use Surface\NutsAndBolts\TypesetRun;
use Venusian\Topside\Tests\Fakes\Typography\BlankFace;
use Venusian\Topside\Tests\Fakes\Typography\FakeTypesetter;

/*
| A typeset run answers its box, outline and mask from the typesetter that placed it, and asks it once for what it
| holds.
*/

it('gives its face, size and memory, its face\'s source and its memory\'s count', function (): void {
    $source = new FontSource('/fonts/a.otf', 1);
    $typesetter = new FakeTypesetter();
    $face = new BlankFace($source);
    $memory = new GlyphMemory(0, 0, 7, $typesetter);
    $run = new TypesetRun($face, 12.0, $memory, $typesetter);

    expect($run->face())->toBe($face)
        ->and($run->size())->toBe(12.0)
        ->and($run->memory())->toBe($memory)
        ->and($run->source())->toBe($source)
        ->and($run->count())->toBe(7);
});

it('refuses a size that is not finite and above 0', function (float $size): void {
    $typesetter = new FakeTypesetter();

    expect(fn () => $typesetter->run(new BlankFace(), $size))->toThrow(TypographyException::class);
})->with([0.0, -1.0, INF, NAN]);

it('asks the typesetter for its ink box once', function (): void {
    $typesetter = new FakeTypesetter(ink: [1.0, -9.0, 30.0, 3.0]);
    $run = $typesetter->run();

    expect($run->box())->toBe([1.0, -9.0, 30.0, 3.0])
        ->and($run->box())->toBe([1.0, -9.0, 30.0, 3.0])
        ->and($typesetter->asked)->toBe(['ink' => 1]);
});

it('holds its outline for each fill rule once asked', function (): void {
    $outline = new PathMemory(0, 0, 0, 0, new stdClass());
    $typesetter = new FakeTypesetter(outline: $outline);
    $run = $typesetter->run();

    expect($run->outline(FillRule::NON_ZERO))->toBe($outline)
        ->and($run->outline(FillRule::NON_ZERO))->toBe($outline)
        ->and($run->outline(FillRule::EVEN_ODD))->toBe($outline)
        ->and($typesetter->asked)->toBe(['outline nonzero' => 1, 'outline evenodd' => 1]);
});

it('has no outline for a face with no outlines, and asks nothing', function (): void {
    $typesetter = new FakeTypesetter(outline: new PathMemory(0, 0, 0, 0, new stdClass()));
    $run = $typesetter->run(new BlankFace(outlines: false));

    expect($run->outline(FillRule::NON_ZERO))->toBeNull()
        ->and($typesetter->asked)->toBe([]);
});

it('asks the typesetter for a mask at each request, in the depth asked', function (): void {
    $typesetter = new FakeTypesetter(ink: [0.0, -10.0, 8.0, 2.0]);
    $run = $typesetter->run();

    expect($run->mask(2.0, MaskDepth::FOUR_BYTES)->depth)->toBe(MaskDepth::FOUR_BYTES)
        ->and($run->mask(2.0, MaskDepth::ONE_BYTE)->depth)->toBe(MaskDepth::ONE_BYTE)
        ->and($typesetter->asked)->toBe(['ink' => 1, 'mask' => 2]);
});

it('has no mask when no glyph has ink', function (): void {
    $typesetter = new FakeTypesetter();

    expect($typesetter->run()->mask(1.0, MaskDepth::ONE_BYTE))->toBeNull()
        ->and($typesetter->asked)->toBe(['ink' => 1]);
});

it('refuses a mask at a scale that is not finite and above 0', function (float $scale): void {
    $typesetter = new FakeTypesetter(ink: [0.0, 0.0, 1.0, 1.0]);

    expect(fn () => $typesetter->run()->mask($scale, MaskDepth::ONE_BYTE))
        ->toThrow(TypographyException::class, "A mask's scale is a finite number above 0");
})->with([0.0, -2.0, INF]);
