<?php

namespace Surface\Typography\Drivers\PHP;

use FFI\CData;
use Surface\Contracts\Typography\TypographyException;

/**
 * OpenType 'CFF ' and 'CFF2' table reader (INDEX, DICT, FontMatrix, FDArray/FDSelect, charset) and the placing of a
 * glyph's points through its matrices, matching ext-letters' src/cff.c bit for bit.
 */
final class PHPCff
{
    /** The most points an outline holds, as many as its 16-bit contour ends can number. */
    private const int POINTS_MAX = 32767;

    /** The Private DICT's initialRandomSeed for 0. */
    private const int SEED = 987654321;

    /** A wide integer's limb: 30 bits, so two multiplied with a carry stay inside 64. */
    private const int LIMB_BITS = 30;

    private const int LIMB_MASK = 0x3FFFFFFF;

    /**
     * @param array{count: int, offSize: int, offsets: ?PHPFontBytes, data: ?PHPFontBytes} $global
     * @param array{count: int, offSize: int, offsets: ?PHPFontBytes, data: ?PHPFontBytes} $charstrings
     * @param array{set: bool, m: list<int>, u: int} $matrix
     * @param list<array{subrs: array{count: int, offSize: int, offsets: ?PHPFontBytes, data: ?PHPFontBytes}, seed: int, vsindex: int, matrix: array{set: bool, m: list<int>, u: int}}> $fds
     * @param ?CData $charset uint16_t, each glyph's SID; null for CFF2
     */
    private function __construct(
        private readonly bool $cff2,
        private readonly bool $cid,
        private readonly string $owner,
        private readonly int $unitsPerEm,
        private readonly int $maxstack,
        private readonly array $global,
        private readonly array $charstrings,
        private readonly array $matrix,
        private readonly array $fds,
        private readonly bool $hasFdselect,
        private readonly int $fdselectFormat,
        private readonly ?PHPFontBytes $fdselect,
        private readonly ?CData $charset,
        private readonly ?PHPItemVariationStore $ivs,
    ) {}

    /**
     * Reads the face's 'CFF2' table, or its 'CFF ' table when it has no 'CFF2'; null when it has neither.
     *
     * @throws TypographyException When the table does not hold what it says.
     */
    public static function read(PHPSfnt $sfnt, int $unitsPerEm, int $axes, int $glyphs): ?self
    {
        $t = $sfnt->table('CFF2');
        $owner = 'CFF2';
        if (is_null($t)) {
            $t = $sfnt->table('CFF ');
            $owner = 'CFF ';
            if (is_null($t)) {
                return null;
            }
        }
        $cff2 = $owner === 'CFF2';
        $maxstack = $cff2 ? 513 : 48;
        $major = $t->u8(0);
        $header = $t->u8(2);
        if (is_null($major) || is_null($header)) {
            throw new TypographyException("The '{$owner}' table is {$t->length} bytes, short of its header.");
        }
        if ($cff2) {
            $length = $t->u16(3);
            $topBytes = ($major !== 2 || $header < 5 || is_null($length)) ? null : $t->sub($header, $length);
            if (is_null($topBytes)) {
                throw new TypographyException("The '{$owner}' table's header is not version 2 with at least 5 bytes and a Top DICT inside the table.");
            }
            $at = $header + $length;
        } else {
            $offSize = $t->u8(3);
            if ($major !== 1 || $header < 4 || is_null($offSize) || $offSize < 1 || $offSize > 4) {
                throw new TypographyException("The '{$owner}' table's header is not version 1 with at least 4 bytes and an offset size of 1 to 4.");
            }
            $at = 0;
            $names = self::readIndex($t, $header, false, $owner, 'Name', $at);
            $tops = self::readIndex($t, $at, false, $owner, 'Top DICT', $at);
            self::readIndex($t, $at, false, $owner, 'String', $at);
            if ($names['count'] !== 1 || $tops['count'] !== 1) {
                throw new TypographyException("The '{$owner}' table holds {$names['count']} fonts and {$tops['count']} Top DICTs; an OpenType font holds one of each.");
            }
            $topBytes = self::indexGet($tops, 0);
        }
        $global = self::readIndex($t, $at, $cff2, $owner, 'Global Subr', $at);
        $top = self::readDict($cff2, $owner, 'Top DICT', $topBytes, false, $maxstack);
        if ($top['charstrings'] < 0) {
            throw new TypographyException("The '{$owner}' table's Top DICT has no CharStrings.");
        }
        $charstrings = self::readIndex($t, $top['charstrings'], $cff2, $owner, 'CharStrings', $at);
        if ($charstrings['count'] !== $glyphs) {
            throw new TypographyException("The '{$owner}' table's CharStrings INDEX holds {$charstrings['count']} glyphs; 'maxp' says {$glyphs}.");
        }

        $ivs = null;
        if ($top['vstore'] >= 0) {
            $length = $t->u16($top['vstore']);
            $store = is_null($length) ? null : $t->sub($top['vstore'] + 2, $length);
            if (is_null($store)) {
                throw new TypographyException("The '{$owner}' table's variation store at byte {$top['vstore']} lies past its bytes.");
            }
            $ivs = PHPItemVariationStore::read($store, 0, $axes, $owner);
        }

        $cid = false;
        $fds = [];
        $hasFdselect = false;
        $fdselectFormat = 0;
        $fdselect = null;
        if ($cff2 || $top['ros']) {
            if ($top['fdarray'] < 0) {
                throw new TypographyException("The '{$owner}' table's Top DICT has no FDArray.");
            }
            $fdarray = self::readIndex($t, $top['fdarray'], $cff2, $owner, 'FDArray', $at);
            if ($fdarray['count'] === 0) {
                throw new TypographyException("The '{$owner}' table's FDArray holds no Font DICT.");
            }
            // More than 256 Font DICTs: none of them is read, nor FDSelect, and every glyph takes the Top DICT's
            // matrix and no private dictionary, which a CID-keyed or 'CFF2' Top DICT does not give.
            if ($fdarray['count'] <= 256) {
                $cid = true;
                for ($i = 0; $i < $fdarray['count']; $i++) {
                    $font = self::readDict($cff2, $owner, 'Font DICT', self::indexGet($fdarray, $i), true, $maxstack);
                    $fd = self::readPrivate($cff2, $owner, $maxstack, $ivs, $t, $font['privateSize'], $font['privateOffset'], 'Private DICT of a Font DICT');
                    $fd['matrix'] = $font['matrix'];
                    $fds[] = $fd;
                }
                // 'CFF2' omits FDSelect for one Font DICT, and one it names there is not read.
                if (! $cff2 || $fdarray['count'] > 1) {
                    if ($top['fdselect'] < 0) {
                        throw new TypographyException("The '{$owner}' table's Top DICT has no FDSelect for its {$fdarray['count']} Font DICTs.");
                    }
                    [$fdselectFormat, $fdselect] = self::readFdselect($t, $top['fdselect'], $owner, $glyphs);
                    $hasFdselect = true;
                }
            } else {
                $fds[] = self::readPrivate($cff2, $owner, $maxstack, $ivs, $t, 0, 0, 'Private DICT');
            }
        } else {
            $fd = self::readPrivate($cff2, $owner, $maxstack, $ivs, $t, $top['privateSize'], $top['privateOffset'], 'Private DICT');
            $fds[] = $fd;
        }
        $charset = $cff2 ? null : self::readCharset($t, $top['charset'], $glyphs, $owner);

        return new self(
            $cff2, $cid, $owner, $unitsPerEm, $maxstack,
            $global, $charstrings, $top['matrix'], $fds,
            $hasFdselect, $fdselectFormat, $fdselect, $charset, $ivs,
        );
    }

