<?php

namespace Surface\Typography\Drivers\PHP;

use Surface\Contracts\Typography\TypographyException;

/**
 * One glyph's image at one strike, put together by the steps of ext-letters' bundle page on bitmap strikes: found
 * through the strike's index subtables, its metrics read, then its rows, a byte a pixel, each pixel's value as the
 * font has it, a composite's components ORed in at their offsets in pixels. A row of packed pixels is opened into a
 * byte a pixel with strtr() over a table of every byte's pixels, and ORed in as a string, so no pixel is visited in
 * PHP.
 */
final class PHPSbitImage
{
    /** @var array<int, array<string, string>> bit depth => each byte => its pixels, a byte each */
    private static array $open = [];

    private int $array;

    private int $ranges;

    private int $depth;

    /** @var array{height: int, width: int, bearingX: int, bearingY: int} */
    private array $metrics = ['height' => 0, 'width' => 0, 'bearingX' => 0, 'bearingY' => 0];

    private bool $metricsLoaded = false;

    private bool $allocated = false;

    private int $width = 0;

    private int $rows = 0;

    /** @var list<string> each row of the image, a byte a pixel */
    private array $image = [];

    public function __construct(
        private readonly PHPSbit $sbit,
        private readonly int $strike,
        private readonly int $glyph,
    ) {}

    /**
     * @return array{width: int, height: int, left: int, top: int, full: int, pixels: string}|null
     *
     * @throws TypographyException When the image does not hold what is read from it, or is in color.
     */
    public function load(): ?array
    {
        $eblc = $this->sbit->eblc;
        $at = 8 + 48 * $this->strike;
        if ($at + 3 * 4 + 34 + 1 > $eblc->length) {
            $this->bad('strike lies past the location table');
        }
        $this->array = $eblc->u32($at);
        $this->ranges = $eblc->u32($at + 8);
        $this->depth = $eblc->u8($at + 46);
        if ($this->array > $eblc->length || $this->ranges > intdiv($eblc->length - $this->array, 8)) {
            $this->bad('strike\'s index array lies past the location table');
        }
        $this->image($this->glyph, 0, 0, 0);
        if (! $this->allocated || $this->width === 0 || $this->rows === 0) {
            return null;
        }

        return [
            'width' => $this->width,
            'height' => $this->rows,
            'left' => $this->metrics['bearingX'],
            'top' => -$this->metrics['bearingY'],
            'full' => (1 << $this->depth) - 1,
            'pixels' => implode('', $this->image),
        ];
    }

    /** The glyph's image found through the strike's index subtables; a glyph with none is missing, and refused as a component. */
    private function image(int $glyph, int $x, int $y, int $depth): void
    {
        if ($depth > 100) {
            $this->bad('nests its components more than 100 deep');
        }
        $eblc = $this->sbit->eblc;
        $start = null;
        $record = $this->array;
        for ($r = 0; $r < $this->ranges; $r++, $record += 8) {
            if ($glyph >= $eblc->u16($record) && $glyph <= $eblc->u16($record + 2)) {
                $start = $eblc->u16($record);
                break;
            }
        }
        $found = is_null($start) ? null : $this->find($eblc->u32($record + 4), $glyph, $start);
        if (is_null($found)) {
            if ($depth > 0) {
                $this->bad('names a component the strike has no image for');
            }
            if (! $this->sbit->hmtx) {
                throw new TypographyException("Glyph {$glyph} has no image in its strike, and the face no 'hmtx' to give it as an empty glyph.");
            }
            $this->width = 0;
            $this->rows = 0;

            return;
        }
        [$format, $imageStart, $imageSize] = $found;
        $this->bitmap($format, $imageStart, $imageSize, $x, $y, $depth);
    }

