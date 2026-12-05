<?php

declare(strict_types=1);

use Surface\Contracts\Typography\FontSlant;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\BreakValues;
use Surface\NutsAndBolts\FaceMetrics;
use Surface\NutsAndBolts\FontRequest;
use Surface\NutsAndBolts\FontSource;
use Surface\Typography\Font;
use Surface\Typography\TypesetLine;
use Surface\Typography\TypesetText;
use Venusian\Topside\Tests\Fakes\Typography\FakeTypesetter;

/*
| The values of the typography component: what each holds, its key, and what it refuses.
*/

it('keys a source by its file and face, and its coordinates sorted by tag', function (): void {
    expect((new FontSource('/fonts/a.otf'))->key())->toBe('/fonts/a.otf#0')
        ->and((new FontSource('/fonts/a.ttc', 2, ['wght' => 700, 'wdth' => 87.5]))->key())->toBe('/fonts/a.ttc#2@wdth=87.5,wght=700')
        ->and((new FontSource('/fonts/a.ttc', 2, ['wght' => 700, 'wdth' => 87.5]))->variations)->toBe(['wdth' => 87.5, 'wght' => 700.0]);
});

it('refuses a source with no file, a negative face, a tag that is not four characters, or a value that is not finite', function (): void {
    expect(fn () => new FontSource(''))->toThrow(TypographyException::class, 'A font source names a file.')
        ->and(fn () => new FontSource('/a.otf', -1))->toThrow(TypographyException::class, "A font source's face index is 0 or more, got -1.")
        ->and(fn () => new FontSource('/a.otf', 0, ['wgh' => 1]))->toThrow(TypographyException::class, "A variation axis is a four-character OpenType tag, got 'wgh'.")
        ->and(fn () => new FontSource('/a.otf', 0, ['wght' => INF]))->toThrow(TypographyException::class, "The variation 'wght' is a finite number.");
});

it('keys a request by its families, weight and slant', function (): void {
    expect((new FontRequest(['Sans', 'Han'], 700, FontSlant::ITALIC))->key())->toBe('sans,han|700|italic')
        ->and((new FontRequest(['Sans']))->key())->toBe('sans|400|upright');
});

it('refuses a request with no family, an empty family, or a weight outside 1 to 1000', function (): void {
    expect(fn () => new FontRequest([]))->toThrow(TypographyException::class, 'A font request names at least one family, as a list.')
        ->and(fn () => new FontRequest(['Sans', ' ']))->toThrow(TypographyException::class, "A font request's families are strings that are not empty and have no NUL byte.")
        ->and(fn () => new FontRequest(["Sans\0Serif"]))->toThrow(TypographyException::class, "A font request's families are strings that are not empty and have no NUL byte.")
        ->and(fn () => new FontRequest(['Sans'], 0))->toThrow(TypographyException::class, 'A font weight is 1 to 1000, got 0.')
        ->and(fn () => new FontRequest(['Sans'], 1001))->toThrow(TypographyException::class, 'A font weight is 1 to 1000, got 1001.');
});

it('gives a font at another size, and refuses a size that is not finite and above 0', function (): void {
    $font = new Font(new FontRequest(['Sans']), 12.0, new FontSource('/fonts/a.otf'));

    expect($font->at(24.0)->size)->toBe(24.0)
        ->and($font->at(24.0)->source)->toBe($font->source)
        ->and($font->key())->toBe('sans|400|upright|12|/fonts/a.otf#0')
        ->and(fn () => new Font(new FontRequest(['Sans']), 0.0))->toThrow(TypographyException::class, "A font's size is a finite number above 0, got 0.")
        ->and(fn () => $font->at(NAN))->toThrow(TypographyException::class);
});

it('refuses face metrics that are not finite', function (): void {
    expect((new FaceMetrics(12.0, 3.0, 1.0))->descent)->toBe(3.0)
        ->and(fn () => new FaceMetrics(INF, 3.0, 1.0))->toThrow(TypographyException::class, "A face's ascent is finite, got INF.");
});

it('holds break byte values and refuses bytes outside 0 to 255 or equal values', function (): void {
    $values = new BreakValues(1, 2);

    expect([$values->may, $values->must])->toBe([1, 2])
        ->and(fn () => new BreakValues(-1, 2))->toThrow(TypographyException::class, 'A break byte value is 0 to 255, got -1.')
        ->and(fn () => new BreakValues(1, 256))->toThrow(TypographyException::class, 'A break byte value is 0 to 255, got 256.')
        ->and(fn () => new BreakValues(2, 2))->toThrow(TypographyException::class, "A line breaker's may and must values differ, both got 2.");
});

it('gives a typeset text\'s runs line by line', function (): void {
    $typesetter = new FakeTypesetter();
    [$a, $b, $c] = [$typesetter->run(), $typesetter->run(), $typesetter->run()];
    $text = new TypesetText([
        new TypesetLine(0.0, 12.8, 16.0, 0.0, 40.0, [$a, $b]),
        new TypesetLine(16.0, 28.8, 16.0, 0.0, 20.0, []),
        new TypesetLine(32.0, 44.8, 16.0, 0.0, 30.0, [$c]),
    ], 40.0, 48.0);

    expect($text->runs())->toBe([$a, $b, $c])
        ->and((new TypesetText([], 0.0, 0.0))->runs())->toBe([]);
});
