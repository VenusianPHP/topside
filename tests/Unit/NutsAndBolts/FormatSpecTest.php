<?php

declare(strict_types=1);

use Surface\Contracts\NutsAndBolts\AlphaKind;
use Surface\Contracts\NutsAndBolts\BitDepth;
use Surface\Contracts\NutsAndBolts\BitOrder;
use Surface\Contracts\NutsAndBolts\ChannelOrder;
use Surface\Contracts\NutsAndBolts\EInkColor;
use Surface\Contracts\NutsAndBolts\Endianness;
use Surface\Contracts\NutsAndBolts\FormatSpecException;
use Surface\Contracts\NutsAndBolts\PageAxis;
use Surface\Contracts\NutsAndBolts\PixelFormat;
use Surface\Contracts\NutsAndBolts\ScanDirection;
use Surface\NutsAndBolts\ChannelPalette;
use Surface\NutsAndBolts\ChannelSpec;
use Surface\NutsAndBolts\FormatSpec;

/** A palette of $inks, each with the code at its position in $codes when codes are given. */
function inkPalette(array $inks, array $codes = []): ChannelPalette
{
    $channels = [];
    foreach ($inks as $position => $ink) {
        $channels[] = new ChannelSpec($ink->value, code: $codes[$position] ?? null);
    }

    return new ChannelPalette(...$channels);
}

/** The parts of $spec that are not null, besides its pixel format and bit depth. */
function partsOf(FormatSpec $spec): array
{
    return array_filter([
        'scan_direction' => $spec->scan_direction,
        'bit_order' => $spec->bit_order,
        'endianness' => $spec->endianness,
        'page_axis' => $spec->page_axis,
        'palette' => $spec->palette,
        'channel_order' => $spec->channel_order,
        'alpha' => $spec->alpha,
    ], static fn (mixed $part): bool => ! is_null($part));
}

// Defaults.

it('fills what a 32-bit format leaves null: RGBA, straight alpha, top to bottom', function (): void {
    expect(partsOf(new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B32)))->toBe([
        'scan_direction' => ScanDirection::TOP_TO_BOTTOM,
        'channel_order' => ChannelOrder::RGBA,
        'alpha' => AlphaKind::STRAIGHT,
    ]);
});

it('fills what color rows of 12 to 24 bits leave null: RGB, high byte first', function (BitDepth $depth): void {
    expect(partsOf(new FormatSpec(PixelFormat::ROW_MAJOR, $depth)))->toBe([
        'scan_direction' => ScanDirection::TOP_TO_BOTTOM,
        'endianness' => Endianness::MSB,
        'channel_order' => ChannelOrder::RGB,
    ]);
})->with([BitDepth::B12, BitDepth::B16, BitDepth::B18, BitDepth::B24]);

it('fills the bit order of index rows, and leaves rows without a palette as gray levels', function (BitDepth $depth): void {
    expect(partsOf(new FormatSpec(PixelFormat::ROW_MAJOR, $depth)))->toBe([
        'scan_direction' => ScanDirection::TOP_TO_BOTTOM,
        'bit_order' => BitOrder::MSB_FIRST,
    ]);
})->with([BitDepth::B2, BitDepth::B4, BitDepth::B8]);

it('fills the bit order of 1-bit rows', function (): void {
    expect(partsOf(new FormatSpec(PixelFormat::MONO_HORIZONTAL, BitDepth::B1)))->toBe([
        'scan_direction' => ScanDirection::TOP_TO_BOTTOM,
        'bit_order' => BitOrder::MSB_FIRST,
    ]);
});

it('fills what 1-bit vertical pages leave null: low bit first, vertical pages', function (): void {
    expect(partsOf(new FormatSpec(PixelFormat::MONO_VERTICAL_PAGE, BitDepth::B1)))->toBe([
        'scan_direction' => ScanDirection::TOP_TO_BOTTOM,
        'bit_order' => BitOrder::LSB_FIRST,
        'page_axis' => PageAxis::VERTICAL,
    ]);
});