    /**
     * Where the glyph's image lies in the data table, through the index subtable at $offset from the array: its image
     * format, start and length; null when the subtable has no image for it.
     *
     * @return array{int, int, int}|null
     */
    private function find(int $offset, int $glyph, int $start): ?array
    {
        $eblc = $this->sbit->eblc;
        if ($offset > $eblc->length - $this->array) {
            $this->bad('has an index subtable past the location table');
        }
        $sub = $eblc->from($this->array + $offset);
        if ($sub->length < 8) {
            return null;
        }
        $index = $sub->u16(0);
        $format = $sub->u16(2);
        $imageOffset = $sub->u32(4);
        $at = 8;
        switch ($index) {
            case 1:
            case 3:
                $step = $index === 1 ? 4 : 2;
                $a = $sub->uint($at + $step * ($glyph - $start), $step);
                $b = $sub->uint($at + $step * ($glyph - $start) + $step, $step);
                if (is_null($a) || is_null($b) || $a === $b) {
                    return null;
                }
                break;
            case 2:
                if (! $sub->fits($at, 12)) {
                    return null;
                }
                $size = $sub->u32($at);
                $at += 4;
                $this->readMetrics($sub, $at, true);
                $a = $size * ($glyph - $start);
                $b = $a + $size;
                break;
            case 4:
                $count = $sub->u32($at);
                if (is_null($count)) {
                    return null;
                }
                $at += 4;
                if ($sub->length - $at < 4 || $count > intdiv($sub->length - $at, 4) - 1) {
                    return null;
                }
                for ($m = 0; $m < $count; $m++, $at += 4) {
                    if ($sub->u16($at) === $glyph) {
                        break;
                    }
                }
                if ($m >= $count) {
                    return null;
                }
                $a = $sub->u16($at + 2);
                $b = $sub->u16($at + 6);
                break;
            case 5:
            case 19:
                if (! $sub->fits($at, 16)) {
                    return null;
                }
                $size = $sub->u32($at);
                $at += 4;
                $this->readMetrics($sub, $at, true);
                $count = $sub->u32($at);
                $at += 4;
                if ($count > intdiv($sub->length - $at, 2)) {
                    return null;
                }
                for ($m = 0; $m < $count; $m++, $at += 2) {
                    if ($sub->u16($at) === $glyph) {
                        break;
                    }
                }
                if ($m >= $count) {
                    return null;
                }
                $a = $size * $m;
                $b = $a + $size;
                break;
            default:
                return null;
        }
        if ($a > $b) {
            return null;
        }

        return [$format, $imageOffset + $a, $b - $a];
    }

    /** An image's metrics, then its pixels by its format. */
    private function bitmap(int $format, int $start, int $size, int $x, int $y, int $depth): void
    {
        $ebdt = $this->sbit->ebdt;
        if ($size === 0 || $start + $size > $ebdt->length) {
            $this->bad('lies outside the data table');
        }
        $data = $ebdt->sub($start, $size);
        $at = 0;
        $metrics = match ($format) {
            1, 2, 8, 17 => $this->readMetrics($data, $at, false),
            6, 7, 9, 18 => $this->readMetrics($data, $at, true),
            default => true,
        };
        if (! $metrics) {
            $this->bad('ends inside its metrics');
        }
        if (in_array($format, [17, 18, 19], true)) {
            throw new TypographyException("Glyph {$this->glyph}'s bitmap is a PNG image (format {$format}), which a face reads in stage 11.");
        }
        if (! in_array($format, [1, 2, 5, 6, 7, 8, 9], true)) {
            throw new TypographyException("Glyph {$this->glyph}'s bitmap is in image format {$format}, which is not one of OpenType's.");
        }
        if ($format === 8) {
            if ($data->length - $at < 1) {
                $this->bad('ends inside its components');
            }
            $at++;
        }
        if (! $this->allocated) {
            $this->allocate();
        }
        match ($format) {
            1, 6 => $this->pixels($data, $at, $x, $y, true),
            2, 7 => $this->pixels($data, $at, $x, $y, $this->byteSized($data, $at)),
            5 => $this->pixels($data, $at, $x, $y, false),
            default => $this->compound($data, $at, $x, $y, $depth),
        };
    }

    /** Whether a format 2 or 7 image is as long as a byte-aligned one and not a bit-aligned one, which is read byte-aligned. */
    private function byteSized(PHPFontBytes $data, int $at): bool
    {
        $bitSize = ($this->metrics['width'] * $this->metrics['height'] + 7) >> 3;
        $byteSize = $this->metrics['height'] * (($this->metrics['width'] + 7) >> 3);

        return $bitSize < $byteSize && $byteSize === $data->length - $at;
    }