    /** Whether the face's outlines are its 'CFF2' table's. */
    public function isCff2(): bool
    {
        return $this->cff2;
    }

    /**
     * Loads a glyph's outline into the builder in 26.6 font units, each point put through the glyph's matrices.
     *
     * @param list<int>|null $normalized
     *
     * @throws TypographyException When the glyph's charstring breaks its limits, a point lies too far out for 26.6,
     *                             or the outline holds more points than its contour ends can number.
     */
    public function outline(?array $normalized, int $glyph, PHPOutlineBuilder $out): void
    {
        if ($glyph < 0 || $glyph >= $this->charstrings['count']) {
            throw new TypographyException("Glyph {$glyph} lies past the {$this->charstrings['count']} of the '{$this->owner}' table's CharStrings INDEX.");
        }
        $fdIndex = $this->fdOf($glyph);
        if ($fdIndex >= count($this->fds)) {
            throw new TypographyException("The '{$this->owner}' table's FDSelect gives glyph {$glyph} Font DICT {$fdIndex} of ".count($this->fds).'.');
        }
        $fd = $this->fds[$fdIndex];
        $placing = $this->placingOf($fd);
        PHPCffCharstring::run(
            $this->cff2, $this->maxstack, $this->global, $fd['subrs'],
            $this->charstrings, $this->charset, $this->ivs, $normalized,
            $fd['seed'], $fd['vsindex'], $glyph, self::indexGet($this->charstrings, $glyph), $out,
        );
        $points = $out->points();
        for ($i = 0; $i < $points; $i++) {
            $xy = $this->place($placing, $out->x($i), $out->y($i));
            if (is_null($xy)) {
                throw new TypographyException("Glyph {$glyph}'s point {$i} lies too far out for 26.6.");
            }
            if ($i >= self::POINTS_MAX) {
                throw new TypographyException('Glyph '.$glyph.' has more than '.self::POINTS_MAX." points, the most an outline's 16-bit contour ends can number.");
            }
            $out->setXY($i, $xy[0], $xy[1]);
        }
    }

    /** @param array{count: int, offSize: int, offsets: ?PHPFontBytes, data: ?PHPFontBytes} $index */
    public static function indexGet(array $index, int $i): PHPFontBytes
    {
        $a = $index['offsets']->uint($i * $index['offSize'], $index['offSize']);
        $b = $index['offsets']->uint(($i + 1) * $index['offSize'], $index['offSize']);

        return $index['data']->sub($a - 1, $b - $a);
    }

    /** @return array{count: int, offSize: int, offsets: ?PHPFontBytes, data: ?PHPFontBytes} */
    private static function readIndex(PHPFontBytes $t, int $at, bool $cff2, string $owner, string $name, int &$end): array
    {
        $head = $cff2 ? 4 : 2;
        $count = $t->uint($at, $head);
        if (is_null($count)) {
            throw new TypographyException("The '{$owner}' table's {$name} INDEX at byte {$at} lies past its {$t->length} bytes.");
        }
        if ($count === 0) {
            $end = $at + $head;

            return ['count' => 0, 'offSize' => 0, 'offsets' => null, 'data' => null];
        }
        $offSize = $t->u8($at + $head);
        if (is_null($offSize) || $offSize < 1 || $offSize > 4) {
            throw new TypographyException("The '{$owner}' table's {$name} INDEX at byte {$at} has no offset size of 1 to 4.");
        }
        $offsetsAt = $at + $head + 1;
        $offsets = $t->sub($offsetsAt, ($count + 1) * $offSize);
        if (is_null($offsets)) {
            throw new TypographyException("The '{$owner}' table's {$name} INDEX of {$count} elements has offsets past its bytes.");
        }
        $last = 1;
        for ($i = 0; $i <= $count; $i++) {
            $o = $offsets->uint($i * $offSize, $offSize);
            if (($i === 0 && $o !== 1) || $o < $last) {
                throw new TypographyException("The '{$owner}' table's {$name} INDEX offset {$i} is {$o}; the first is 1 and none goes back.");
            }
            $last = $o;
        }
        $data = $t->sub($offsetsAt + $offsets->length, $last - 1);
        if (is_null($data)) {
            $need = $last - 1;
            throw new TypographyException("The '{$owner}' table's {$name} INDEX holds {$need} bytes of data past the table's {$t->length}.");
        }
        $end = $offsetsAt + $offsets->length + $data->length;

        return ['count' => $count, 'offSize' => $offSize, 'offsets' => $offsets, 'data' => $data];
    }

    /** @return list<int> */
    private static function tens(): array
    {
        return [1, 10, 100, 1000, 10000, 100000, 1000000, 10000000, 100000000, 1000000000];
    }

    private static function checkReal(PHPFontBytes $bytes, int $at, string $owner, string $name): int
    {
        $stage = 0;
        $digits = 0;
        for ($p = $at + 1; ; $p++) {
            $b = $bytes->u8($p);
            if (is_null($b)) {
                throw new TypographyException("The '{$owner}' table's {$name} has a real number at byte {$at} that runs past its end.");
            }
            for ($half = 0; $half < 2; $half++) {
                $nib = $half === 1 ? ($b & 0xF) : ($b >> 4);
                if ($nib <= 9) {
                    if ($stage <= 2) {
                        $digits++;
                        $stage = $stage === 0 ? 1 : $stage;
                    } else {
                        $stage = 4;
                    }
                } elseif ($nib === 0xA) {
                    if ($stage > 1) {
                        throw new TypographyException("The '{$owner}' table's {$name} has a real number at byte {$at} that is not one.");
                    }
                    $stage = 2;
                } elseif ($nib === 0xB || $nib === 0xC) {
                    if ($stage > 2 || $digits === 0) {
                        throw new TypographyException("The '{$owner}' table's {$name} has a real number at byte {$at} that is not one.");
                    }
                    $stage = 3;
                } elseif ($nib === 0xE) {
                    if ($stage !== 0) {
                        throw new TypographyException("The '{$owner}' table's {$name} has a real number at byte {$at} that is not one.");
                    }
                    $stage = 1;
                } elseif ($nib === 0xF) {
                    if ($stage === 3 || $digits === 0) {
                        throw new TypographyException("The '{$owner}' table's {$name} has a real number at byte {$at} that is not one.");
                    }

                    return $p + 1;
                } else {
                    throw new TypographyException("The '{$owner}' table's {$name} has a real number at byte {$at} that is not one.");
                }
            }
        }
    }