it('fills the bit order of planes and keeps their palette', function (): void {
    $palette = inkPalette([EInkColor::BLACK, EInkColor::RED]);

    expect(partsOf(new FormatSpec(PixelFormat::PLANAR, BitDepth::B1, palette: $palette)))->toBe([
        'scan_direction' => ScanDirection::TOP_TO_BOTTOM,
        'bit_order' => BitOrder::MSB_FIRST,
        'palette' => $palette,
    ]);
});

it('keeps every part that is given', function (): void {
    $spec = new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B16, ScanDirection::BOTTOM_TO_TOP, endianness: Endianness::LSB, channel_order: ChannelOrder::BGR);

    expect(partsOf($spec))->toBe([
        'scan_direction' => ScanDirection::BOTTOM_TO_TOP,
        'endianness' => Endianness::LSB,
        'channel_order' => ChannelOrder::BGR,
    ]);
});

// Refusals.

it('refuses a bit depth the pixel format has no layout for', function (PixelFormat $format, BitDepth $depth): void {
    expect(fn () => new FormatSpec($format, $depth, palette: $format === PixelFormat::PLANAR ? inkPalette([EInkColor::BLACK]) : null))
        ->toThrow(FormatSpecException::class, "The {$format->value} pixel format has no layout at a bit depth of {$depth->value}.");
})->with(function (): iterable {
    foreach ([BitDepth::B1, BitDepth::B10] as $depth) {
        yield "rows at {$depth->value}" => [PixelFormat::ROW_MAJOR, $depth];
    }
    foreach ([PixelFormat::MONO_HORIZONTAL, PixelFormat::MONO_VERTICAL_PAGE, PixelFormat::PLANAR] as $format) {
        foreach (BitDepth::cases() as $depth) {
            if ($depth !== BitDepth::B1) {
                yield "{$format->value} at {$depth->value}" => [$format, $depth];
            }
        }
    }
});

it('refuses a part the pixel format does not use, naming it', function (PixelFormat $format, BitDepth $depth, array $parts, string $named): void {
    expect(fn () => new FormatSpec($format, $depth, ...$parts))->toThrow(FormatSpecException::class, "does not use the {$named}.");
})->with(function (): iterable {
    $palette = inkPalette([EInkColor::BLACK]);
    $every = [
        'bit order (bit_order)' => ['bit_order' => BitOrder::MSB_FIRST],
        'byte order (endianness)' => ['endianness' => Endianness::MSB],
        'page axis (page_axis)' => ['page_axis' => PageAxis::VERTICAL],
        'palette (palette)' => ['palette' => $palette],
        'channel order (channel_order)' => ['channel_order' => ChannelOrder::RGB],
        'alpha kind (alpha)' => ['alpha' => AlphaKind::STRAIGHT],
    ];
    $unused = [
        '32-bit rows' => [PixelFormat::ROW_MAJOR, BitDepth::B32, [], ['bit order (bit_order)', 'byte order (endianness)', 'page axis (page_axis)', 'palette (palette)']],
        '16-bit rows' => [PixelFormat::ROW_MAJOR, BitDepth::B16, [], ['bit order (bit_order)', 'page axis (page_axis)', 'palette (palette)', 'alpha kind (alpha)']],
        'index rows' => [PixelFormat::ROW_MAJOR, BitDepth::B4, [], ['byte order (endianness)', 'page axis (page_axis)', 'channel order (channel_order)', 'alpha kind (alpha)']],
        '1-bit rows' => [PixelFormat::MONO_HORIZONTAL, BitDepth::B1, [], ['byte order (endianness)', 'page axis (page_axis)', 'palette (palette)', 'channel order (channel_order)', 'alpha kind (alpha)']],
        'vertical pages' => [PixelFormat::MONO_VERTICAL_PAGE, BitDepth::B1, [], ['byte order (endianness)', 'palette (palette)', 'channel order (channel_order)', 'alpha kind (alpha)']],
        'planes' => [PixelFormat::PLANAR, BitDepth::B1, ['palette' => $palette], ['byte order (endianness)', 'page axis (page_axis)', 'channel order (channel_order)', 'alpha kind (alpha)']],
    ];
    foreach ($unused as $kind => [$format, $depth, $needed, $names]) {
        foreach ($names as $name) {
            yield "{$kind}: {$name}" => [$format, $depth, $needed + $every[$name], $name];
        }
    }
});

