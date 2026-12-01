<?php

declare(strict_types=1);

use Surface\Contracts\Graphics\GraphicsException;
use Surface\Contracts\Graphics\Painter;
use Surface\Contracts\NutsAndBolts\Paint;
use Surface\NutsAndBolts\Color;
use Surface\NutsAndBolts\Stroke;
use Venusian\Topside\Tests\Fakes\Graphics\ForeignGradient;
use Venusian\Topside\Tests\Fakes\Graphics\ForeignMatrix;
use Venusian\Topside\Tests\Fakes\Graphics\ForeignSolid;
use Venusian\Topside\Tests\Fakes\Graphics\ForeignStroke;
use Venusian\Topside\Tests\Fakes\Graphics\LogPictureReader;
use Venusian\Topside\Tests\Fakes\Graphics\ProgramReader;

it('asks an operand it did not make each question once, when the call is recorded, and never again', function (string $driver): void {
    $matrix = new ForeignMatrix([1.0, 0.0, 0.0, 1.0, 0.0, 0.0]);
    $solid = new ForeignSolid();
    $gradient = new ForeignGradient();
    $stroke = new ForeignStroke();

    $picture = recorder($driver)->record(fn (Painter $painter) => $painter->transform($matrix)->fill(triangle($painter), $solid)->stroke(triangle($painter), $gradient, $stroke));
    $once = [$matrix->asked, $solid->asked, $gradient->asked];

    expect($once)->toBe([
        ['toArray' => 1],
        ['components' => 1],
        ['kind' => 1, 'geometry' => 1, 'stops' => 1, 'spread' => 1],
    ])->and(array_diff_key($stroke->asked, ['reach' => 0]))->toBe(['width' => 1, 'cap' => 1, 'join' => 1, 'miterLimit' => 1, 'dashes' => 1, 'dashOffset' => 1]);

    $asked = $stroke->asked;
    $picture->replay(new ProgramReader());
    $picture->bounds();
    $picture->replay(new ProgramReader());

    expect([$matrix->asked, $solid->asked, $gradient->asked])->toBe($once)
        ->and($stroke->asked)->toBe($asked);
})->with('recorders');

it('hands a reader its own operands, not the ones it did not make', function (string $driver): void {
    $solid = new ForeignSolid();
    $picture = recorder($driver)->record(fn (Painter $painter) => $painter->fill(triangle($painter), $solid)->stroke(triangle($painter), new ForeignGradient(), new ForeignStroke())->transform(new ForeignMatrix([1.0, 0.0, 0.0, 1.0, 0.0, 0.0])));
    $reader = new LogPictureReader();
    $picture->replay($reader);

    expect($reader->log[0][2])->not->toBe($solid)
        ->and($reader->log[1][2])->not->toBeInstanceOf(ForeignGradient::class)
        ->and($reader->log[1][3])->not->toBeInstanceOf(ForeignStroke::class)
        ->and($reader->log[2][1])->not->toBeInstanceOf(ForeignMatrix::class);
})->with('recorders');

it('keeps what an operand it did not make answered, whatever the operand does next', function (string $driver): void {
    $matrix = new ForeignMatrix([1.0, 0.0, 0.0, 1.0, 5.0, 0.0]);
    $solid = new ForeignSolid();
    $stroke = new ForeignStroke();
    $picture = recorder($driver)->record(fn (Painter $painter) => $painter->transform($matrix)->stroke(triangle($painter), $solid, $stroke));
    $before = new ProgramReader();
    $picture->replay($before);
    $box = $picture->bounds();

    $matrix->components = [9.0, 0.0, 0.0, 9.0, 0.0, 0.0];
    $solid->colour = [0.0, 0.0, 0.0, 0.0];
    $stroke->width = 90.0;
    $after = new ProgramReader();
    $picture->replay($after);

    expect($after->log)->toBe($before->log)
        ->and($picture->bounds())->toBe($box)->toBe([2.0, -3.0, 16.0, 16.0]);
})->with('recorders');