    /** @param list<array{kind: int, value: int, at: int}> $ops */
    private static function dictNext(PHPFontBytes $bytes, int &$at, array &$ops, int $limit, string $owner, string $name): int
    {
        while ($at < $bytes->length) {
            $b = $bytes->u8($at);
            if ($b === 31 || $b === 255) {
                throw new TypographyException("The '{$owner}' table's {$name} holds byte {$b} at byte {$at}, which DICTs reserve.");
            }
            if ($b < 28) {
                if ($b === 12) {
                    $b1 = $bytes->u8($at + 1);
                    if (is_null($b1)) {
                        throw new TypographyException("The '{$owner}' table's {$name} ends inside an operator.");
                    }
                    $at += 2;

                    return 0x100 | $b1;
                }
                $at++;

                return $b;
            }
            if (count($ops) === $limit) {
                throw new TypographyException("The '{$owner}' table's {$name} gives an operator more than {$limit} operands.");
            }
            $start = $at;
            if ($b === 28) {
                $v = $bytes->i16($at + 1);
                if (is_null($v)) {
                    throw new TypographyException("The '{$owner}' table's {$name} ends inside the number at byte {$at}.");
                }
                $ops[] = ['kind' => 0, 'value' => $v, 'at' => $start];
                $at += 3;
            } elseif ($b === 29) {
                $v = $bytes->i32($at + 1);
                if (is_null($v)) {
                    throw new TypographyException("The '{$owner}' table's {$name} ends inside the number at byte {$at}.");
                }
                $ops[] = ['kind' => 0, 'value' => $v, 'at' => $start];
                $at += 5;
            } elseif ($b === 30) {
                $at = self::checkReal($bytes, $start, $owner, $name);
                $ops[] = ['kind' => 1, 'value' => 0, 'at' => $start];
            } elseif ($b <= 246) {
                $ops[] = ['kind' => 0, 'value' => $b - 139, 'at' => $start];
                $at++;
            } else {
                $b1 = $bytes->u8($at + 1);
                if (is_null($b1)) {
                    throw new TypographyException("The '{$owner}' table's {$name} ends inside the number at byte {$at}.");
                }
                $v = $b <= 250 ? ($b - 247) * 256 + $b1 + 108 : -($b - 251) * 256 - $b1 - 108;
                $ops[] = ['kind' => 0, 'value' => $v, 'at' => $start];
                $at += 2;
            }
        }
        if ($ops !== []) {
            throw new TypographyException("The '{$owner}' table's {$name} ends with ".count($ops).' operands no operator takes.');
        }

        return -1;
    }

    private static function parseReal(PHPFontBytes $s, int $at, bool $withScaling, int &$scaling): int
    {
        $tens = self::tens();
        $p = $at;
        $phase = 4;
        $nib = 0;
        $result = 0;
        $number = 0;
        $exponent = 0;
        $exponentAdd = 0;
        $integerLength = 0;
        $fractionLength = 0;
        $sign = false;
        $exponentSign = false;
        $overflow = false;
        if ($withScaling) {
            $scaling = 0;
        }
        for (;;) {
            if ($phase !== 0) {
                $p++;
            }
            $nib = ($s->u8($p) >> $phase) & 0xF;
            $phase = 4 - $phase;
            if ($nib === 0xE) {
                $sign = true;
            } elseif ($nib > 9) {
                break;
            } elseif ($number >= 0xCCCCCCC) {
                $exponentAdd++;
            } elseif ($nib !== 0 || $number !== 0) {
                $integerLength++;
                $number = $number * 10 + $nib;
            }
        }
        if ($nib === 0xA) {
            for (;;) {
                if ($phase !== 0) {
                    $p++;
                }
                $nib = ($s->u8($p) >> $phase) & 0xF;
                $phase = 4 - $phase;
                if ($nib >= 10) {
                    break;
                }
                if ($nib === 0 && $number === 0) {
                    $exponentAdd--;
                } elseif ($number < 0xCCCCCCC && $fractionLength < 9) {
                    $fractionLength++;
                    $number = $number * 10 + $nib;
                }
            }
        }
        if ($nib === 12) {
            $exponentSign = true;
            $nib = 11;
        }
        if ($nib === 11) {
            for (;;) {
                if ($phase !== 0) {
                    $p++;
                }
                $nib = ($s->u8($p) >> $phase) & 0xF;
                $phase = 4 - $phase;
                if ($nib >= 10) {
                    break;
                }
                if ($exponent > 1000) {
                    $overflow = true;
                } else {
                    $exponent = $exponent * 10 + $nib;
                }
            }
            if ($exponentSign) {
                $exponent = -$exponent;
            }
        }
        if ($number === 0) {
            return 0;
        }
        if ($overflow) {
            $result = $exponentSign ? 0 : 0x7FFFFFFF;

            return $sign ? -$result : $result;
        }
        $exponent += $exponentAdd;
        if ($withScaling) {
            $fractionLength += $integerLength;
            $exponent += $integerLength;
            if ($fractionLength <= 5) {
                if ($number > 0x7FFF) {
                    $result = PHPFontBytes::divFix($number, 10);
                    $scaling = $exponent - $fractionLength + 1;
                } else {
                    if ($exponent > 0) {
                        $newFrac = $exponent < 5 ? $exponent : 5;
                        $shift = $newFrac - $fractionLength;
                        if ($shift > 0) {
                            $exponent -= $newFrac;
                            $number *= $tens[$shift];
                            if ($number > 0x7FFF) {
                                $number = intdiv($number, 10);
                                $exponent += 1;
                            }
                        } else {
                            $exponent -= $fractionLength;
                        }
                    } else {
                        $exponent -= $fractionLength;
                    }
                    $result = $number << 16;
                    $scaling = $exponent;
                }
            } elseif (intdiv($number, $tens[$fractionLength - 5]) > 0x7FFF) {
                $result = PHPFontBytes::divFix($number, $tens[$fractionLength - 4]);
                $scaling = $exponent - 4;
            } else {
                $result = PHPFontBytes::divFix($number, $tens[$fractionLength - 5]);
                $scaling = $exponent - 5;
            }
        } else {
            $integerLength += $exponent;
            $fractionLength -= $exponent;
            if ($integerLength > 5) {
                $result = 0x7FFFFFFF;
            } elseif ($integerLength < -5) {
                $result = 0;
            } else {
                if ($integerLength < 0) {
                    $number = intdiv($number, $tens[-$integerLength]);
                    $fractionLength += $integerLength;
                }
                if ($fractionLength === 10) {
                    $number = intdiv($number, 10);
                    $fractionLength -= 1;
                }
                if ($fractionLength > 0) {
                    if (intdiv($number, $tens[$fractionLength]) <= 0x7FFF) {
                        $result = PHPFontBytes::divFix($number, $tens[$fractionLength]);
                    }
                } else {
                    $number *= $tens[-$fractionLength];
                    $result = $number > 0x7FFF ? 0x7FFFFFFF : ($number << 16);
                }
            }
        }

        return $sign ? -$result : $result;
    }

