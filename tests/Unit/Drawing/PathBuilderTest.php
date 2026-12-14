<?php

use Surface\Drawing\PathBuilder;
use Surface\Contracts\Drawing\Commands\PathVerb;

it('starts a path with lineTo when there is no current point', function() {
    $path = (new PathBuilder())
        ->lineTo(10.0, 20.0)
        ->lineTo(30.0, 40.0)
        ->path();

    expect($path->verbs)->toBe([PathVerb::MOVE->value, PathVerb::LINE->value])
        ->and($path->points)->toBe([10.0, 20.0, 30.0, 40.0]);
});

it('elevates quadTo into an equivalent cubicTo', function() {
    $path = (new PathBuilder())
        ->moveTo(0.0, 0.0)
        ->quadTo(30.0, 60.0, 60.0, 0.0)
        ->path();

    expect($path->verbs)->toBe([PathVerb::MOVE->value, PathVerb::CUBIC->value])
        ->and($path->points)->toBe([
            0.0, 0.0,
            20.0, 40.0,
            40.0, 40.0,
            60.0, 0.0,
        ]);
});

it('builds a rectangle with move, three lines, and close', function() {
    $path = (new PathBuilder())
        ->rect(10.0, 20.0, 30.0, 40.0)
        ->path();

    expect($path->verbs)->toBe([
        PathVerb::MOVE->value,
        PathVerb::LINE->value,
        PathVerb::LINE->value,
        PathVerb::LINE->value,
        PathVerb::CLOSE->value,
    ])->and($path->points)->toBe([
        10.0, 20.0,
        40.0, 20.0,
        40.0, 60.0,
        10.0, 60.0,
    ]);
});

it('builds a rounded rectangle with four straight edges and four cubic corners', function() {
    $path = (new PathBuilder())
        ->roundRect(0.0, 0.0, 100.0, 50.0, 10.0)
        ->path();

    $k = 10.0 * (4.0 / 3.0) * tan(M_PI / 8.0);

    expect($path->verbs)->toBe([
        PathVerb::MOVE->value,
        PathVerb::LINE->value,
        PathVerb::CUBIC->value,
        PathVerb::LINE->value,
        PathVerb::CUBIC->value,
        PathVerb::LINE->value,
        PathVerb::CUBIC->value,
        PathVerb::LINE->value,
        PathVerb::CUBIC->value,
        PathVerb::CLOSE->value,
    ])->and($path->points)->toHaveCount(2 + 4 * 2 + 4 * 6)
        ->and($path->points[0])->toBe(10.0)
        ->and($path->points[1])->toBe(0.0)
        ->and($path->points[4])->toEqualWithDelta(90.0 + $k, 1e-9)
        ->and($path->points[5])->toBe(0.0)
        ->and($path->points[6])->toBe(100.0)
        ->and($path->points[7])->toEqualWithDelta(10.0 - $k, 1e-9);

    $negative = (new PathBuilder())
        ->roundRect(100.0, 50.0, -100.0, -50.0, 10.0)
        ->path();

    expect($negative)->toEqual($path);
});

it('builds an ellipse with four quarter-turn cubics', function() {
    $path = (new PathBuilder())
        ->ellipse(50.0, 40.0, 20.0, 10.0)
        ->path();

    $handle = (4.0 / 3.0) * tan(M_PI / 8.0);

    expect($path->verbs)->toBe([
        PathVerb::MOVE->value,
        PathVerb::CUBIC->value,
        PathVerb::CUBIC->value,
        PathVerb::CUBIC->value,
        PathVerb::CUBIC->value,
        PathVerb::CLOSE->value,
    ])->and($path->points)->toHaveCount(2 + 4 * 6)
        ->and($path->points[0])->toBe(70.0)
        ->and($path->points[1])->toBe(40.0)
        ->and($path->points[2])->toBe(70.0)
        ->and($path->points[3])->toEqualWithDelta(40.0 + 10.0 * $handle, 1e-9)
        ->and($path->points[4])->toEqualWithDelta(50.0 + 20.0 * $handle, 1e-9)
        ->and($path->points[5])->toBe(50.0);
});

it('splits arcs longer than a quarter turn, supports counter-clockwise sweeps, and line-connects from a current point', function() {
    $half = (new PathBuilder())
        ->arc(0.0, 0.0, 50.0, 0.0, M_PI)
        ->path();

    expect($half->verbs)->toBe([
        PathVerb::MOVE->value,
        PathVerb::CUBIC->value,
        PathVerb::CUBIC->value,
    ]);

    $ccw = (new PathBuilder())
        ->arc(0.0, 0.0, 50.0, 0.0, -M_PI_2, true)
        ->path();

    expect($ccw->verbs)->toBe([PathVerb::MOVE->value, PathVerb::CUBIC->value])
        ->and($ccw->points[6])->toEqualWithDelta(0.0, 1e-9)
        ->and($ccw->points[7])->toEqualWithDelta(-50.0, 1e-9);

    $connected = (new PathBuilder())
        ->moveTo(0.0, 0.0)
        ->arc(0.0, 0.0, 50.0, 0.0, M_PI_2)
        ->path();

    expect($connected->verbs)->toBe([
        PathVerb::MOVE->value,
        PathVerb::LINE->value,
        PathVerb::CUBIC->value,
    ]);
});

it('approximates a quarter arc within 0.03% of its radius', function() {
    $radius = 100.0;
    $path = (new PathBuilder())
        ->arc(0.0, 0.0, $radius, 0.0, M_PI_2)
        ->path();

    expect($path->verbs)->toBe([PathVerb::MOVE->value, PathVerb::CUBIC->value])
        ->and($path->points)->toHaveCount(8);

    [$x0, $y0, $x1, $y1, $x2, $y2, $x3, $y3] = $path->points;

    $max_error = 0.0;

    for ($step = 0; $step <= 100; $step++) {
        $t = $step / 100.0;
        $u = 1.0 - $t;

        $x = ($u ** 3) * $x0 + 3 * ($u ** 2) * $t * $x1 + 3 * $u * ($t ** 2) * $x2 + ($t ** 3) * $x3;
        $y = ($u ** 3) * $y0 + 3 * ($u ** 2) * $t * $y1 + 3 * $u * ($t ** 2) * $y2 + ($t ** 3) * $y3;

        $distance = hypot($x, $y);
        $error = abs($distance - $radius) / $radius;

        if ($error > $max_error) {
            $max_error = $error;
        }
    }

    expect($max_error)->toBeLessThan(0.0003);
});