it('says what the format was that refused the part', function (): void {
    expect(fn () => new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B32, endianness: Endianness::MSB))
        ->toThrow(FormatSpecException::class, 'A format of 32-bit rows does not use the byte order (endianness).');
});

it('refuses a channel order of the other bit depths', function (BitDepth $depth, ChannelOrder $order, string $takes): void {
    expect(fn () => new FormatSpec(PixelFormat::ROW_MAJOR, $depth, channel_order: $order))
        ->toThrow(FormatSpecException::class, "The channel order (channel_order) {$order->name} is not one of a {$depth->value}-bit format, which takes {$takes}.");
})->with([
    '32 bits, RGB' => [BitDepth::B32, ChannelOrder::RGB, 'RGBA, BGRA, ARGB and ABGR'],
    '32 bits, BGR' => [BitDepth::B32, ChannelOrder::BGR, 'RGBA, BGRA, ARGB and ABGR'],
    '16 bits, RGBA' => [BitDepth::B16, ChannelOrder::RGBA, 'RGB and BGR'],
    '24 bits, ABGR' => [BitDepth::B24, ChannelOrder::ABGR, 'RGB and BGR'],
]);

it('refuses a palette with no ink', function (): void {
    expect(fn () => new ChannelPalette())->toThrow(FormatSpecException::class, 'A palette (palette) needs at least one ink.');
});

it('refuses planes with no palette', function (): void {
    expect(fn () => new FormatSpec(PixelFormat::PLANAR, BitDepth::B1))
        ->toThrow(FormatSpecException::class, 'A format of planes needs the palette (palette): each ink of it is one plane.');
});

it('refuses pages that run across, and says which format holds those bytes', function (): void {
    expect(fn () => new FormatSpec(PixelFormat::MONO_VERTICAL_PAGE, BitDepth::B1, page_axis: PageAxis::HORIZONTAL))
        ->toThrow(FormatSpecException::class, 'The page axis (page_axis) of 1-bit vertical pages is VERTICAL. Pages that run across hold the same bytes as 1-bit rows: the format for those bytes is 1-bit rows (MONO_HORIZONTAL).');
});

it('refuses the low byte first where it changes no format\'s bytes into new ones', function (BitDepth $depth): void {
    expect(fn () => new FormatSpec(PixelFormat::ROW_MAJOR, $depth, endianness: Endianness::LSB))
        ->toThrow(FormatSpecException::class, "The byte order (endianness) of {$depth->value}-bit rows is MSB. LSB is a format of 16-bit rows only.");
})->with([BitDepth::B12, BitDepth::B18, BitDepth::B24]);

it('takes the low byte first at 16 bits', function (): void {
    expect((new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B16, endianness: Endianness::LSB))->endianness)->toBe(Endianness::LSB);
});

it('refuses the low bit first for 8-bit rows, with or without a palette', function (?ChannelPalette $palette): void {
    expect(fn () => new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B8, bit_order: BitOrder::LSB_FIRST, palette: $palette))
        ->toThrow(FormatSpecException::class, 'The bit order (bit_order) of 8-bit rows is MSB_FIRST: each pixel is a whole byte.');
})->with(fn (): array => ['gray levels' => [null], 'ink codes' => [inkPalette([EInkColor::BLACK, EInkColor::WHITE])]]);

it('refuses an inverted channel in rows of ink codes', function (BitDepth $depth): void {
    $palette = new ChannelPalette(new ChannelSpec(EInkColor::BLACK->value, inverted: true));

    expect(fn () => new FormatSpec(PixelFormat::ROW_MAJOR, $depth, palette: $palette))
        ->toThrow(FormatSpecException::class, "The ink at position 0 of the palette is inverted (inverted), a part of planes only; rows of index codes store the ink's code.");
})->with([BitDepth::B2, BitDepth::B4, BitDepth::B8]);

it('refuses a channel with a code in planes, its own position included', function (int $code): void {
    expect(fn () => new FormatSpec(PixelFormat::PLANAR, BitDepth::B1, palette: inkPalette([EInkColor::BLACK, EInkColor::RED], [null, $code])))
        ->toThrow(FormatSpecException::class, "The ink at position 1 of the palette declares a code (code), a part of rows of index codes only; a plane is found by its ink's position.");
})->with([1, 5]);