    /** @param array{kind: int, value: int, at: int} $op */
    private static function opNum(PHPFontBytes $bytes, array $op): int
    {
        if ($op['kind'] === 1) {
            $s = 0;

            return self::parseReal($bytes, $op['at'], false, $s) >> 16;
        }
        if ($op['kind'] === 2) {
            return PHPFontBytes::toInt16((((($op['value'] & 0xFFFFFFFF) >> 8) & 0xFFFFFF) + 0x80) >> 8);
        }

        return $op['value'];
    }

    /** @param array{kind: int, value: int, at: int} $op */
    private static function opFixed(PHPFontBytes $bytes, array $op): int
    {
        if ($op['kind'] === 1) {
            $s = 0;

            return self::parseReal($bytes, $op['at'], false, $s);
        }
        if ($op['kind'] === 2) {
            return $op['value'] & 0xFFFFFFFF;
        }
        if ($op['value'] > 0x7FFF) {
            return 0x7FFFFFFF;
        }
        if ($op['value'] < -0x7FFF) {
            return -0x7FFFFFFF;
        }

        return $op['value'] << 16;
    }

    /** @param array{kind: int, value: int, at: int} $op */
    private static function opFixedDynamic(PHPFontBytes $bytes, array $op, int &$scaling): int
    {
        if ($op['kind'] === 1) {
            return self::parseReal($bytes, $op['at'], true, $scaling);
        }
        $number = $op['value'];
        if ($number <= 0x7FFF) {
            $scaling = 0;

            return $number << 16;
        }
        $tens = self::tens();
        $length = 5;
        for (; $length < 10; $length++) {
            if ($number < $tens[$length]) {
                break;
            }
        }
        if (intdiv($number, $tens[$length - 5]) > 0x7FFF) {
            $scaling = $length - 4;

            return PHPFontBytes::divFix($number, $tens[$length - 4]);
        }
        $scaling = $length - 5;

        return PHPFontBytes::divFix($number, $tens[$length - 5]);
    }

    private static function matrixCheck(int $xx, int $yx, int $xy, int $yy): bool
    {
        $val = abs($xx) | abs($xy) | abs($yx) | abs($yy);
        if ($val === 0 || $val > 0x7FFFFFFF) {
            return false;
        }
        $shift = -12;
        for ($v = $val; $v > 1; $v >>= 1) {
            $shift++;
        }
        if ($shift > 0) {
            $xx >>= $shift;
            $xy >>= $shift;
            $yx >>= $shift;
            $yy >>= $shift;
        }

        return 32 * abs($xx * $yy - $xy * $yx) > ($xx * $xx + $xy * $xy + $yx * $yx + $yy * $yy);
    }

    /**
     * @param list<array{kind: int, value: int, at: int}> $ops
     * @return array{set: bool, m: list<int>, u: int}
     */
    private static function parseFontMatrix(PHPFontBytes $bytes, array $ops, string $owner, string $name): array
    {
        if (count($ops) !== 6) {
            throw new TypographyException("The '{$owner}' table's {$name} gives FontMatrix ".count($ops).' operands; it takes 6.');
        }
        $values = [];
        $scalings = [];
        $min = PHP_INT_MAX;
        $max = PHP_INT_MIN;
        for ($i = 0; $i < 6; $i++) {
            $s = 0;
            $v = self::opFixedDynamic($bytes, $ops[$i], $s);
            $values[] = $v;
            $scalings[] = $s;
            if ($v !== 0) {
                $max = max($max, $s);
                $min = min($min, $s);
            }
        }
        $unset = ['set' => false, 'm' => [0, 0, 0, 0, 0, 0], 'u' => 0];
        if ($max < -9 || $max > 0 || $max - $min < 0 || $max - $min > 9) {
            return $unset;
        }
        $tens = self::tens();
        for ($i = 0; $i < 6; $i++) {
            if ($values[$i] === 0) {
                continue;
            }
            $q = $tens[$max - $scalings[$i]];
            $h = $q >> 1;
            $values[$i] = $values[$i] < 0 ? intdiv($values[$i] - $h, $q) : intdiv($values[$i] + $h, $q);
        }
        if (! self::matrixCheck($values[0], $values[1], $values[2], $values[3])) {
            return $unset;
        }

        return ['set' => true, 'm' => $values, 'u' => $tens[-$max]];
    }

    /** @param list<array{kind: int, value: int, at: int}> $ops */
    private static function requireInt(PHPFontBytes $bytes, array $ops, int $i, string $owner, string $name, string $opName): int
    {
        if ($ops[$i]['kind'] === 1) {
            throw new TypographyException("The '{$owner}' table's {$name} gives {$opName} a real number where it takes an integer.");
        }

        return self::opNum($bytes, $ops[$i]);
    }

    /** @param list<array{kind: int, value: int, at: int}> $ops */
    private static function args(array $ops, int $n, string $owner, string $name, string $opName): void
    {
        if (count($ops) !== $n) {
            throw new TypographyException("The '{$owner}' table's {$name} gives {$opName} ".count($ops)." operands; it takes {$n}.");
        }
    }

    /**
     * Reads a Top DICT (`$fontDict` false) or an FDArray Font DICT: where its parts lie, -1 for one it does not
     * name, whether it has ROS, and its matrix. A 'CFF2' Top DICT's maxstack is set in `$maxstack`.
     *
     * @return array{charstrings: int, charset: int, fdarray: int, fdselect: int, vstore: int, privateSize: int, privateOffset: int, ros: bool, matrix: array{set: bool, m: list<int>, u: int}}
     */
    private static function readDict(bool $cff2, string $owner, string $name, PHPFontBytes $bytes, bool $fontDict, int &$maxstack): array
    {
        $dict = [
            'charstrings' => -1,
            'charset' => 0,
            'fdarray' => -1,
            'fdselect' => -1,
            'vstore' => -1,
            'privateSize' => 0,
            'privateOffset' => 0,
            'ros' => false,
            'matrix' => ['set' => false, 'm' => [0, 0, 0, 0, 0, 0], 'u' => 0],
        ];
        $at = 0;
        $ops = [];
        $limit = $cff2 ? 512 : 95;
        while (($op = self::dictNext($bytes, $at, $ops, $limit, $owner, $name)) >= 0) {
            $slot = null;
            $what = '';
            if ($op === 18) {
                self::args($ops, 2, $owner, $name, 'Private');
                $dict['privateSize'] = self::requireInt($bytes, $ops, 0, $owner, $name, 'Private');
                $dict['privateOffset'] = self::requireInt($bytes, $ops, 1, $owner, $name, 'Private');
            } elseif ($op === (0x100 | 7)) {
                $dict['matrix'] = self::parseFontMatrix($bytes, $ops, $owner, $name);
            } elseif (! $fontDict) {
                if ($op === 17) {
                    [$slot, $what] = ['charstrings', 'CharStrings'];
                } elseif ($op === (0x100 | 36)) {
                    [$slot, $what] = ['fdarray', 'FDArray'];
                } elseif ($op === (0x100 | 37)) {
                    [$slot, $what] = ['fdselect', 'FDSelect'];
                } elseif ($op === 15 && ! $cff2) {
                    [$slot, $what] = ['charset', 'charset'];
                } elseif ($op === 24 && $cff2) {
                    [$slot, $what] = ['vstore', 'vstore'];
                } elseif ($op === (0x100 | 6) && ! $cff2) {
                    self::args($ops, 1, $owner, $name, 'CharstringType');
                    $type = self::opNum($bytes, $ops[0]);
                    if ($type !== 2) {
                        throw new TypographyException("The '{$owner}' table's charstrings are type {$type}; it reads type 2.");
                    }
                } elseif ($op === (0x100 | 30) && ! $cff2) {
                    self::args($ops, 3, $owner, $name, 'ROS');
                    $dict['ros'] = true;
                } elseif ($op === 25 && $cff2) {
                    self::args($ops, 1, $owner, $name, 'maxstack');
                    $v = self::requireInt($bytes, $ops, 0, $owner, $name, 'maxstack');
                    if ($v < 1 || $v > 65535) {
                        throw new TypographyException("The '{$owner}' table's maxstack is {$v}; it reads 1 to 65535.");
                    }
                    $maxstack = $v;
                }
            }
            if (! is_null($slot)) {
                self::args($ops, 1, $owner, $name, $what);
                $dict[$slot] = self::requireInt($bytes, $ops, 0, $owner, $name, $what);
                if ($dict[$slot] < 0) {
                    throw new TypographyException("The '{$owner}' table's {$name} gives {$what} byte {$dict[$slot]}.");
                }
            }
            $ops = [];
        }

        return $dict;
    }

