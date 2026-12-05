<?php

namespace Surface\Typography\Drivers\PHP;

use Surface\Contracts\Typography\TypographyException;

/**
 * OpenType 'CFF ' and 'CFF2' table reader (INDEX, DICT, FontMatrix, FDArray/FDSelect, charset), matching ext-letters'
 * src/cff.c and FreeType 2.13.2 bit for bit.
 */
final class PHPCff
{
    /**
     * @param array{count: int, offSize: int, offsets: ?PHPFontBytes, data: ?PHPFontBytes} $global
     * @param array{count: int, offSize: int, offsets: ?PHPFontBytes, data: ?PHPFontBytes} $charstrings
     * @param array{set: bool, m: list<int>, u: int} $matrix
     * @param list<array{subrs: array{count: int, offSize: int, offsets: ?PHPFontBytes, data: ?PHPFontBytes}, seed: int, vsindex: int, matrix: array{set: bool, m: list<int>, u: int}}> $fds
     * @param list<int> $charset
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
        private readonly array $charset,
        private readonly ?PHPItemVariationStore $ivs,
    ) {}

    public static function read(PHPSfnt $sfnt, int $unitsPerEm, int $axes, int $glyphs): ?self
    {
        $cff2 = false;
        $t = $sfnt->table('CFF ');
        if (is_null($t)) {
            $t = $sfnt->table('CFF2');
            if (is_null($t)) {
                return null;
            }
            $cff2 = true;
        }
        $owner = $cff2 ? 'CFF2' : 'CFF ';
        $major = $t->u8(0);
        $minor = $t->u8(1);
        $hdrSize = $t->u8(2);
        if (is_null($major) || is_null($minor) || is_null($hdrSize) || $hdrSize > $t->length) {
            throw new TypographyException("The '{$owner}' table's header does not fit in its {$t->length} bytes.");
        }
        if ($cff2 ? ($major !== 2 || $hdrSize < 5) : ($major !== 1 || $hdrSize < 4)) {
            throw new TypographyException("The '{$owner}' table has major version {$major} and header size {$hdrSize}, which it does not read.");
        }
        $maxstack = $cff2 ? 513 : 48;
        if ($cff2) {
            $topLen = $t->u16(3);
            if (is_null($topLen)) {
                throw new TypographyException("The '{$owner}' table's header does not fit in its {$t->length} bytes.");
            }
            $topBytes = $t->sub($hdrSize, $topLen);
            if (is_null($topBytes)) {
                throw new TypographyException("The '{$owner}' table's Top DICT of {$topLen} bytes at byte {$hdrSize} lies past its {$t->length}.");
            }
            $end = 0;
            $global = self::readIndex($t, $hdrSize + $topLen, true, $owner, 'Global Subr', $end);
        } else {
            $at = 0;
            $names = self::readIndex($t, $hdrSize, false, $owner, 'Name', $at);
            if ($names['count'] !== 1) {
                throw new TypographyException("The '{$owner}' table holds {$names['count']} fonts; an OpenType table holds one.");
            }
            $tops = self::readIndex($t, $at, false, $owner, 'Top DICT', $at);
            if ($tops['count'] !== 1) {
                throw new TypographyException("The '{$owner}' table holds {$tops['count']} Top DICTs; an OpenType table holds one.");
            }
            $topBytes = self::indexGet($tops, 0);
            self::readIndex($t, $at, false, $owner, 'String', $at);
            $global = self::readIndex($t, $at, false, $owner, 'Global Subr', $at);
        }

        $top = self::readTopDict($cff2, $owner, $topBytes, $maxstack);
        if (! $top['hasCharstrings']) {
            throw new TypographyException("The '{$owner}' table's Top DICT has no CharStrings offset.");
        }
        if ($top['charstrings'] <= 0 || $top['charstrings'] > $t->length) {
            throw new TypographyException("The '{$owner}' table's CharStrings at byte {$top['charstrings']} lie outside its {$t->length} bytes.");
        }
        $end = 0;
        $charstrings = self::readIndex($t, $top['charstrings'], $cff2, $owner, 'CharStrings', $end);
        if ($charstrings['count'] !== $glyphs) {
            throw new TypographyException("The '{$owner}' table has {$charstrings['count']} charstrings; 'maxp' has {$glyphs} glyphs.");
        }

        $ivs = null;
        if ($cff2 && $top['hasVstore']) {
            if ($top['vstore'] <= 0 || $top['vstore'] + 2 > $t->length) {
                throw new TypographyException("The '{$owner}' table's variation store at byte {$top['vstore']} lies outside its {$t->length} bytes.");
            }
            $vlen = $t->u16($top['vstore']);
            if ($vlen === 0 || ! $t->fits($top['vstore'] + 2, $vlen)) {
                throw new TypographyException("The '{$owner}' table's variation store of {$vlen} bytes at byte {$top['vstore']} lies past its {$t->length}.");
            }
            if ($axes > 0) {
                $ivs = PHPItemVariationStore::read($t, $top['vstore'] + 2, $axes, $owner);
            }
        }

        $maxstack = $top['maxstack'];
        $matrix = $top['matrix'];
        $cid = false;
        $fds = [];
        $hasFdselect = false;
        $fdselectFormat = 0;
        $fdselect = null;

        if ($cff2 || $top['cid']) {
            if (! $top['hasFdarray'] || $top['fdarray'] <= 0 || $top['fdarray'] > $t->length) {
                throw new TypographyException("The '{$owner}' table has no Font DICT INDEX.");
            }
            $fdarray = self::readIndex($t, $top['fdarray'], $cff2, $owner, 'Font DICT', $end);
            if ($fdarray['count'] === 0) {
                throw new TypographyException("The '{$owner}' table's Font DICT INDEX is empty.");
            }
            // FreeType 2.13.2 CFF_MAX_CID_FONTS (256): ignore all Font DICTs and FDSelect when count > 256.
            if ($fdarray['count'] > 256) {
                $fds = [self::readPrivate($cff2, $owner, $maxstack, $ivs, $t, $top['privSize'], $top['privOffset'], 'Private DICT')];
            } else {
                $cid = true;
                for ($i = 0; $i < $fdarray['count']; $i++) {
                    $fontDict = self::readFontDict($cff2, $owner, self::indexGet($fdarray, $i), $maxstack);
                    $fd = self::readPrivate($cff2, $owner, $maxstack, $ivs, $t, $fontDict['privSize'], $fontDict['privOffset'], 'Private DICT');
                    $fd['matrix'] = $fontDict['matrix'];
                    $fds[] = $fd;
                }
                if ($top['hasFdselect']) {
                    [$fdselectFormat, $fdselect] = self::readFdselect($t, $top['fdselect'], $owner, $glyphs);
                    $hasFdselect = true;
                } elseif (count($fds) > 1) {
                    throw new TypographyException("The '{$owner}' table has ".count($fds).' Font DICTs and no FDSelect.');
                }
            }
        } else {
            $fds = [self::readPrivate($cff2, $owner, $maxstack, $ivs, $t, $top['privSize'], $top['privOffset'], 'Private DICT')];
        }

        $charset = $cff2 ? [] : self::readCharset($t, $top['charset'], $glyphs, $owner);

        return new self(
            $cff2, $cid, $owner, $unitsPerEm, $maxstack,
            $global, $charstrings, $matrix, $fds,
            $hasFdselect, $fdselectFormat, $fdselect, $charset, $ivs,
        );
    }

    /**
     * Loads a glyph outline in 26.6 font units directly into the builder.
     *
     * @param list<int>|null $normalized
     */
    public function outline(?array $normalized, int $glyph, PHPOutlineBuilder $out): void
    {
        $fdIndex = $this->fdOf($glyph);
        if ($fdIndex >= count($this->fds)) {
            throw new TypographyException("Glyph {$glyph}'s FDSelect names Font DICT {$fdIndex} of ".count($this->fds).'.');
        }
        $fd = $this->fds[$fdIndex];
        $cs = self::indexGet($this->charstrings, $glyph);
        PHPCffCharstring::run(
            $this->cff2, $this->maxstack, $this->global, $fd['subrs'],
            $this->charstrings, $this->charset, $this->ivs, $normalized,
            $fd['seed'], $fd['vsindex'], $glyph, $cs, $out,
        );

        $placing = $this->placingOf($fd);
        $nPoints = $out->points();
        for ($i = 0; $i < $nPoints; $i++) {
            $x = PHPFontBytes::fixedTo26_6($out->x($i));
            $y = PHPFontBytes::fixedTo26_6($out->y($i));
            if ($placing['applied']) {
                $nx = PHPFontBytes::mulFix($x, $placing['xx']) + PHPFontBytes::mulFix($y, $placing['xy']) + $placing['ox'];
                $ny = PHPFontBytes::mulFix($x, $placing['yx']) + PHPFontBytes::mulFix($y, $placing['yy']) + $placing['oy'];
                $x = $nx;
                $y = $ny;
            }
            if ($x > 0x7FFFFFFF || $x < -0x80000000 || $y > 0x7FFFFFFF || $y < -0x80000000) {
                throw new TypographyException("Glyph {$glyph}'s point {$i} lies too far out for 26.6.");
            }
            $out->setXY($i, $x, $y);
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

    /** @return array<string, mixed> */
    private static function readTopDict(bool $cff2, string $owner, PHPFontBytes $bytes, int $maxstack): array
    {
        $top = [
            'hasCharstrings' => false,
            'charstrings' => 0,
            'charset' => 0,
            'privSize' => 0,
            'privOffset' => 0,
            'hasFdarray' => false,
            'fdarray' => 0,
            'hasFdselect' => false,
            'fdselect' => 0,
            'hasVstore' => false,
            'vstore' => 0,
            'cid' => false,
            'maxstack' => $maxstack,
            'matrix' => ['set' => false, 'm' => [0, 0, 0, 0, 0, 0], 'u' => 0],
        ];
        $at = 0;
        $ops = [];
        $limit = $cff2 ? 512 : 95;
        while (($op = self::dictNext($bytes, $at, $ops, $limit, $owner, 'Top DICT')) >= 0) {
            if ($op === 17) {
                if (count($ops) !== 1) {
                    throw new TypographyException("The '{$owner}' table's Top DICT gives CharStrings ".count($ops).' operands; it takes 1.');
                }
                $top['charstrings'] = self::requireInt($bytes, $ops, 0, $owner, 'Top DICT', 'CharStrings');
                $top['hasCharstrings'] = true;
            } elseif ($op === 15 && ! $cff2) {
                if (count($ops) !== 1) {
                    throw new TypographyException("The '{$owner}' table's Top DICT gives charset ".count($ops).' operands; it takes 1.');
                }
                $top['charset'] = self::requireInt($bytes, $ops, 0, $owner, 'Top DICT', 'charset');
            } elseif ($op === 18 && ! $cff2) {
                if (count($ops) !== 2) {
                    throw new TypographyException("The '{$owner}' table's Top DICT gives Private ".count($ops).' operands; it takes 2.');
                }
                $top['privSize'] = self::requireInt($bytes, $ops, 0, $owner, 'Top DICT', 'Private');
                $top['privOffset'] = self::requireInt($bytes, $ops, 1, $owner, 'Top DICT', 'Private');
            } elseif ($op === (0x100 | 7)) {
                $top['matrix'] = self::parseFontMatrix($bytes, $ops, $owner, 'Top DICT');
            } elseif ($op === (0x100 | 6) && ! $cff2) {
                if (count($ops) !== 1) {
                    throw new TypographyException("The '{$owner}' table's Top DICT gives CharstringType ".count($ops).' operands; it takes 1.');
                }
                $csType = self::requireInt($bytes, $ops, 0, $owner, 'Top DICT', 'CharstringType');
                if ($csType !== 2) {
                    throw new TypographyException("The '{$owner}' table's CharstringType is {$csType}; it reads Type 2.");
                }
            } elseif ($op === (0x100 | 30) && ! $cff2) {
                if (count($ops) !== 3) {
                    throw new TypographyException("The '{$owner}' table's Top DICT gives ROS ".count($ops).' operands; it takes 3.');
                }
                $top['cid'] = true;
            } elseif ($op === (0x100 | 36)) {
                if (count($ops) !== 1) {
                    throw new TypographyException("The '{$owner}' table's Top DICT gives FDArray ".count($ops).' operands; it takes 1.');
                }
                $top['fdarray'] = self::requireInt($bytes, $ops, 0, $owner, 'Top DICT', 'FDArray');
                $top['hasFdarray'] = true;
            } elseif ($op === (0x100 | 37)) {
                if (count($ops) !== 1) {
                    throw new TypographyException("The '{$owner}' table's Top DICT gives FDSelect ".count($ops).' operands; it takes 1.');
                }
                $top['fdselect'] = self::requireInt($bytes, $ops, 0, $owner, 'Top DICT', 'FDSelect');
                $top['hasFdselect'] = true;
            } elseif ($op === 24 && $cff2) {
                if (count($ops) !== 1) {
                    throw new TypographyException("The '{$owner}' table's Top DICT gives vstore ".count($ops).' operands; it takes 1.');
                }
                $top['vstore'] = self::requireInt($bytes, $ops, 0, $owner, 'Top DICT', 'vstore');
                $top['hasVstore'] = true;
            } elseif ($op === 25 && $cff2) {
                if (count($ops) !== 1) {
                    throw new TypographyException("The '{$owner}' table's Top DICT gives maxstack ".count($ops).' operands; it takes 1.');
                }
                $ms = self::requireInt($bytes, $ops, 0, $owner, 'Top DICT', 'maxstack');
                if ($ms < 193 || $ms > 513) {
                    throw new TypographyException("The '{$owner}' table's maxstack is {$ms}, outside 193 to 513.");
                }
                $top['maxstack'] = $ms;
            }
            $ops = [];
        }

        return $top;
    }

    /** @return array{privSize: int, privOffset: int, matrix: array{set: bool, m: list<int>, u: int}} */
    private static function readFontDict(bool $cff2, string $owner, PHPFontBytes $bytes, int $maxstack): array
    {
        $out = [
            'privSize' => 0,
            'privOffset' => 0,
            'matrix' => ['set' => false, 'm' => [0, 0, 0, 0, 0, 0], 'u' => 0],
        ];
        $at = 0;
        $ops = [];
        $limit = $cff2 ? $maxstack : 95;
        while (($op = self::dictNext($bytes, $at, $ops, $limit, $owner, 'Font DICT')) >= 0) {
            if ($op === 18) {
                if (count($ops) !== 2) {
                    throw new TypographyException("The '{$owner}' table's Font DICT gives Private ".count($ops).' operands; it takes 2.');
                }
                $out['privSize'] = self::requireInt($bytes, $ops, 0, $owner, 'Font DICT', 'Private');
                $out['privOffset'] = self::requireInt($bytes, $ops, 1, $owner, 'Font DICT', 'Private');
            } elseif ($op === (0x100 | 7)) {
                $out['matrix'] = self::parseFontMatrix($bytes, $ops, $owner, 'Font DICT');
            }
            $ops = [];
        }

        return $out;
    }

    /** @return array<string, mixed> */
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
            'seed' => 987654321,
            'vsindex' => 0,
            'matrix' => ['set' => false, 'm' => [0, 0, 0, 0, 0, 0], 'u' => 0],
        ];
        if ($size === 0) {
            return $fd;
        }
        $bytes = ($size > 0 && $offset > 0) ? $t->sub($offset, $size) : null;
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
                if (count($ops) !== 1) {
                    throw new TypographyException("The '{$owner}' table's {$name} gives Subrs ".count($ops).' operands; it takes 1.');
                }
                $subrs = self::requireInt($bytes, $ops, 0, $owner, $name, 'Subrs');
            } elseif ($op === (0x100 | 19) && ! $cff2) {
                if (count($ops) !== 1) {
                    throw new TypographyException("The '{$owner}' table's {$name} gives initialRandomSeed ".count($ops).' operands; it takes 1.');
                }
                $seed = self::requireInt($bytes, $ops, 0, $owner, $name, 'initialRandomSeed');
            } elseif ($op === 22 && $cff2) {
                if (count($ops) !== 1) {
                    throw new TypographyException("The '{$owner}' table's {$name} gives vsindex ".count($ops).' operands; it takes 1.');
                }
                $v = self::requireInt($bytes, $ops, 0, $owner, $name, 'vsindex');
                if ($blended || is_null($ivs) || $v < 0 || $v >= count($ivs->data)) {
                    throw new TypographyException("The '{$owner}' table's {$name} sets vsindex {$v}, after a blend or past the store.");
                }
                $fd['vsindex'] = $v;
            } elseif ($op === 23 && $cff2) {
                if (is_null($ivs)) {
                    throw new TypographyException("The '{$owner}' table's {$name} blends with no variation store.");
                }
                if (count($ops) < 1) {
                    throw new TypographyException("The '{$owner}' table's {$name} gives blend 0 operands; it takes 1.");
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
        $seed32 = PHPFontBytes::toInt32($seed);
        if ($seed32 !== 0) {
            $fd['seed'] = $seed32 < 0 ? (-$seed32 & 0xFFFFFFFF) : ($seed32 & 0xFFFFFFFF);
        }
        if ($subrs !== 0) {
            if ($subrs < 0 || $offset + $subrs > $t->length) {
                $abs = $offset + $subrs;
                throw new TypographyException("The '{$owner}' table's Local Subr INDEX at byte {$abs} lies outside its {$t->length} bytes.");
            }
            $end = 0;
            $fd['subrs'] = self::readIndex($t, $offset + $subrs, $cff2, $owner, 'Local Subr', $end);
        }

        return $fd;
    }

    /** @return array{int, PHPFontBytes} */
    private static function readFdselect(PHPFontBytes $t, int $offset, string $owner, int $glyphs): array
    {
        if ($offset <= 0 || $offset >= $t->length) {
            throw new TypographyException("The '{$owner}' table's FDSelect at byte {$offset} lies outside its {$t->length} bytes.");
        }
        $format = $t->u8($offset);
        if ($format === 0) {
            $body = $t->sub($offset + 1, $glyphs);
            if (is_null($body)) {
                throw new TypographyException("The '{$owner}' table's FDSelect format 0 lies past its bytes.");
            }

            return [0, $body];
        }
        if ($format === 3) {
            $ranges = $t->u16($offset + 1);
            $body = is_null($ranges) ? null : $t->sub($offset + 1, 2 + $ranges * 3 + 2);
            if (is_null($body)) {
                throw new TypographyException("The '{$owner}' table's FDSelect format 3 lies past its bytes.");
            }

            return [3, $body];
        }
        throw new TypographyException("The '{$owner}' table's FDSelect has format {$format}, which it does not read.");
    }

    private function fdOf(int $glyph): int
    {
        if (! $this->hasFdselect) {
            return 0;
        }
        if ($this->fdselectFormat === 0) {
            return $this->fdselect->u8($glyph);
        }
        $ranges = $this->fdselect->u16(0);
        if ($ranges === 0) {
            return 0;
        }
        $first = $this->fdselect->u16(2);
        if ($glyph < $first) {
            return 0;
        }
        for ($i = 0; $i < $ranges; $i++) {
            $next = $this->fdselect->u16(2 + ($i + 1) * 3);
            if ($glyph < $next) {
                return $this->fdselect->u8(2 + $i * 3 + 2);
            }
        }

        return 0;
    }

    /** @return list<int> */
    private static function readCharset(PHPFontBytes $t, int $offset, int $glyphs, string $owner): array
    {
        $charset = array_fill(0, $glyphs, 0);
        if ($offset === 0) {
            for ($g = 1; $g < $glyphs; $g++) {
                $charset[$g] = $g;
            }

            return $charset;
        }
        if ($offset === 1 || $offset === 2) {
            $preset = $offset === 1
                ? [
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
                ]
                : [
                    0, 1, 231, 232, 235, 236, 237, 238, 13, 14, 15, 99, 239, 240, 241, 242,
                    243, 244, 245, 246, 247, 248, 27, 28, 249, 250, 251, 253, 254, 255, 256, 257,
                    258, 259, 260, 261, 262, 263, 264, 265, 266, 109, 110, 267, 268, 269, 270, 272,
                    300, 301, 302, 305, 314, 315, 158, 155, 163, 320, 321, 322, 323, 324, 325, 326,
                    150, 164, 169, 327, 328, 329, 330, 331, 332, 333, 334, 335, 336, 337, 338, 339,
                    340, 341, 342, 343, 344, 345, 346,
                ];
            $limit = min($glyphs, count($preset));
            for ($g = 1; $g < $limit; $g++) {
                $charset[$g] = $preset[$g];
            }

            return $charset;
        }
        $format = ($offset > 0 && $offset < $t->length) ? $t->u8($offset) : null;
        if (is_null($format)) {
            throw new TypographyException("The '{$owner}' table's charset at byte {$offset} lies outside its {$t->length} bytes.");
        }
        $at = $offset + 1;
        if ($format === 0) {
            for ($g = 1; $g < $glyphs; $g++, $at += 2) {
                $sid = $t->u16($at);
                if (is_null($sid)) {
                    throw new TypographyException("The '{$owner}' table's charset format 0 lies past its bytes.");
                }
                $charset[$g] = $sid;
            }

            return $charset;
        }
        if ($format === 1 || $format === 2) {
            $g = 1;
            $size = $format === 1 ? 1 : 2;
            while ($g < $glyphs) {
                $first = $t->u16($at);
                $left = $t->uint($at + 2, $size);
                if (is_null($first) || is_null($left)) {
                    throw new TypographyException("The '{$owner}' table's charset format {$format} lies past its bytes.");
                }
                $at += 2 + $size;
                for ($k = 0; $k <= $left && $g < $glyphs; $k++, $g++) {
                    $charset[$g] = ($first + $k) & 0xFFFF;
                }
            }

            return $charset;
        }
        throw new TypographyException("The '{$owner}' table's charset has format {$format}; it reads 0, 1 and 2.");
    }

    /**
     * @param array{set: bool, m: list<int>, u: int} $mat
     * @return array{xx: int, xy: int, yx: int, yy: int, ox: int, oy: int, upem: int}
     */
    private static function normalizeMatrix(array $mat): array
    {
        $temp = abs($mat['m'][3]) > abs($mat['m'][1]) ? abs($mat['m'][3]) : abs($mat['m'][1]);
        $upem = ($temp > 0 && $mat['u'] > 0) ? PHPFontBytes::divFix($mat['u'], $temp) : 0;
        if ($temp !== 0x10000 && $temp > 0) {
            $xx = PHPFontBytes::divFix($mat['m'][0], $temp);
            $yx = PHPFontBytes::divFix($mat['m'][1], $temp);
            $xy = PHPFontBytes::divFix($mat['m'][2], $temp);
            $yy = PHPFontBytes::divFix($mat['m'][3], $temp);
            $ox = PHPFontBytes::divFix($mat['m'][4], $temp);
            $oy = PHPFontBytes::divFix($mat['m'][5], $temp);
        } else {
            [$xx, $yx, $xy, $yy, $ox, $oy] = $mat['m'];
        }

        return ['xx' => $xx, 'xy' => $xy, 'yx' => $yx, 'yy' => $yy, 'ox' => $ox >> 16, 'oy' => $oy >> 16, 'upem' => $upem];
    }

    /**
     * @param array<string, mixed> $fd
     * @return array{applied: bool, xx: int, xy: int, yx: int, yy: int, ox: int, oy: int}
     */
    private function placingOf(array $fd): array
    {
        $top = $this->matrix['set']
            ? self::normalizeMatrix($this->matrix)
            : ['xx' => 0x10000, 'xy' => 0, 'yx' => 0, 'yy' => 0x10000, 'ox' => 0, 'oy' => 0, 'upem' => $this->unitsPerEm];

        if ($this->cid) {
            if ($fd['matrix']['set']) {
                $sub = self::normalizeMatrix($fd['matrix']);
                $m = [
                    'xx' => PHPFontBytes::mulFix($sub['xx'], $top['xx']) + PHPFontBytes::mulFix($sub['yx'], $top['xy']),
                    'xy' => PHPFontBytes::mulFix($sub['xy'], $top['xx']) + PHPFontBytes::mulFix($sub['yy'], $top['xy']),
                    'yx' => PHPFontBytes::mulFix($sub['xx'], $top['yx']) + PHPFontBytes::mulFix($sub['yx'], $top['yy']),
                    'yy' => PHPFontBytes::mulFix($sub['xy'], $top['yx']) + PHPFontBytes::mulFix($sub['yy'], $top['yy']),
                    'ox' => $sub['ox'] + $top['ox'],
                    'oy' => $sub['oy'] + $top['oy'],
                    'upem' => $sub['upem'] > 0 ? $sub['upem'] : $top['upem'],
                ];
                if ($this->matrix['set']) {
                    $m['upem'] = PHPFontBytes::mulDiv($top['upem'], $sub['upem'], 1000);
                }
            } else {
                $m = $top;
                $m['ox'] >>= 16;
                $m['oy'] >>= 16;
            }
            $scale = ($m['upem'] > 0 && $m['upem'] !== $top['upem'])
                ? PHPFontBytes::divFix($top['upem'], $m['upem'])
                : 0x10000;
            $applied = $m['xx'] !== 0x10000 || $m['yy'] !== 0x10000 || $m['xy'] !== 0 || $m['yx'] !== 0
                || $m['ox'] !== 0 || $m['oy'] !== 0 || $scale !== 0x10000;

            return [
                'applied' => $applied,
                'xx' => PHPFontBytes::mulFix($m['xx'], $scale),
                'xy' => PHPFontBytes::mulFix($m['xy'], $scale),
                'yx' => PHPFontBytes::mulFix($m['yx'], $scale),
                'yy' => PHPFontBytes::mulFix($m['yy'], $scale),
                'ox' => PHPFontBytes::mulFix($m['ox'] * 64, $scale),
                'oy' => PHPFontBytes::mulFix($m['oy'] * 64, $scale),
            ];
        }

        $applied = $top['xx'] !== 0x10000 || $top['yy'] !== 0x10000 || $top['xy'] !== 0 || $top['yx'] !== 0
            || $top['ox'] !== 0 || $top['oy'] !== 0;

        return [
            'applied' => $applied,
            'xx' => $top['xx'],
            'xy' => $top['xy'],
            'yx' => $top['yx'],
            'yy' => $top['yy'],
            'ox' => $top['ox'] * 64,
            'oy' => $top['oy'] * 64,
        ];
    }
}