it('refuses a code that does not fit the bit depth', function (BitDepth $depth, int $code, string $holds): void {
    expect(fn () => new FormatSpec(PixelFormat::ROW_MAJOR, $depth, palette: inkPalette([EInkColor::BLACK, EInkColor::WHITE], [0, $code])))
        ->toThrow(FormatSpecException::class, "The ink at position 1 of the palette has the code (code) {$code}, which does not fit {$depth->value} bits: they hold {$holds}.");
})->with([
    '4 at 2 bits' => [BitDepth::B2, 4, '0 to 3'],
    '16 at 4 bits' => [BitDepth::B4, 16, '0 to 15'],
    '256 at 8 bits' => [BitDepth::B8, 256, '0 to 255'],
    'below 0' => [BitDepth::B4, -1, '0 to 15'],
]);

it('takes the highest code a bit depth holds', function (BitDepth $depth, int $code): void {
    expect((new FormatSpec(PixelFormat::ROW_MAJOR, $depth, palette: inkPalette([EInkColor::BLACK], [$code])))->palette?->codes())->toBe([$code]);
})->with([[BitDepth::B2, 3], [BitDepth::B4, 15], [BitDepth::B8, 255]]);

it('refuses more inks than the bit depth has codes', function (BitDepth $depth, int $codes): void {
    $inks = array_fill(0, $codes + 1, EInkColor::BLACK);

    expect(fn () => new FormatSpec(PixelFormat::ROW_MAJOR, $depth, palette: inkPalette($inks)))->toThrow(
        FormatSpecException::class,
        'The palette (palette) holds '.($codes + 1)." inks and {$depth->value} bits have {$codes} codes: the ink at position {$codes} is the first with none.",
    );
})->with([[BitDepth::B2, 4], [BitDepth::B4, 16], [BitDepth::B8, 256]]);

it('takes as many inks as the bit depth has codes, more than 16 at 8 bits', function (BitDepth $depth, int $codes): void {
    expect((new FormatSpec(PixelFormat::ROW_MAJOR, $depth, palette: inkPalette(array_fill(0, $codes, EInkColor::BLACK))))->palette?->count())->toBe($codes);
})->with([[BitDepth::B2, 4], [BitDepth::B4, 16], [BitDepth::B8, 256]]);

it('puts no bound on the inks of planes', function (): void {
    $spec = new FormatSpec(PixelFormat::PLANAR, BitDepth::B1, palette: inkPalette(array_fill(0, 17, EInkColor::BLACK)));

    expect($spec->palette?->count())->toBe(17);
});

it('refuses two inks of index rows with one code', function (array $codes, int $position, int $code, int $holder): void {
    $inks = [EInkColor::BLACK, EInkColor::WHITE, EInkColor::RED];

    expect(fn () => new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B2, palette: inkPalette($inks, $codes)))->toThrow(
        FormatSpecException::class,
        "The ink at position {$position} of the palette has the code (code) {$code}, which the ink at position {$holder} has: an ink with no code of its own has its position.",
    );
})->with([
    'two declared' => [[2, 3, 2], 2, 2, 0],
    'a position that a declared code holds' => [[1, null, null], 1, 1, 0],
    'a declared code that is an earlier position' => [[null, null, 1], 2, 1, 1],
]);

// equals() and key().