    /**
     * Reads the Private DICT of `$size` bytes at `$offset` and its Subrs. Without one, a glyph has no Subrs and the
     * default seed. A 'CFF2' blend is read at the default instance: each blended value is its default's 16.16.
     *
     * @return array{subrs: array{count: int, offSize: int, offsets: ?PHPFontBytes, data: ?PHPFontBytes}, seed: int, vsindex: int, matrix: array{set: bool, m: list<int>, u: int}}
     */
    private static function readPrivate(
        bool $cff2,
        string $owner,
        int $maxstack,
        ?PHPItemVariationStore $ivs,
        PHPFontBytes $t,
        int $size,
        int $offset,
        string $name,
    ): array {
        $fd = [
            'subrs' => ['count' => 0, 'offSize' => 0, 'offsets' => null, 'data' => null],
            'seed' => self::SEED,
            'vsindex' => 0,
            'matrix' => ['set' => false, 'm' => [0, 0, 0, 0, 0, 0], 'u' => 0],
        ];
        if ($size === 0) {
            return $fd;
        }
        $bytes = ($size < 0 || $offset <= 0) ? null : $t->sub($offset, $size);
        if (is_null($bytes)) {
            throw new TypographyException("The '{$owner}' table's {$name} of {$size} bytes at byte {$offset} lies outside its {$t->length} bytes.");
        }
        $at = 0;
        $ops = [];
        $limit = $cff2 ? $maxstack : 96;
        $seed = 0;
        $subrs = 0;
        $blended = false;
        while (($op = self::dictNext($bytes, $at, $ops, $limit, $owner, $name)) >= 0) {
            if ($op === 19) {
                self::args($ops, 1, $owner, $name, 'Subrs');
                $subrs = self::requireInt($bytes, $ops, 0, $owner, $name, 'Subrs');
                if ($subrs <= 0) {
                    throw new TypographyException("The '{$owner}' table's {$name} puts its Subrs at {$subrs}.");
                }
            } elseif ($op === (0x100 | 19) && ! $cff2) {
                self::args($ops, 1, $owner, $name, 'initialRandomSeed');
                $seed = self::opNum($bytes, $ops[0]);
            } elseif ($op === 22 && $cff2) {
                if ($blended) {
                    throw new TypographyException("The '{$owner}' table's {$name} sets vsindex after a blend.");
                }
                self::args($ops, 1, $owner, $name, 'vsindex');
                $v = self::requireInt($bytes, $ops, 0, $owner, $name, 'vsindex');
                if (is_null($ivs) || $v < 0 || $v >= count($ivs->data)) {
                    throw new TypographyException("The '{$owner}' table's {$name} sets vsindex {$v}, which the variation store lacks.");
                }
                $fd['vsindex'] = $v;
            } elseif ($op === 23 && $cff2) {
                if (is_null($ivs)) {
                    throw new TypographyException("The '{$owner}' table's {$name} blends with no variation store.");
                }
                if ($ops === []) {
                    self::args($ops, 1, $owner, $name, 'blend');
                }
                $n = self::requireInt($bytes, $ops, count($ops) - 1, $owner, $name, 'blend');
                $operands = $n < 0 ? PHP_INT_MAX : $n * ($ivs->data[$fd['vsindex']]['regions'] + 1);
                if ($n < 0 || $n > $limit + 1 || $operands > count($ops) - 1) {
                    $avail = count($ops) - 1;
                    throw new TypographyException("The '{$owner}' table's {$name} blends {$n} values from {$avail} operands.");
                }
                $base = count($ops) - 1 - $operands;
                for ($i = 0; $i < $n; $i++) {
                    $ops[$base + $i] = ['kind' => 2, 'value' => self::opFixed($bytes, $ops[$base + $i]), 'at' => $ops[$base + $i]['at']];
                }
                $ops = array_slice($ops, 0, $base + $n);
                $blended = true;

                continue;
            }
            $ops = [];
        }
        // A negative seed is negated, and 0 is taken as the default.
        if ($seed < 0) {
            $seed = -$seed;
        }
        $fd['seed'] = $seed === 0 ? self::SEED : $seed & 0xFFFFFFFF;
        if ($subrs > 0) {
            $end = 0;
            $fd['subrs'] = self::readIndex($t, $offset + $subrs, $cff2, $owner, 'Subrs', $end);
        }

        return $fd;
    }

    /**
     * FDSelect: format 0, one Font DICT byte a glyph, or format 3, 16-bit ranges, at least one. Only that its
     * bytes lie in the table is checked here; a glyph's Font DICT is checked when the glyph is loaded.
     *
     * @return array{int, PHPFontBytes} the format, and the bytes after the format byte
     */
    private static function readFdselect(PHPFontBytes $t, int $offset, string $owner, int $glyphs): array
    {
        $format = $offset <= 0 ? null : $t->u8($offset);
        if (is_null($format)) {
            throw new TypographyException("The '{$owner}' table's FDSelect at byte {$offset} lies outside it.");
        }
        $at = $offset + 1;
        if ($format === 0) {
            $body = $t->sub($at, $glyphs);
            if (is_null($body)) {
                throw new TypographyException("The '{$owner}' table's FDSelect lies past its bytes.");
            }

            return [0, $body];
        }
        if ($format === 3) {
            $ranges = $t->u16($at);
            $body = is_null($ranges) ? null : $t->sub($at, 2 + $ranges * 3 + 2);
            if (is_null($body)) {
                throw new TypographyException("The '{$owner}' table's FDSelect ranges lie past its bytes.");
            }
            if ($ranges === 0) {
                throw new TypographyException("The '{$owner}' table's FDSelect of format 3 has no ranges.");
            }

            return [3, $body];
        }
        throw new TypographyException("The '{$owner}' table's FDSelect has format {$format}; it reads 0 and 3.");
    }