    /** Small metrics, or big ones, whose vertical three are not read: false when the bytes do not hold them. */
    private function readMetrics(PHPFontBytes $data, int &$at, bool $big): bool
    {
        if (! $data->fits($at, $big ? 8 : 5)) {
            return false;
        }
        $this->metrics = [
            'height' => $data->u8($at),
            'width' => $data->u8($at + 1),
            'bearingX' => $data->i8($at + 2),
            'bearingY' => $data->i8($at + 3),
        ];
        $at += $big ? 8 : 5;
        $this->metricsLoaded = true;

        return true;
    }

    /** The image's rows, of no pixels, at the glyph's metrics; made only when it has a pixel. */
    private function allocate(): void
    {
        if (! $this->metricsLoaded) {
            $this->bad('has no metrics in its strike or its image');
        }
        if ($this->depth === 32) {
            throw new TypographyException("Glyph {$this->glyph}'s bitmap is in color, 32 bits a pixel, which a face reads in stage 11.");
        }
        if (! in_array($this->depth, [1, 2, 4, 8], true)) {
            throw new TypographyException("Glyph {$this->glyph}'s strike has a bit depth of {$this->depth}, not 1, 2, 4 or 8.");
        }
        $this->width = $this->metrics['width'];
        $this->rows = $this->metrics['height'];
        if ($this->width === 0 || $this->rows === 0) {
            return;
        }
        $this->image = array_fill(0, $this->rows, str_repeat("\0", $this->width));
        $this->allocated = true;
    }

    /** An image's pixels ORed into the glyph's at (x, y): each row from a byte, or the pixels bit after bit. */
    private function pixels(PHPFontBytes $data, int $at, int $x, int $y, bool $aligned): void
    {
        $width = $this->metrics['width'];
        $height = $this->metrics['height'];
        if ($aligned && ! $this->allocated) {
            return;
        }
        if ($x < 0 || $x + $width > $this->width || $y < 0 || $y + $height > $this->rows) {
            $this->bad('places an image outside the glyph\'s');
        }
        $rowBytes = ($width * $this->depth + 7) >> 3;
        $need = $aligned ? $rowBytes * $height : ($width * $this->depth * $height + 7) >> 3;
        if ($need > $data->length - $at) {
            $this->bad('ends before its image\'s bytes do');
        }
        if ($width === 0 || $height === 0) {
            return;
        }
        $open = self::open($this->depth);
        $run = $aligned ? '' : strtr($data->raw($at, $need), $open);
        for ($r = 0; $r < $height; $r++) {
            $row = $aligned ? substr(strtr($data->raw($at + $r * $rowBytes, $rowBytes), $open), 0, $width) : substr($run, $r * $width, $width);
            $line = $this->image[$y + $r];
            $this->image[$y + $r] = substr_replace($line, substr($line, $x, $width) | $row, $x, $width);
        }
    }

    /** A composite's components, each placed at its offset in pixels; the glyph's own metrics kept. */
    private function compound(PHPFontBytes $data, int $at, int $x, int $y, int $depth): void
    {
        $kept = $this->metrics;
        $count = $data->u16($at);
        if (is_null($count) || 4 * $count > $data->length - $at - 2) {
            $this->bad('lists more components than it holds');
        }
        $at += 2;
        for ($i = 0; $i < $count; $i++, $at += 4) {
            $this->image($data->u16($at), $x + $data->i8($at + 2), $y + $data->i8($at + 3), $depth + 1);
        }
        $this->metrics = ['height' => $this->rows & 0xFF, 'width' => $this->width & 0xFF] + $kept;
    }

    /** Each byte's pixels at a bit depth, a byte each, first pixel in the high bits. */
    private static function open(int $depth): array
    {
        if (! isset(self::$open[$depth])) {
            $mask = (1 << $depth) - 1;
            $table = [];
            for ($byte = 0; $byte < 256; $byte++) {
                $pixels = '';
                for ($shift = 8 - $depth; $shift >= 0; $shift -= $depth) {
                    $pixels .= chr(($byte >> $shift) & $mask);
                }
                $table[chr($byte)] = $pixels;
            }
            self::$open[$depth] = $table;
        }

        return self::$open[$depth];
    }

    /** @throws TypographyException always */
    private function bad(string $why): never
    {
        throw new TypographyException("Glyph {$this->glyph}'s bitmap {$why}.");
    }
}