it('holds a format spelled with a default part equal to the same one spelled without it, under one key', function (FormatSpec $bare, FormatSpec $spelled): void {
    expect($bare->equals($spelled))->toBeTrue()
        ->and($spelled->equals($bare))->toBeTrue()
        ->and($spelled->key())->toBe($bare->key())
        ->and($spelled->describe())->toBe($bare->describe());
})->with(function (): iterable {
    $row = PixelFormat::ROW_MAJOR;
    $inks = [EInkColor::BLACK, EInkColor::RED];

    yield '32-bit rows' => [new FormatSpec($row, BitDepth::B32), new FormatSpec($row, BitDepth::B32, ScanDirection::TOP_TO_BOTTOM, channel_order: ChannelOrder::RGBA, alpha: AlphaKind::STRAIGHT)];
    yield '16-bit rows' => [new FormatSpec($row, BitDepth::B16), new FormatSpec($row, BitDepth::B16, ScanDirection::TOP_TO_BOTTOM, endianness: Endianness::MSB, channel_order: ChannelOrder::RGB)];
    yield 'gray rows' => [new FormatSpec($row, BitDepth::B2), new FormatSpec($row, BitDepth::B2, bit_order: BitOrder::MSB_FIRST)];
    yield '1-bit rows' => [new FormatSpec(PixelFormat::MONO_HORIZONTAL, BitDepth::B1), new FormatSpec(PixelFormat::MONO_HORIZONTAL, BitDepth::B1, bit_order: BitOrder::MSB_FIRST)];
    yield 'planes' => [new FormatSpec(PixelFormat::PLANAR, BitDepth::B1, palette: inkPalette($inks)), new FormatSpec(PixelFormat::PLANAR, BitDepth::B1, bit_order: BitOrder::MSB_FIRST, palette: inkPalette($inks))];
    yield 'a code that is its position' => [new FormatSpec($row, BitDepth::B2, palette: inkPalette($inks)), new FormatSpec($row, BitDepth::B2, palette: inkPalette($inks, [0, 1]))];
    yield 'vertical pages' => [new FormatSpec(PixelFormat::MONO_VERTICAL_PAGE, BitDepth::B1), new FormatSpec(PixelFormat::MONO_VERTICAL_PAGE, BitDepth::B1, bit_order: BitOrder::LSB_FIRST, page_axis: PageAxis::VERTICAL)];
});

/** Formats no two of which describe the same bytes: each part is changed at least once. */
function unequalFormats(): array
{
    $row = PixelFormat::ROW_MAJOR;
    $mono = PixelFormat::MONO_HORIZONTAL;
    $two = [EInkColor::BLACK, EInkColor::RED];

    return [
        FormatSpec::rgba8Straight(),
        FormatSpec::rgba8Premultiplied(),
        FormatSpec::bgra8Straight(),
        FormatSpec::bgra8Premultiplied(),
        new FormatSpec($row, BitDepth::B32, channel_order: ChannelOrder::ARGB),
        new FormatSpec($row, BitDepth::B32, channel_order: ChannelOrder::ABGR),
        new FormatSpec($row, BitDepth::B32, ScanDirection::BOTTOM_TO_TOP),
        new FormatSpec(PixelFormat::MONO_VERTICAL_PAGE, BitDepth::B1),
        new FormatSpec(PixelFormat::MONO_VERTICAL_PAGE, BitDepth::B1, bit_order: BitOrder::MSB_FIRST),
        new FormatSpec($row, BitDepth::B12),
        new FormatSpec($row, BitDepth::B16),
        new FormatSpec($row, BitDepth::B16, endianness: Endianness::LSB),
        new FormatSpec($row, BitDepth::B16, channel_order: ChannelOrder::BGR),
        new FormatSpec($row, BitDepth::B18),
        new FormatSpec($row, BitDepth::B24),
        new FormatSpec($row, BitDepth::B8),
        new FormatSpec($row, BitDepth::B4),
        new FormatSpec($row, BitDepth::B2),
        new FormatSpec($row, BitDepth::B2, bit_order: BitOrder::LSB_FIRST),
        new FormatSpec($row, BitDepth::B2, palette: inkPalette($two)),
        new FormatSpec($row, BitDepth::B2, palette: inkPalette([EInkColor::RED, EInkColor::BLACK])),
        new FormatSpec($row, BitDepth::B2, palette: inkPalette($two, [1, 0])),
        new FormatSpec($row, BitDepth::B2, palette: inkPalette([EInkColor::BLACK])),
        new FormatSpec($mono, BitDepth::B1),
        new FormatSpec($mono, BitDepth::B1, bit_order: BitOrder::LSB_FIRST),
        new FormatSpec($mono, BitDepth::B1, ScanDirection::BOTTOM_TO_TOP),
        new FormatSpec(PixelFormat::PLANAR, BitDepth::B1, palette: inkPalette($two)),
        new FormatSpec(PixelFormat::PLANAR, BitDepth::B1, palette: new ChannelPalette(new ChannelSpec(EInkColor::BLACK->value, inverted: true), new ChannelSpec(EInkColor::RED->value))),
    ];
}

