<?php

declare(strict_types=1);

use Surface\Contracts\Graphics\Painter;
use Surface\Contracts\Graphics\Picture;
use Surface\Contracts\Graphics\Recorder;
use Surface\Contracts\NutsAndBolts\PathBuilder;
use Surface\NutsAndBolts\Color;

/*
| Helpers for graphics tests. They reach recorders the way an application does, through the manager,
| and know nothing of any one driver beyond what it needs to run.
*/

/** The recorder the manager makes for the driver named. */
function recorder(string $driver): Recorder
{
    if ($driver === 'c' && ! extension_loaded('drawlist')) {
        test()->markTestSkipped('The drawlist extension is not loaded.');
    }

    return app('graphics.recorders')->driver($driver);
}

/** A recorder of another driver instance than recorder($driver): its nodes are not the first one's. */
function otherRecorder(string $driver): Recorder
{
    $class = recorder($driver)::class;

    return new $class();
}

/** A triangle from (0, 0) to (10, 0) to (10, 10), closed, moved by ($x, $y): a path from $from. */
function triangle(Recorder|Painter $from, float $x = 0.0, float $y = 0.0): PathBuilder
{
    return $from->path()->moveTo($x, $y)->lineTo($x + 10, $y)->lineTo($x + 10, $y + 10)->close();
}

/** A picture that fills a triangle at ($x, $y). */
function trianglePicture(Recorder $recorder, float $x = 0.0, float $y = 0.0): Picture
{
    return $recorder->record(fn (Painter $painter) => $painter->fill(triangle($painter, $x, $y), new Color(1.0, 0.0, 0.0)));
}
