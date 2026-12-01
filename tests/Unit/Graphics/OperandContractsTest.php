<?php

declare(strict_types=1);

use Surface\Contracts\NutsAndBolts\GradientPaint;
use Surface\Contracts\NutsAndBolts\GradientSpread;
use Surface\Contracts\NutsAndBolts\Matrix;
use Surface\Contracts\NutsAndBolts\Paint;
use Surface\Contracts\NutsAndBolts\Outline;
use Surface\Contracts\NutsAndBolts\SolidPaint;
use Surface\Contracts\NutsAndBolts\StrokeCap;
use Surface\Contracts\NutsAndBolts\StrokeJoin;
use Surface\Contracts\NutsAndBolts\StrokeStyle;
use Surface\NutsAndBolts\Affine;
use Surface\NutsAndBolts\Color;
use Surface\NutsAndBolts\LinearGradient;
use Surface\NutsAndBolts\Path;
use Surface\NutsAndBolts\RadialGradient;
use Surface\NutsAndBolts\Stroke;

it('has a matrix in Affine and a stroke style in Stroke, and no outline in Path', function (): void {
    expect(new Path())->not->toBeInstanceOf(Outline::class)
        ->and(Affine::identity())->toBeInstanceOf(Matrix::class)
        ->and(new Stroke())->toBeInstanceOf(StrokeStyle::class);
});

it('answers every question of a stroke style', function (): void {
    $stroke = new Stroke(3.0, StrokeCap::ROUND, StrokeJoin::BEVEL, 2.0, [4, 2], 1.0);

    expect([$stroke->width(), $stroke->cap(), $stroke->join(), $stroke->miterLimit(), $stroke->dashes(), $stroke->dashOffset(), $stroke->reach()])
        ->toBe([3.0, StrokeCap::ROUND, StrokeJoin::BEVEL, 2.0, [4.0, 2.0], 1.0, 1.5]);
});

it('answers a colour\'s components, and stays the value it was', function (): void {
    $colour = Color::rgba(255, 0, 51, 0.5);

    expect($colour)->toBeInstanceOf(SolidPaint::class)->toBeInstanceOf(Paint::class)
        ->and($colour->components())->toBe([1.0, 0.0, 0.2, 0.5])
        ->and([$colour->red, $colour->green, $colour->blue, $colour->alpha])->toBe([1.0, 0.0, 0.2, 0.5])
        ->and($colour->toHex())->toBe('#ff003380');
});

it('answers every question of a gradient', function (): void {
    $stops = [[0, new Color(1.0, 0.0, 0.0)], [1.0, new Color(0.0, 1.0, 0.0, 0.5)]];
    $answers = [[0.0, 1.0, 0.0, 0.0, 1.0], [1.0, 0.0, 1.0, 0.0, 0.5]];
    $linear = new LinearGradient(1.0, 2.0, 3.0, 4.0, $stops);
    $radial = new RadialGradient(5.0, 6.0, 7.0, $stops, GradientSpread::REFLECT);

    expect($linear)->toBeInstanceOf(GradientPaint::class)->toBeInstanceOf(Paint::class)
        ->and([$linear->kind(), $linear->geometry(), $linear->stops(), $linear->spread()])->toBe(['linear', [1.0, 2.0, 3.0, 4.0], $answers, GradientSpread::PAD])
        ->and([$radial->kind(), $radial->geometry(), $radial->stops(), $radial->spread()])->toBe(['radial', [5.0, 6.0, 7.0], $answers, GradientSpread::REFLECT])
        ->and($linear->stops)->toBe($stops);
});