    /**
     * The Font DICT of a glyph: 0 when there is no FDSelect. In format 3, from the first range: a glyph before the
     * range's first is Font DICT 0 and the search stops; else a glyph before the next range's first, which ends
     * this one, is this range's; else the search goes on from that first, until the sentinel. May be past the
     * Font DICTs; the caller checks.
     */
    private function fdOf(int $glyph): int
    {
        if (! $this->hasFdselect) {
            return 0;
        }
        if ($this->fdselectFormat === 0) {
            return $this->fdselect->u8($glyph);
        }
        $ranges = $this->fdselect->u16(0);
        $first = $this->fdselect->u16(2);
        for ($r = 0; $r < $ranges; $r++) {
            if ($glyph < $first) {
                return 0;
            }
            $limit = $this->fdselect->u16(2 + $r * 3 + 3);
            if ($glyph < $limit) {
                return $this->fdselect->u8(2 + $r * 3 + 2);
            }
            $first = $limit;
        }

        return 0;
    }

    /**
     * The charset: each glyph's SID (a CID-keyed font's CIDs), glyph 0's being 0. Offsets 0, 1 and 2 name the
     * ISOAdobe, Expert and Expert Subset charsets, which hold 229, 166 and 87 glyphs.
     *
     * @return CData uint16_t, one for each glyph
     */
    private static function readCharset(PHPFontBytes $t, int $offset, int $glyphs, string $owner): CData
    {
        $charset = PHPMemory::owned('uint16_t', $glyphs);
        if ($glyphs === 0) {
            return $charset;
        }
        if ($offset >= 0 && $offset <= 2) {
            $size = [229, 166, 87][$offset];
            if ($glyphs > $size) {
                throw new TypographyException("The '{$owner}' table names predefined charset {$offset} of {$size} glyphs for its {$glyphs}.");
            }
            $preset = match ($offset) {
                0 => null,
                1 => [
                    0, 1, 229, 230, 231, 232, 233, 234, 235, 236, 237, 238, 13, 14, 15, 99,
                    239, 240, 241, 242, 243, 244, 245, 246, 247, 248, 27, 28, 249, 250, 251, 252,
                    253, 254, 255, 256, 257, 258, 259, 260, 261, 262, 263, 264, 265, 266, 109, 110,
                    267, 268, 269, 270, 271, 272, 273, 274, 275, 276, 277, 278, 279, 280, 281, 282,
                    283, 284, 285, 286, 287, 288, 289, 290, 291, 292, 293, 294, 295, 296, 297, 298,
                    299, 300, 301, 302, 303, 304, 305, 306, 307, 308, 309, 310, 311, 312, 313, 314,
                    315, 316, 317, 318, 158, 155, 163, 319, 320, 321, 322, 323, 324, 325, 326, 150,
                    164, 169, 327, 328, 329, 330, 331, 332, 333, 334, 335, 336, 337, 338, 339, 340,
                    341, 342, 343, 344, 345, 346, 347, 348, 349, 350, 351, 352, 353, 354, 355, 356,
                    357, 358, 359, 360, 361, 362, 363, 364, 365, 366, 367, 368, 369, 370, 371, 372,
                    373, 374, 375, 376, 377, 378,
                ],
                2 => [
                    0, 1, 231, 232, 235, 236, 237, 238, 13, 14, 15, 99, 239, 240, 241, 242,
                    243, 244, 245, 246, 247, 248, 27, 28, 249, 250, 251, 253, 254, 255, 256, 257,
                    258, 259, 260, 261, 262, 263, 264, 265, 266, 109, 110, 267, 268, 269, 270, 272,
                    300, 301, 302, 305, 314, 315, 158, 155, 163, 320, 321, 322, 323, 324, 325, 326,
                    150, 164, 169, 327, 328, 329, 330, 331, 332, 333, 334, 335, 336, 337, 338, 339,
                    340, 341, 342, 343, 344, 345, 346,
                ],
            };
            for ($g = 0; $g < $glyphs; $g++) {
                $charset[$g] = is_null($preset) ? $g : $preset[$g];
            }

            return $charset;
        }
        $format = $offset < 0 ? null : $t->u8($offset);
        if (is_null($format)) {
            throw new TypographyException("The '{$owner}' table's charset at byte {$offset} lies outside it.");
        }
        if ($format === 0) {
            for ($g = 1; $g < $glyphs; $g++) {
                $sid = $t->u16($offset + 1 + ($g - 1) * 2);
                if (is_null($sid)) {
                    throw new TypographyException("The '{$owner}' table's charset lies past its bytes at glyph {$g}.");
                }
                $charset[$g] = $sid;
            }

            return $charset;
        }
        if ($format === 1 || $format === 2) {
            $at = $offset + 1;
            $size = $format === 1 ? 1 : 2;
            for ($g = 1; $g < $glyphs; $at += 2 + $size) {
                $first = $t->u16($at);
                $left = $t->uint($at + 2, $size);
                if (is_null($first) || is_null($left)) {
                    throw new TypographyException("The '{$owner}' table's charset lies past its bytes at glyph {$g}.");
                }
                if ($first + $left > 0xFFFF || $g + $left + 1 > $glyphs) {
                    throw new TypographyException("The '{$owner}' table's charset range at glyph {$g} runs past SID 65535 or past the {$glyphs} glyphs.");
                }
                for ($k = 0; $k <= $left; $k++) {
                    $charset[$g++] = $first + $k;
                }
            }

            return $charset;
        }
        throw new TypographyException("The '{$owner}' table's charset has format {$format}; it reads 0, 1 and 2.");
    }

