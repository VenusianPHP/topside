<?php

namespace Surface\NutsAndBolts;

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

/**
 * How pixels lie in memory. One format has one spelling: a part the pixel format uses and that is left null gets its
 * default, a part it does not use is refused, and where two values of a part would give the same bytes, one of them
 * is refused. A part that is null here is one the format does not use, or the palette of index rows that hold gray
 * levels.
 *
 * | Pixel format | Parts it uses, with their defaults |
 * |---|---|
 * | rows, 32 bits | channel order (RGBA), alpha kind (straight) |
 * | rows, 12 to 24 bits | channel order (RGB), byte order (MSB; LSB at 16 bits only) |
 * | rows of index codes, 2 to 8 bits | bit order (MSB first; at 8 bits no other), palette (none: gray levels) |
 * | 1-bit rows | bit order (MSB first) |
 * | 1-bit vertical pages | bit order (LSB first), page axis (vertical only) |
 * | planes | bit order (MSB first), palette (required) |
 *
 * Every format uses the scan direction (top to bottom). A channel of a palette is inverted only in planes, and has a
 * code of its own only in index rows: a plane is found by its position. In index rows each ink's code, its own or its
 * position, fits the bit depth and is no other ink's.
 *
 * Pages that run across are 1-bit rows, so they are spelled MONO_HORIZONTAL.
 *
 * It is a value: two made alike are two objects, compared with equals() and keyed with key().
 */