it('holds two unequal formats unequal, with different keys and different words', function (): void {
    $formats = unequalFormats();
    $keys = [];
    $words = [];
    foreach ($formats as $i => $format) {
        $keys[] = $format->key();
        $words[] = $format->describe();
        foreach ($formats as $j => $other) {
            expect($format->equals($other))->toBe($i === $j);
        }
    }

    expect(array_unique($keys))->toHaveCount(count($formats))
        ->and(array_unique($words))->toHaveCount(count($formats));
});

// describe().

it('says a format in words', function (FormatSpec $spec, string $words): void {
    expect($spec->describe())->toBe($words);
})->with(function (): iterable {
    $row = PixelFormat::ROW_MAJOR;

    yield [new FormatSpec($row, BitDepth::B16), '16-bit rows, high byte first'];
    yield [new FormatSpec($row, BitDepth::B16, endianness: Endianness::LSB, channel_order: ChannelOrder::BGR), '16-bit rows, BGR, low byte first'];
    yield [FormatSpec::bgra8Premultiplied(), '32-bit rows, BGRA, premultiplied alpha'];
    yield [FormatSpec::rgba8Straight(), '32-bit rows, RGBA, straight alpha'];
    yield [new FormatSpec($row, BitDepth::B4), '4-bit rows of gray levels, high bit first'];
    yield [new FormatSpec($row, BitDepth::B2, palette: inkPalette([EInkColor::BLACK, EInkColor::WHITE])), '2-bit rows of ink codes, high bit first, inks black (code 0), white (code 1)'];
    yield [new FormatSpec(PixelFormat::MONO_HORIZONTAL, BitDepth::B1, ScanDirection::BOTTOM_TO_TOP, BitOrder::LSB_FIRST), '1-bit rows, low bit first, bottom row first'];
    yield [new FormatSpec(PixelFormat::PLANAR, BitDepth::B1, palette: new ChannelPalette(new ChannelSpec(EInkColor::BLACK->value, inverted: true), new ChannelSpec(EInkColor::RED->value))), '1-bit planes, high bit first, inks black (stored as 0), red'];
});

// The named formats.

it('has four 32-bit formats by name', function (string $name, FormatSpec $spec, ChannelOrder $order, AlphaKind $alpha): void {
    expect([$spec->pixel_format, $spec->bit_depth, $spec->channel_order, $spec->alpha, $spec->scan_direction])
        ->toBe([PixelFormat::ROW_MAJOR, BitDepth::B32, $order, $alpha, ScanDirection::TOP_TO_BOTTOM])
        ->and(FormatSpec::named($name)->equals($spec))->toBeTrue();
})->with(fn (): array => [
    ['bgra-premultiplied', FormatSpec::bgra8Premultiplied(), ChannelOrder::BGRA, AlphaKind::PREMULTIPLIED],
    ['rgba-premultiplied', FormatSpec::rgba8Premultiplied(), ChannelOrder::RGBA, AlphaKind::PREMULTIPLIED],
    ['bgra-straight', FormatSpec::bgra8Straight(), ChannelOrder::BGRA, AlphaKind::STRAIGHT],
    ['rgba-straight', FormatSpec::rgba8Straight(), ChannelOrder::RGBA, AlphaKind::STRAIGHT],
]);

it('refuses any other name', function (string $name): void {
    expect(fn () => FormatSpec::named($name))->toThrow(
        FormatSpecException::class,
        "No format is named '{$name}'. The names are 'bgra-premultiplied', 'rgba-premultiplied', 'bgra-straight', 'rgba-straight'.",
    );
})->with(['rgba8', 'bgra8', 'BGRA-PREMULTIPLIED', '']);

// The panel drivers' formats, each built by the parts its driver passes.

