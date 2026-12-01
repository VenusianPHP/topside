<?php

declare(strict_types=1);

/*
| The native store is first class to the Graphics component and to nothing else: no file in src/ outside
| src/Surface/Graphics names the store, its classes or its constants.
*/

/** The names the store goes by: its extension, its classes and its constants. */
const STORE_NAMES = '/\bdrawlist\b|\b(?:DrawPath|DrawMatrix|DrawStrokeStyle|DrawSolidPaint|DrawGradientPaint|DrawRecording|DrawPicture|DrawGroup|DrawComparison|DrawListException)\b|\bDRAW_(?:LIST|FILL|CAP|JOIN|SPREAD|GRADIENT)_/';

it('names the native store inside the Graphics component alone', function (): void {
    $src = dirname(__DIR__, 3).'/src';
    $component = "{$src}/Surface/Graphics/";
    $inside = $outside = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if (! $file->isFile() || preg_match(STORE_NAMES, file_get_contents($file->getPathname())) !== 1) {
            continue;
        }
        if (str_starts_with($file->getPathname(), $component)) {
            $inside[] = $file->getPathname();
        } else {
            $outside[] = $file->getPathname();
        }
    }

    // Something inside names it, so the search does find the names it is looking for.
    expect($outside)->toBe([])
        ->and($inside)->not->toBe([]);
});
