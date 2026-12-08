<?php

declare(strict_types=1);

/*
| The native store is first class to the Graphics component, to the muxers, to the pixel converters and to the image
| decoders, and to nothing else: no other file in src/ names the store, its classes, its functions or its constants.
*/

/** The names the store goes by: its extension, its classes, its functions and its constants. */
const STORE_NAMES = '/\bdrawlist\b|\b(?:DrawPath|DrawMatrix|DrawStrokeStyle|DrawSolidPaint|DrawGradientPaint|DrawGlyphRun|DrawImage|DrawRecording|DrawPicture|DrawGroup|DrawComparison|DrawListException|MuxFormat|MuxImage)\b|\bmux_(?:rects|convert|gd|pixel|fill)\b|\bMUX_[A-Z]+_|\bDRAW_(?:LIST|FILL|CAP|JOIN|SPREAD|GRADIENT|SAMPLING)_/';

it('names the native store in its four places alone', function (): void {
    $src = dirname(__DIR__, 3).'/src';
    $places = ["{$src}/Surface/Graphics/", "{$src}/Surface/Targets/Muxers/", "{$src}/Surface/Images/Converters/", "{$src}/Surface/Images/Decoders/"];
    $inside = $outside = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if (! $file->isFile() || preg_match(STORE_NAMES, file_get_contents($file->getPathname())) !== 1) {
            continue;
        }
        if (array_any($places, static fn (string $place): bool => str_starts_with($file->getPathname(), $place))) {
            $inside[] = $file->getPathname();
        } else {
            $outside[] = $file->getPathname();
        }
    }

    // Something inside names it, so the search does find the names it is looking for.
    expect($outside)->toBe([])
        ->and($inside)->not->toBe([]);
});