it('builds the color panels\' rows, high byte first, at each of their color modes', function (int $bits): void {
    $spec = new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::from($bits), ScanDirection::TOP_TO_BOTTOM, endianness: Endianness::MSB);

    expect([$spec->endianness, $spec->channel_order, $spec->bit_order, $spec->alpha])
        ->toBe([Endianness::MSB, ChannelOrder::RGB, null, null]);
})->with([12, 16, 18]);

it('builds 1-bit rows, high bit first', function (): void {
    $spec = new FormatSpec(PixelFormat::MONO_HORIZONTAL, BitDepth::B1, ScanDirection::TOP_TO_BOTTOM, BitOrder::MSB_FIRST);

    expect($spec->bit_order)->toBe(BitOrder::MSB_FIRST);
});

it('builds 1-bit vertical pages, low bit first', function (): void {
    $spec = new FormatSpec(
        PixelFormat::MONO_VERTICAL_PAGE,
        BitDepth::B1,
        ScanDirection::TOP_TO_BOTTOM,
        BitOrder::LSB_FIRST,
        page_axis: PageAxis::VERTICAL,
    );

    expect([$spec->bit_order, $spec->page_axis])->toBe([BitOrder::LSB_FIRST, PageAxis::VERTICAL]);
});

it('builds two planes, the first stored as 0', function (): void {
    $spec = new FormatSpec(
        PixelFormat::PLANAR,
        BitDepth::B1,
        ScanDirection::TOP_TO_BOTTOM,
        BitOrder::MSB_FIRST,
        palette: new ChannelPalette(
            new ChannelSpec(EInkColor::BLACK->value, inverted: true),
            new ChannelSpec(EInkColor::RED->value),
        ),
    );

    expect($spec->palette?->colors())->toBe([EInkColor::BLACK->value, EInkColor::RED->value])
        ->and($spec->palette?->channels[0]->inverted)->toBeTrue();
});

it('builds rows of ink codes', function (BitDepth $depth, array $inks, array $codes): void {
    $spec = new FormatSpec(
        PixelFormat::ROW_MAJOR,
        $depth,
        ScanDirection::TOP_TO_BOTTOM,
        BitOrder::MSB_FIRST,
        palette: inkPalette($inks, $codes),
    );

    expect($spec->palette?->codes())->toBe($codes)
        ->and($spec->channel_order)->toBeNull()
        ->and($spec->endianness)->toBeNull();
})->with([
    'four inks at 2 bits' => [BitDepth::B2, [EInkColor::BLACK, EInkColor::WHITE, EInkColor::YELLOW, EInkColor::RED], [0, 1, 2, 3]],
    'six inks at 4 bits' => [BitDepth::B4, [EInkColor::BLACK, EInkColor::WHITE, EInkColor::YELLOW, EInkColor::RED, EInkColor::BLUE, EInkColor::GREEN], [0, 1, 2, 3, 5, 6]],
]);

// What a format's bytes address: the formats the launch panels build, and the four named 32-bit formats.

