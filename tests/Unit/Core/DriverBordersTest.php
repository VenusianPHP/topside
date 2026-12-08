<?php

declare(strict_types=1);

/*
| Where each driver's code ends. FFI is the php drivers' alone: a class named PHP* or one under Drivers/PHP. A php driver
| names nothing of a c driver's or of a native extension's. A test uses no FFI, its own or a php
| driver's memory. Comments and strings are passed over.
*/

/**
 * The names a file's code uses, each by its last part, and what it was found as.
 *
 * @return list<string>
 */
function namesIn(string $path): array
{
    $names = [];
    foreach (PhpToken::tokenize(file_get_contents($path)) as $token) {
        if ($token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) {
            array_push($names, ...explode('\\', trim($token->text, '\\')));
        }
    }

    return array_values(array_unique($names));
}

/** @return list<string> each file under a folder of the package whose code uses a name $refused refuses */
function filesNaming(string $folder, Closure $applies, Closure $refused): array
{
    $root = dirname(__DIR__, 3);
    $found = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$folder}", FilesystemIterator::SKIP_DOTS)) as $file) {
        $path = substr($file->getPathname(), strlen($root) + 1);
        if ($file->getExtension() === 'php' && $applies($path) && array_filter(namesIn($file->getPathname()), $refused) !== []) {
            $found[] = $path;
        }
    }
    sort($found);

    return $found;
}

/** Whether a file is a php driver's. */
function phpDriverFile(string $path): bool
{
    return str_contains($path, '/Drivers/PHP/') || str_starts_with(basename($path), 'PHP');
}

/** Whether a file is a c driver's. */
function cDriverFile(string $path): bool
{
    return str_contains($path, '/Drivers/C/') || preg_match('/^C[A-Z]/', basename($path)) === 1;
}

function ffiName(string $name): bool
{
    return in_array($name, ['FFI', 'CData', 'PHPMemory', 'PHPOwned', 'PHPBlocks'], true);
}

/** A c driver's class, or a native extension's class, constant or function. */
function nativeName(string $name): bool
{
    return preg_match('/^(?:C[A-Z][a-z]\w*|Letter[A-Z]\w*|LETTER_\w+|Mux[A-Z]\w*|mux_\w+|Draw(?:Path|Matrix|StrokeStyle|SolidPaint|GradientPaint|GlyphRun|Image|Recording|Picture|Group|Comparison|ListException)|DRAW_(?:LIST|FILL|CAP|JOIN|SPREAD|GRADIENT|SAMPLING)_\w+)$/', $name) === 1
        && $name !== 'CData';
}

it('uses FFI in the php drivers alone', function (): void {
    expect(filesNaming('src', static fn (string $path): bool => ! phpDriverFile($path), ffiName(...)))->toBe([])
        ->and(filesNaming('src', phpDriverFile(...), ffiName(...)))->not->toBe([]);
});

it('uses nothing of a c driver or a native extension in a php driver', function (): void {
    expect(filesNaming('src', phpDriverFile(...), nativeName(...)))->toBe([])
        ->and(filesNaming('src', cDriverFile(...), nativeName(...)))->not->toBe([]);
});

it('uses no FFI in a test, nor a php driver\'s memory', function (): void {
    expect(filesNaming('tests', static fn (string $path): bool => true, ffiName(...)))->toBe([]);
});