readonly class FormatSpec
{
    public PixelFormat $pixel_format;

    public BitDepth $bit_depth;

    public ScanDirection $scan_direction;

    public ?BitOrder $bit_order;

    public ?Endianness $endianness;

    public ?PageAxis $page_axis;

    public ?ChannelPalette $palette;

    public ?ChannelOrder $channel_order;

    /** Null for a format with no alpha. */
    public ?AlphaKind $alpha;

    /**
     * @throws FormatSpecException When the pixel format has no layout at the bit depth, a part or a channel's part is
     *                             given that it does not use, a value is given that would spell another's bytes, a
     *                             channel order is not one of the bit depth, planes have no palette, or the inks of
     *                             index rows outnumber the bit depth's codes, have a code that does not fit it, or
     *                             share a code.
     */
    public function __construct(
        PixelFormat $pixel_format,
        BitDepth $bit_depth,
        ScanDirection $scan_direction = ScanDirection::TOP_TO_BOTTOM,
        ?BitOrder $bit_order = null,
        ?Endianness $endianness = null,
        ?PageAxis $page_axis = null,
        ?ChannelPalette $palette = null,
        ?ChannelOrder $channel_order = null,
        ?AlphaKind $alpha = null,
    ) {
        $true_color = false;
        $with_alpha = false;
        $index = false;

        if ($pixel_format === PixelFormat::ROW_MAJOR) {
            match ($bit_depth) {
                BitDepth::B32 => $with_alpha = true,
                BitDepth::B12, BitDepth::B16, BitDepth::B18, BitDepth::B24 => $true_color = true,
                BitDepth::B2, BitDepth::B4, BitDepth::B8 => $index = true,
                default => throw FormatSpecException::noLayout($pixel_format, $bit_depth),
            };
        } elseif ($bit_depth !== BitDepth::B1) {
            throw FormatSpecException::noLayout($pixel_format, $bit_depth);
        }

        $colored = $true_color || $with_alpha;
        $paged = $pixel_format === PixelFormat::MONO_VERTICAL_PAGE;
        $planar = $pixel_format === PixelFormat::PLANAR;

        $unused = [
            'bit order (bit_order)' => $colored && ! is_null($bit_order),
            'byte order (endianness)' => ! $true_color && ! is_null($endianness),
            'page axis (page_axis)' => ! $paged && ! is_null($page_axis),
            'palette (palette)' => ! ($index || $planar) && ! is_null($palette),
            'channel order (channel_order)' => ! $colored && ! is_null($channel_order),
            'alpha kind (alpha)' => ! $with_alpha && ! is_null($alpha),
        ];
        foreach ($unused as $part => $given) {
            if ($given) {
                throw FormatSpecException::partNotUsed($part, self::kind($pixel_format, $bit_depth, ! is_null($palette)));
            }
        }

        if ($planar && is_null($palette)) {
            throw FormatSpecException::paletteMissing();
        }
        if (! is_null($channel_order) && $channel_order->hasAlpha() !== $with_alpha) {
            throw FormatSpecException::channelOrderNotOfDepth($channel_order, $bit_depth);
        }
        if ($page_axis === PageAxis::HORIZONTAL) {
            throw FormatSpecException::pagesAcross();
        }
        if ($endianness === Endianness::LSB && $bit_depth !== BitDepth::B16) {
            throw FormatSpecException::byteOrderWithoutEffect($bit_depth);
        }
        if ($index && $bit_depth === BitDepth::B8 && $bit_order === BitOrder::LSB_FIRST) {
            throw FormatSpecException::bitOrderWithoutEffect();
        }
        if (! is_null($palette)) {
            $index ? self::checkIndexPalette($palette, $bit_depth) : self::checkPlanarPalette($palette);
        }

        $this->pixel_format = $pixel_format;
        $this->bit_depth = $bit_depth;
        $this->scan_direction = $scan_direction;
        $this->bit_order = $colored ? null : ($bit_order ?? ($paged ? BitOrder::LSB_FIRST : BitOrder::MSB_FIRST));
        $this->endianness = $true_color ? ($endianness ?? Endianness::MSB) : null;
        $this->page_axis = $paged ? ($page_axis ?? PageAxis::VERTICAL) : null;
        $this->palette = $palette;
        $this->channel_order = $colored ? ($channel_order ?? ($with_alpha ? ChannelOrder::RGBA : ChannelOrder::RGB)) : null;
        $this->alpha = $with_alpha ? ($alpha ?? AlphaKind::STRAIGHT) : null;
    }

    /** B G R A, one byte each, the color already multiplied by the alpha. */
    public static function bgra8Premultiplied(): self
    {
        return self::fourBytes(ChannelOrder::BGRA, AlphaKind::PREMULTIPLIED);
    }

    /** R G B A, one byte each, the color already multiplied by the alpha. */
    public static function rgba8Premultiplied(): self
    {
        return self::fourBytes(ChannelOrder::RGBA, AlphaKind::PREMULTIPLIED);
    }

    /** B G R A, one byte each, the color as it is whatever the alpha. */
    public static function bgra8Straight(): self
    {
        return self::fourBytes(ChannelOrder::BGRA, AlphaKind::STRAIGHT);
    }

    /** R G B A, one byte each, the color as it is whatever the alpha. */
    public static function rgba8Straight(): self
    {
        return self::fourBytes(ChannelOrder::RGBA, AlphaKind::STRAIGHT);
    }

    /**
     * The format a name stands for: 'bgra-premultiplied', 'rgba-premultiplied', 'bgra-straight' or 'rgba-straight'.
     *
     * @throws FormatSpecException For any other name.
     */
    public static function named(string $name): self
    {
        return match ($name) {
            'bgra-premultiplied' => self::bgra8Premultiplied(),
            'rgba-premultiplied' => self::rgba8Premultiplied(),
            'bgra-straight' => self::bgra8Straight(),
            'rgba-straight' => self::rgba8Straight(),
            default => throw FormatSpecException::unknownName($name, ['bgra-premultiplied', 'rgba-premultiplied', 'bgra-straight', 'rgba-straight']),
        };
    }

    /** Whether both describe the same bytes. */
    public function equals(FormatSpec $other): bool
    {
        return $this->key() === $other->key();
    }

    /** The same string for two specs that are equal, and for no two that are not. For an array key. */
    public function key(): string
    {
        $inks = [];
        foreach ($this->palette?->channels ?? [] as $position => $channel) {
            $inks[] = $channel->color.':'.(int) $channel->inverted.':'.($channel->code ?? $position);
        }

        return implode('|', [
            $this->pixel_format->value,
            $this->bit_depth->value,
            $this->scan_direction->value,
            $this->bit_order?->value,
            $this->endianness?->value,
            $this->page_axis?->value,
            $this->channel_order?->value,
            $this->alpha?->value,
            implode(',', $inks),
        ]);
    }

    /**
     * The format in words, for a message: "16-bit rows, high byte first". The channel order RGB and the scan from top
     * to bottom go unsaid; two specs that are not equal are never put in the same words.
     */
    public function describe(): string
    {
        $words = [self::kind($this->pixel_format, $this->bit_depth, ! is_null($this->palette))];

        if (! is_null($this->channel_order) && $this->channel_order !== ChannelOrder::RGB) {
            $words[] = $this->channel_order->name;
        }
        if (! is_null($this->alpha)) {
            $words[] = "{$this->alpha->value} alpha";
        }
        if (! is_null($this->endianness)) {
            $words[] = $this->endianness === Endianness::MSB ? 'high byte first' : 'low byte first';
        }
        if (! is_null($this->bit_order)) {
            $words[] = $this->bit_order === BitOrder::MSB_FIRST ? 'high bit first' : 'low bit first';
        }
        if (! is_null($this->palette)) {
            $words[] = $this->describeInks($this->palette);
        }
        if ($this->scan_direction === ScanDirection::BOTTOM_TO_TOP) {
            $words[] = 'bottom row first';
        }

        return implode(', ', $words);
    }

    /**
     * The columns and rows of the smallest group of pixels its bytes can address: a byte of 1-bit rows holds 8 columns,
     * a byte of vertical pages 8 rows, and so on. A rect that is written or sent has to cover whole groups.
     *
     * @return array{int, int} Columns, rows.
     */
    public function granularity(): array
    {
        return match ($this->pixel_format) {
            PixelFormat::MONO_VERTICAL_PAGE => [1, 8],
            PixelFormat::MONO_HORIZONTAL, PixelFormat::PLANAR => [8, 1],
            PixelFormat::ROW_MAJOR => match ($this->bit_depth) {
                BitDepth::B2 => [4, 1],
                BitDepth::B4, BitDepth::B12 => [2, 1],
                default => [1, 1],
            },
        };
    }

    /**
     * The bytes that hold $columns pixels of one stored row. A stored row of vertical pages is one page. The byte
     * offset of an aligned column x in its stored row is rowBytes(x).
     *
     * @param int $columns A whole number of column units, from granularity().
     *
     * @throws FormatSpecException When $columns is negative or not a whole number of column units.
     */
    public function rowBytes(int $columns): int
    {
        if ($columns < 0) {
            throw FormatSpecException::columnsNegative($columns);
        }

        $unit = $this->granularity()[0];
        if ($columns % $unit !== 0) {
            throw FormatSpecException::columnsNotWhole($columns, $unit, $this->describe());
        }

        return match ($this->pixel_format) {
            PixelFormat::MONO_VERTICAL_PAGE => $columns,
            PixelFormat::MONO_HORIZONTAL, PixelFormat::PLANAR => intdiv($columns, 8),
            PixelFormat::ROW_MAJOR => match ($this->bit_depth) {
                BitDepth::B18 => $columns * 3,
                default => intdiv($columns * $this->bit_depth->value, 8),
            },
        };
    }

    private static function fourBytes(ChannelOrder $channel_order, AlphaKind $alpha): self
    {
        return new self(PixelFormat::ROW_MAJOR, BitDepth::B32, channel_order: $channel_order, alpha: $alpha);
    }

    /**
     * The inks of rows of index codes: no more of them than the bit depth has codes, none inverted, and each with a
     * code, its own or its position, that fits the bit depth and is no other ink's.
     *
     * @throws FormatSpecException Naming the part and the ink's position.
     */
    private static function checkIndexPalette(ChannelPalette $palette, BitDepth $bit_depth): void
    {
        $codes = 1 << $bit_depth->value;
        if ($palette->count() > $codes) {
            throw FormatSpecException::tooManyInks($palette->count(), $bit_depth, $codes);
        }

        $taken = [];
        foreach ($palette->channels as $position => $channel) {
            if ($channel->inverted) {
                throw FormatSpecException::invertedOutsidePlanes($position);
            }
            $code = $channel->code ?? $position;
            if ($code < 0 || $code >= $codes) {
                throw FormatSpecException::codeDoesNotFit($position, $code, $bit_depth, $codes);
            }
            if (isset($taken[$code])) {
                throw FormatSpecException::codeTaken($position, $code, $taken[$code]);
            }
            $taken[$code] = $position;
        }
    }

    /**
     * The inks of planes: a plane is found by its position, so no ink declares a code.
     *
     * @throws FormatSpecException Naming the part and the ink's position.
     */
    private static function checkPlanarPalette(ChannelPalette $palette): void
    {
        foreach ($palette->channels as $position => $channel) {
            if (! is_null($channel->code)) {
                throw FormatSpecException::codeInPlanes($position);
            }
        }
    }

    /** What the pixel format and the bit depth are, in words. */
    private static function kind(PixelFormat $pixel_format, BitDepth $bit_depth, bool $has_palette): string
    {
        return match ($pixel_format) {
            PixelFormat::MONO_HORIZONTAL => '1-bit rows',
            PixelFormat::MONO_VERTICAL_PAGE => '1-bit vertical pages',
            PixelFormat::PLANAR => '1-bit planes',
            PixelFormat::ROW_MAJOR => match (true) {
                $bit_depth->value > BitDepth::B8->value => "{$bit_depth->value}-bit rows",
                $has_palette => "{$bit_depth->value}-bit rows of ink codes",
                default => "{$bit_depth->value}-bit rows of gray levels",
            },
        };
    }

    /** The inks in palette order: in index rows each with its code, in planes with whether its plane stores it as 0. */
    private function describeInks(ChannelPalette $palette): string
    {
        $inks = [];
        $codes = $palette->codes();
        foreach ($palette->channels as $position => $channel) {
            $ink = strtolower(EInkColor::tryFrom($channel->color)?->name ?? "color {$channel->color}");
            $notes = [];
            if ($this->pixel_format !== PixelFormat::PLANAR) {
                $notes[] = "code {$codes[$position]}";
            }
            if ($channel->inverted) {
                $notes[] = 'stored as 0';
            }
            $inks[] = $notes === [] ? $ink : "{$ink} (".implode(', ', $notes).')';
        }

        return 'inks '.implode(', ', $inks);
    }
}