it('takes a matrix it did not make as a group\'s transform', function (string $driver): void {
    $matrix = new ForeignMatrix([2.0, 0.0, 0.0, 2.0, 0.0, 0.0]);
    $recorder = recorder($driver);
    $group = $recorder->group()->setTransform($matrix)->add(trianglePicture($recorder));
    $list = $recorder->list($group);

    expect($matrix->asked)->toBe(['toArray' => 1])
        ->and($group->transform()->toArray())->toBe([2.0, 0.0, 0.0, 2.0, 0.0, 0.0])
        ->and($list->changed())->toBe([[0.0, 0.0, 20.0, 20.0]]);

    $matrix->components = [1.0, 0.0, 0.0, 1.0, 0.0, 0.0];

    expect($list->changed())->toBe([]);
})->with('recorders');

it('keeps its revision when a matrix it did not make says what the group already holds', function (string $driver): void {
    $group = recorder($driver)->group()->setTransform(new ForeignMatrix([2.0, 0.0, 0.0, 2.0, 0.0, 0.0]));
    $before = $group->revision();

    $group->setTransform(Surface\NutsAndBolts\Affine::scaling(2.0, 2.0));

    expect($group->revision())->toBe($before);
})->with('recorders');

it('refuses a paint that is neither solid nor a gradient, and a gradient of a kind it does not know', function (string $driver): void {
    $recorder = recorder($driver);
    $bare = new class implements Paint {};

    expect(fn () => $recorder->record(fn (Painter $painter) => $painter->fill(triangle($painter), $bare)))
        ->toThrow(GraphicsException::class, 'A paint is a SolidPaint or a GradientPaint, got '.$bare::class.'.')
        ->and(fn () => $recorder->record(fn (Painter $painter) => $painter->fill(triangle($painter), new ForeignGradient('conic'))))
        ->toThrow(GraphicsException::class, "A gradient's kind is 'linear' or 'radial', got 'conic'.");
})->with('recorders');

it('takes a linear gradient it did not make', function (string $driver): void {
    $picture = recorder($driver)->record(fn (Painter $painter) => $painter->fill(triangle($painter), new ForeignGradient('linear', [0.0, 0.0, 4.0, 4.0])));
    $reader = new ProgramReader();
    $picture->replay($reader);

    expect($reader->log[0][3][0])->toBe('linear')
        ->and($reader->log[0][3][1])->toBe([0.0, 0.0, 4.0, 4.0]);
})->with('recorders');

it('hands a reader one operand for one of topside\'s values, in every call and every picture', function (string $driver): void {
    $recorder = recorder($driver);
    $colour = new Color(1.0, 0.0, 0.0);
    $stroke = new Stroke(2.0);
    $draw = fn (Painter $painter) => $painter->stroke(triangle($painter), $colour, $stroke)->stroke(triangle($painter, 5.0), $colour, $stroke);
    $reader = new LogPictureReader();
    $recorder->record($draw)->replay($reader);
    $recorder->record($draw)->replay($reader);

    foreach ([1, 2, 3] as $call) {
        expect($reader->log[$call][2])->toBe($reader->log[0][2])
            ->and($reader->log[$call][3])->toBe($reader->log[0][3]);
    }
})->with('recorders');

it('keeps the operands topside made as the very objects they are, in the driver whose operands they are', function (string $driver): void {
    $colour = new Color(1.0, 0.0, 0.0);
    $stroke = new Stroke(2.0);
    $picture = recorder($driver)->record(fn (Painter $painter) => $painter->stroke(triangle($painter), $colour, $stroke));
    $reader = new LogPictureReader();
    $picture->replay($reader);

    expect($reader->log[0][2])->toBe($colour)
        ->and($reader->log[0][3])->toBe($stroke);
})->with(['php']);