    /**
     * A glyph's matrix and offset, as the letters extension's lt_cff_placing_of works them, in 16.16 head units.
     * A matrix is six values a (xx), b (yx), c (xy), d (yy), e, f, 16.16 times u. Each matrix and its offset are
     * divided through by n, its |d| (|b| when d is 0), which keeps its shape and drops its scale, and the offset is
     * then floored to whole units. With D(a, b) a / b rounded a half away from zero and F(v) v floored to a multiple
     * of 65536:
     *   kind 0, no matrix for the glyph: P = X, Q = Y.
     *   kind 1, a sub-font matrix s under the font's t, m being |b_t c_s + d_t d_s| (|b_t a_s + d_t b_s| when that
     *     is 0): x = a_s X + c_s Y, y = b_s X + d_s Y, P = D(a_t x + c_t y, 65536 u_s n_t) + D(F(D(65536 (a_t e_s
     *     + c_t f_s), m)) m, 65536 u_s n_t), and Q likewise with b_t, d_t.
     *   kind 2, a sub-font matrix s with no font matrix, H head's units per em: P = D(H (a_s X + c_s Y), 65536 u_s)
     *     + D(F(D(65536 e_s, n_s)) H n_s, 65536 u_s), and Q likewise.
     *   kind 3, the font's matrix t alone: P = D(a_t X + c_t Y, n_t) + F(D(65536 e_t, n_t)), and Q likewise; a
     *     sub-font of a CID-keyed or 'CFF2' font taking the font's matrix has each F(v) as F(F(v) / 65536).
     * Every step is an exact integer, however wide.
     *
     * @param array{subrs: array<string, mixed>, seed: int, vsindex: int, matrix: array{set: bool, m: list<int>, u: int}} $fd
     * @return array{kind: int, s: list<array{int, list<int>}>, t: list<array{int, list<int>}>, d: array{int, list<int>}, offset: list<array{int, list<int>}>}
     */
    private function placingOf(array $fd): array
    {
        $one = self::wide(65536);
        $sub = $fd['matrix'];
        $font = $this->matrix;
        $s = array_map(self::wide(...), $sub['m']);
        $t = array_map(self::wide(...), $font['m']);
        if ($sub['set'] && $font['set']) {
            $m = self::wideAbs(self::wideAdd(self::wideMul($t[1], $s[2]), self::wideMul($t[3], $s[3])));
            if ($m[0] === 0) {
                $m = self::wideAbs(self::wideAdd(self::wideMul($t[1], $s[0]), self::wideMul($t[3], $s[1])));
            }
            $d = self::wideMul(self::wideMul($one, self::wide($sub['u'])), self::norm($font));
            $offset = [];
            foreach ([[$t[0], $t[2]], [$t[1], $t[3]]] as [$a, $c]) {
                $moved = self::wideMul($one, self::wideAdd(self::wideMul($a, $s[4]), self::wideMul($c, $s[5])));
                $offset[] = self::wideDivRound(self::wideMul(self::wideFloorUnit(self::wideDivRound($moved, $m)), $m), $d);
            }

            return ['kind' => 1, 's' => $s, 't' => $t, 'd' => $d, 'offset' => $offset];
        }
        if ($sub['set']) {
            $n = self::norm($sub);
            $h = self::wide($this->unitsPerEm);
            $d = self::wideMul($one, self::wide($sub['u']));
            $offset = [];
            foreach ([$s[4], $s[5]] as $e) {
                $floored = self::wideFloorUnit(self::wideDivRound(self::wideMul($one, $e), $n));
                $offset[] = self::wideDivRound(self::wideMul(self::wideMul($floored, $h), $n), $d);
            }

            return ['kind' => 2, 's' => $s, 't' => [$h], 'd' => $d, 'offset' => $offset];
        }
        if ($font['set']) {
            $n = self::norm($font);
            $offset = [];
            foreach ([$t[4], $t[5]] as $e) {
                $floored = self::wideFloorUnit(self::wideDivRound(self::wideMul($one, $e), $n));
                $offset[] = $this->cid ? self::wideFloorUnit(self::wideDivTrunc($floored, $one)) : $floored;
            }

            return ['kind' => 3, 's' => [], 't' => $t, 'd' => $n, 'offset' => $offset];
        }

        return ['kind' => 0, 's' => [], 't' => [], 'd' => $one, 'offset' => []];
    }

    /**
     * A 16.16 point put through a placing and moved by its offset, then brought to 26.6 as (P + 512) >> 10; null
     * when either coordinate does not fit 32 bits.
     *
     * @param array{kind: int, s: list<array{int, list<int>}>, t: list<array{int, list<int>}>, d: array{int, list<int>}, offset: list<array{int, list<int>}>} $placing
     * @return array{int, int}|null
     */
    private function place(array $placing, int $x, int $y): ?array
    {
        if ($placing['kind'] === 0) {
            return [($x + 512) >> 10, ($y + 512) >> 10];
        }
        $p = self::wide($x);
        $q = self::wide($y);
        [$s, $t, $d] = [$placing['s'], $placing['t'], $placing['d']];
        if ($placing['kind'] === 1) {
            $sx = self::wideAdd(self::wideMul($s[0], $p), self::wideMul($s[2], $q));
            $sy = self::wideAdd(self::wideMul($s[1], $p), self::wideMul($s[3], $q));
            $p = self::wideDivRound(self::wideAdd(self::wideMul($t[0], $sx), self::wideMul($t[2], $sy)), $d);
            $q = self::wideDivRound(self::wideAdd(self::wideMul($t[1], $sx), self::wideMul($t[3], $sy)), $d);
        } elseif ($placing['kind'] === 2) {
            $px = $p;
            $p = self::wideDivRound(self::wideMul($t[0], self::wideAdd(self::wideMul($s[0], $px), self::wideMul($s[2], $q))), $d);
            $q = self::wideDivRound(self::wideMul($t[0], self::wideAdd(self::wideMul($s[1], $px), self::wideMul($s[3], $q))), $d);
        } else {
            $px = $p;
            $p = self::wideDivRound(self::wideAdd(self::wideMul($t[0], $px), self::wideMul($t[2], $q)), $d);
            $q = self::wideDivRound(self::wideAdd(self::wideMul($t[1], $px), self::wideMul($t[3], $q)), $d);
        }
        $out = [];
        foreach ([$p, $q] as $k => $v) {
            $r = self::wideToInt(self::wideShift10(self::wideAdd($v, $placing['offset'][$k])));
            if (is_null($r) || $r > 0x7FFFFFFF || $r < -0x80000000) {
                return null;
            }
            $out[] = $r;
        }

        return [$out[0], $out[1]];
    }

    /**
     * The |yy| a matrix is divided through by, |yx| when yy is 0.
     *
     * @param array{set: bool, m: list<int>, u: int} $matrix
     * @return array{int, list<int>}
     */
    private static function norm(array $matrix): array
    {
        $v = $matrix['m'][3] !== 0 ? $matrix['m'][3] : $matrix['m'][1];

        return self::wide($v < 0 ? -$v : $v);
    }

    /**
     * A wide integer: its sign, -1, 0 or 1, and its magnitude's 30-bit limbs, the lowest first and the highest not 0.
     *
     * @return array{int, list<int>}
     */
    private static function wide(int $v): array
    {
        if ($v === 0) {
            return [0, []];
        }
        if ($v === PHP_INT_MIN) {
            return [-1, [0, 0, 8]];
        }
        $sign = $v < 0 ? -1 : 1;
        $limbs = [];
        for ($m = $v < 0 ? -$v : $v; $m > 0; $m >>= self::LIMB_BITS) {
            $limbs[] = $m & self::LIMB_MASK;
        }

        return [$sign, $limbs];
    }

    /**
     * @param array{int, list<int>} $v
     * @return array{int, list<int>}
     */
    private static function wideAbs(array $v): array
    {
        return [$v[0] === 0 ? 0 : 1, $v[1]];
    }

    /**
     * @param array{int, list<int>} $a
     * @param array{int, list<int>} $b
     * @return array{int, list<int>}
     */
    private static function wideAdd(array $a, array $b): array
    {
        if ($a[0] === 0) {
            return $b;
        }
        if ($b[0] === 0) {
            return $a;
        }
        if ($a[0] === $b[0]) {
            return [$a[0], self::magnitudeAdd($a[1], $b[1])];
        }
        $order = self::magnitudeCompare($a[1], $b[1]);
        if ($order === 0) {
            return [0, []];
        }

        return $order > 0
            ? [$a[0], self::magnitudeSub($a[1], $b[1])]
            : [$b[0], self::magnitudeSub($b[1], $a[1])];
    }

