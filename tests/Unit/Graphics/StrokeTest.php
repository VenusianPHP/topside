<?php

declare(strict_types=1);

use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\NutsAndBolts\StrokeCap;
use Surface\Contracts\NutsAndBolts\StrokeJoin;
use Surface\NutsAndBolts\Stroke;

it('has SVG defaults', function (): void {
    $stroke = new Stroke();

    expect($stroke->width)->toBe(1.0)
        ->and($stroke->cap)->toBe(StrokeCap::BUTT)
        ->and($stroke->join)->toBe(StrokeJoin::MITER)
        ->and($stroke->miterLimit)->toBe(4.0)
        ->and($stroke->dashes)->toBe([])
        ->and($stroke->dashOffset)->toBe(0.0);
});

it('keeps what it is given', function (): void {
    $stroke = new Stroke(3.5, StrokeCap::SQUARE, StrokeJoin::BEVEL, 2.0, [4, 2.5], 1.5);

    expect($stroke->width)->toBe(3.5)
        ->and($stroke->cap)->toBe(StrokeCap::SQUARE)
        ->and($stroke->join)->toBe(StrokeJoin::BEVEL)
        ->and($stroke->miterLimit)->toBe(2.0)
        ->and($stroke->dashes)->toBe([4.0, 2.5])
        ->and($stroke->dashOffset)->toBe(1.5);
});

it('accepts a hairline and a limit of 1', function (): void {
    expect((new Stroke(0.0, miterLimit: 1.0))->width)->toBe(0.0);
});

it('refuses a width that is negative or not finite, naming it', function (float $width, string $named): void {
    expect(fn () => new Stroke($width))->toThrow(InvalidArgumentException::class, "A stroke width is a finite number, 0 or more, got {$named}.");
})->with([[-1.0, '-1.0'], [NAN, 'NAN'], [INF, 'INF']]);

it('refuses a miter limit below 1 or not finite, naming it', function (float $limit, string $named): void {
    expect(fn () => new Stroke(miterLimit: $limit))->toThrow(InvalidArgumentException::class, "A miter limit is a finite number, 1 or more, got {$named}.");
})->with([[0.5, '0.5'], [-2.0, '-2.0'], [NAN, 'NAN']]);

it('refuses a dash that is negative or not finite, naming it', function (float $dash, string $named): void {
    expect(fn () => new Stroke(dashes: [4.0, $dash]))->toThrow(InvalidArgumentException::class, "A dash is a finite number, 0 or more, got {$named}.");
})->with([[-0.5, '-0.5'], [INF, 'INF'], [NAN, 'NAN']]);

it('refuses a dash offset that is not finite', function (): void {
    expect(fn () => new Stroke(dashOffset: INF))->toThrow(InvalidArgumentException::class, 'A dash offset is a finite number, got INF.');
});

it('says how far past an outline it may draw', function (Stroke $stroke, float $reach): void {
    expect($stroke->reach())->toBe($reach);
})->with([
    'half the width' => [new Stroke(4.0, join: StrokeJoin::BEVEL), 2.0],
    'times the miter limit' => [new Stroke(4.0, miterLimit: 3.0), 6.0],
    'times the square root of 2 for a square cap' => [new Stroke(4.0, StrokeCap::SQUARE, StrokeJoin::ROUND), 2.0 * M_SQRT2],
    'the longer of the two' => [new Stroke(2.0, StrokeCap::SQUARE, StrokeJoin::MITER, 1.0), M_SQRT2],
    'nothing for a hairline' => [new Stroke(0.0), 0.0],
]);

it('refuses a width and a miter limit that reach past a finite number', function (): void {
    expect(fn () => new Stroke(1.0e200, miterLimit: 1.0e200))
        ->toThrow(InvalidArgumentException::class, 'A stroke reaches a finite distance past its outline: width 1.0E+200 with miter limit 1.0E+200 does not.')
        ->and((new Stroke(1.0e200, join: StrokeJoin::BEVEL, miterLimit: 1.0e200))->reach())->toBe(5.0e199);
});

it('names its enums as SVG does', function (): void {
    expect(FillRule::cases())->toBe([FillRule::NON_ZERO, FillRule::EVEN_ODD])
        ->and(StrokeCap::cases())->toBe([StrokeCap::BUTT, StrokeCap::ROUND, StrokeCap::SQUARE])
        ->and(StrokeJoin::cases())->toBe([StrokeJoin::MITER, StrokeJoin::ROUND, StrokeJoin::BEVEL])
        ->and(FillRule::EVEN_ODD->value)->toBe('evenodd');
});
