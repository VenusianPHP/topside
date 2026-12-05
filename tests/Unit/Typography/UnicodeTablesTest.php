<?php

declare(strict_types=1);

use Surface\Typography\Drivers\PHP\PHPUnicodeTables;

/*
| The php drivers' Unicode tables are written by tools/generate-unicode.php from Unicode's files kept in
| tools/unicode/17.0.0. The tool is run again into a file of the test's own, and what it writes must be the committed
| file byte for byte; a few code points are then looked up by hand from those files.
*/

it('holds exactly the tables the tool writes from the Unicode files kept in the repository', function (): void {
    $root = dirname(__DIR__, 3);
    $out = tempnam(sys_get_temp_dir(), 'topside-unicode-');

    try {
        exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($root.'/tools/generate-unicode.php').' 17.0.0 '.escapeshellarg($out).' 2>&1', $lines, $status);

        expect($status)->toBe(0)
            ->and(file_get_contents($out))->toBe(file_get_contents($root.'/src/Surface/Typography/Drivers/PHP/PHPUnicodeTables.php'));
    } finally {
        @unlink($out);
    }
});

it('answers a code point\'s script, whether it is default-ignorable and whether it is a nonspacing mark', function (): void {
    // Scripts.txt: 0041..005A Latin, 05D0..05EA Hebrew, 0030..0039 Common, 0300..036F Inherited; 0378 is unassigned.
    // DerivedCoreProperties.txt: 200B..200F Default_Ignorable_Code_Point. DerivedGeneralCategory.txt: 0300..036F Mn.
    expect([PHPUnicodeTables::script(0x41), PHPUnicodeTables::script(0x5D0), PHPUnicodeTables::script(0x31)])->toBe(['Latn', 'Hebr', 'Zyyy'])
        ->and([PHPUnicodeTables::script(0x301), PHPUnicodeTables::script(0x378)])->toBe(['Zinh', 'Zzzz'])
        ->and([PHPUnicodeTables::ignorable(0x200D), PHPUnicodeTables::ignorable(0x41)])->toBe([true, false])
        ->and([PHPUnicodeTables::nonspacingMark(0x301), PHPUnicodeTables::nonspacingMark(0x41)])->toBe([true, false]);
});