    /**
     * @param array{int, list<int>} $a
     * @param array{int, list<int>} $b
     * @return array{int, list<int>}
     */
    private static function wideMul(array $a, array $b): array
    {
        if ($a[0] === 0 || $b[0] === 0) {
            return [0, []];
        }

        return [$a[0] * $b[0], self::magnitudeMul($a[1], $b[1])];
    }

    /**
     * a / b for b above 0, rounded to the nearest with a half away from zero: (|a| + b / 2) / b with a's sign.
     *
     * @param array{int, list<int>} $a
     * @param array{int, list<int>} $b
     * @return array{int, list<int>}
     */
    private static function wideDivRound(array $a, array $b): array
    {
        [$half] = self::magnitudeDivide($b[1], [2]);
        [$q] = self::magnitudeDivide(self::magnitudeAdd($a[1], $half), $b[1]);

        return [$q === [] ? 0 : ($a[0] < 0 ? -1 : 1), $q];
    }

    /**
     * a / b for b above 0, toward zero.
     *
     * @param array{int, list<int>} $a
     * @param array{int, list<int>} $b
     * @return array{int, list<int>}
     */
    private static function wideDivTrunc(array $a, array $b): array
    {
        [$q] = self::magnitudeDivide($a[1], $b[1]);

        return [$q === [] ? 0 : $a[0], $q];
    }

    /**
     * A 16.16 value floored to a multiple of 65536, whole units.
     *
     * @param array{int, list<int>} $v
     * @return array{int, list<int>}
     */
    private static function wideFloorUnit(array $v): array
    {
        $unit = [65536];
        [$q, $r] = self::magnitudeDivide($v[1], $unit);
        if ($v[0] < 0 && $r !== []) {
            $q = self::magnitudeAdd($q, [1]);
        }
        $m = self::magnitudeMul($q, $unit);

        return [$m === [] ? 0 : $v[0], $m];
    }

    /**
     * (v + 512) >> 10, the shift an arithmetic one: v + 512 divided by 1024 and floored.
     *
     * @param array{int, list<int>} $v
     * @return array{int, list<int>}
     */
    private static function wideShift10(array $v): array
    {
        $s = self::wideAdd($v, self::wide(512));
        [$q, $r] = self::magnitudeDivide($s[1], [1024]);
        if ($s[0] < 0 && $r !== []) {
            $q = self::magnitudeAdd($q, [1]);
        }

        return [$q === [] ? 0 : $s[0], $q];
    }

    /**
     * The value when it fits two limbs, 60 bits; else null.
     *
     * @param array{int, list<int>} $v
     */
    private static function wideToInt(array $v): ?int
    {
        if (count($v[1]) > 2) {
            return null;
        }
        $m = ($v[1][0] ?? 0) | (($v[1][1] ?? 0) << self::LIMB_BITS);

        return $v[0] < 0 ? -$m : $m;
    }

    /**
     * @param list<int> $a
     * @param list<int> $b
     */
    private static function magnitudeCompare(array $a, array $b): int
    {
        if (count($a) !== count($b)) {
            return count($a) <=> count($b);
        }
        for ($i = count($a) - 1; $i >= 0; $i--) {
            if ($a[$i] !== $b[$i]) {
                return $a[$i] <=> $b[$i];
            }
        }

        return 0;
    }

    /**
     * @param list<int> $a
     * @param list<int> $b
     * @return list<int>
     */
    private static function magnitudeAdd(array $a, array $b): array
    {
        $out = [];
        $carry = 0;
        for ($i = 0, $n = max(count($a), count($b)); $i < $n; $i++) {
            $sum = ($a[$i] ?? 0) + ($b[$i] ?? 0) + $carry;
            $out[] = $sum & self::LIMB_MASK;
            $carry = $sum >> self::LIMB_BITS;
        }
        if ($carry > 0) {
            $out[] = $carry;
        }

        return $out;
    }

    /**
     * a - b for a at least b.
     *
     * @param list<int> $a
     * @param list<int> $b
     * @return list<int>
     */
    private static function magnitudeSub(array $a, array $b): array
    {
        $out = [];
        $borrow = 0;
        for ($i = 0, $n = count($a); $i < $n; $i++) {
            $diff = $a[$i] - ($b[$i] ?? 0) - $borrow;
            $borrow = $diff < 0 ? 1 : 0;
            $out[] = $diff + ($borrow << self::LIMB_BITS);
        }

        return self::magnitudeTrim($out);
    }

    /**
     * @param list<int> $a
     * @param list<int> $b
     * @return list<int>
     */
    private static function magnitudeMul(array $a, array $b): array
    {
        if ($a === [] || $b === []) {
            return [];
        }
        $out = array_fill(0, count($a) + count($b), 0);
        foreach ($a as $i => $ai) {
            $carry = 0;
            foreach ($b as $j => $bj) {
                $t = $out[$i + $j] + $ai * $bj + $carry;
                $out[$i + $j] = $t & self::LIMB_MASK;
                $carry = $t >> self::LIMB_BITS;
            }
            for ($k = $i + count($b); $carry > 0; $k++) {
                $t = $out[$k] + $carry;
                $out[$k] = $t & self::LIMB_MASK;
                $carry = $t >> self::LIMB_BITS;
            }
        }

        return self::magnitudeTrim($out);
    }

    /**
     * The quotient and remainder of a / b for b above 0.
     *
     * @param list<int> $a
     * @param list<int> $b
     * @return array{list<int>, list<int>}
     */
    private static function magnitudeDivide(array $a, array $b): array
    {
        $q = array_fill(0, count($a), 0);
        if (count($b) === 1) {
            $r = 0;
            for ($i = count($a) - 1; $i >= 0; $i--) {
                $cur = ($r << self::LIMB_BITS) | $a[$i];
                $q[$i] = intdiv($cur, $b[0]);
                $r = $cur % $b[0];
            }

            return [self::magnitudeTrim($q), $r === 0 ? [] : [$r]];
        }
        $r = [];
        for ($i = count($a) - 1; $i >= 0; $i--) {
            for ($bit = self::LIMB_BITS - 1; $bit >= 0; $bit--) {
                $r = self::magnitudeAdd($r, $r);
                if ((($a[$i] >> $bit) & 1) !== 0) {
                    $r = self::magnitudeAdd($r, [1]);
                }
                if (self::magnitudeCompare($r, $b) >= 0) {
                    $r = self::magnitudeSub($r, $b);
                    $q[$i] |= 1 << $bit;
                }
            }
        }

        return [self::magnitudeTrim($q), $r];
    }

    /**
     * @param list<int> $m
     * @return list<int>
     */
    private static function magnitudeTrim(array $m): array
    {
        while ($m !== [] && $m[count($m) - 1] === 0) {
            array_pop($m);
        }

        return $m;
    }
}