/** The formats the launch panels build, each as a closure that builds it, with its group and the bytes of 16 columns. */
function addressedFormats(): array
{
    $planes = static fn (): FormatSpec => new FormatSpec(
        PixelFormat::PLANAR,
        BitDepth::B1,
        palette: new ChannelPalette(new ChannelSpec(EInkColor::BLACK->value, inverted: true), new ChannelSpec(EInkColor::RED->value)),
    );
    $coded = static fn (BitDepth $depth, array $inks, array $codes): FormatSpec => new FormatSpec(
        PixelFormat::ROW_MAJOR,
        $depth,
        palette: inkPalette($inks, $codes),
    );

    return [
        '1-bit vertical pages' => [static fn (): FormatSpec => new FormatSpec(PixelFormat::MONO_VERTICAL_PAGE, BitDepth::B1), [1, 8], 16],
        '1-bit rows' => [static fn (): FormatSpec => new FormatSpec(PixelFormat::MONO_HORIZONTAL, BitDepth::B1), [8, 1], 2],
        'two planes' => [$planes, [8, 1], 2],
        '2-bit gray' => [static fn (): FormatSpec => new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B2), [4, 1], 4],
        '2-bit ink codes' => [static fn (): FormatSpec => $coded(BitDepth::B2, [EInkColor::BLACK, EInkColor::WHITE, EInkColor::YELLOW, EInkColor::RED], [0, 1, 2, 3]), [4, 1], 4],
        '4-bit gray' => [static fn (): FormatSpec => new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B4), [2, 1], 8],
        '4-bit ink codes' => [static fn (): FormatSpec => $coded(BitDepth::B4, [EInkColor::BLACK, EInkColor::WHITE, EInkColor::YELLOW, EInkColor::RED, EInkColor::BLUE, EInkColor::GREEN], [0, 1, 2, 3, 5, 6]), [2, 1], 8],
        '8-bit gray' => [static fn (): FormatSpec => new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B8), [1, 1], 16],
        '12-bit color' => [static fn (): FormatSpec => new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B12), [2, 1], 24],
        '16-bit color' => [static fn (): FormatSpec => new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B16), [1, 1], 32],
        '16-bit color, low byte first' => [static fn (): FormatSpec => new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B16, endianness: Endianness::LSB), [1, 1], 32],
        '18-bit color' => [static fn (): FormatSpec => new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B18), [1, 1], 48],
        '24-bit color' => [static fn (): FormatSpec => new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B24), [1, 1], 48],
        'bgra-premultiplied' => [static fn (): FormatSpec => FormatSpec::named('bgra-premultiplied'), [1, 1], 64],
        'rgba-premultiplied' => [static fn (): FormatSpec => FormatSpec::named('rgba-premultiplied'), [1, 1], 64],
        'bgra-straight' => [static fn (): FormatSpec => FormatSpec::named('bgra-straight'), [1, 1], 64],
        'rgba-straight' => [static fn (): FormatSpec => FormatSpec::named('rgba-straight'), [1, 1], 64],
    ];
}

it('says the columns and rows of the smallest group of pixels its bytes address', function (Closure $build, array $group): void {
    expect($build()->granularity())->toBe($group);
})->with(addressedFormats());

it('says the bytes of a run of columns, and an aligned column starts at the bytes of the columns before it', function (Closure $build, array $group, int $bytes): void {
    $spec = $build();

    expect($spec->rowBytes(16))->toBe($bytes)
        ->and($spec->rowBytes(0))->toBe(0)
        ->and($spec->rowBytes(8) * 2)->toBe($bytes);
})->with(addressedFormats());

it('says the bytes of a run of columns that is not a multiple of eight where the format addresses single columns', function (): void {
    expect(FormatSpec::named('rgba-straight')->rowBytes(5))->toBe(20)
        ->and((new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B16))->rowBytes(5))->toBe(10)
        ->and((new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B18))->rowBytes(5))->toBe(15)
        ->and((new FormatSpec(PixelFormat::MONO_VERTICAL_PAGE, BitDepth::B1))->rowBytes(5))->toBe(5)
        ->and((new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B12))->rowBytes(6))->toBe(9);
});

it('refuses a run of columns that is not a whole number of its column groups', function (Closure $build, array $group, int $columns): void {
    $spec = $build();

    expect(fn () => $spec->rowBytes($columns))->toThrow(
        FormatSpecException::class,
        "{$columns} columns are not a whole number of the {$group[0]}-column groups that a format of {$spec->describe()} addresses.",
    );
})->with([
    '1-bit rows' => [fn (): FormatSpec => new FormatSpec(PixelFormat::MONO_HORIZONTAL, BitDepth::B1), [8, 1], 12],
    'planes' => [fn (): FormatSpec => new FormatSpec(PixelFormat::PLANAR, BitDepth::B1, palette: inkPalette([EInkColor::BLACK])), [8, 1], 3],
    '2-bit gray' => [fn (): FormatSpec => new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B2), [4, 1], 6],
    '4-bit gray' => [fn (): FormatSpec => new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B4), [2, 1], 3],
    '12-bit color' => [fn (): FormatSpec => new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B12), [2, 1], 5],
]);

it('refuses a negative run of columns', function (): void {
    expect(fn () => FormatSpec::named('rgba-straight')->rowBytes(-4))
        ->toThrow(FormatSpecException::class, 'A run of columns cannot be negative: -4 was given.');
});
