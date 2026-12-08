<?php

namespace Surface\Typography\Drivers\PHP;

use FFI\CData;
use Surface\Contracts\Typography\TypographyException;

/**
 * Type 2 and CFF2 charstring interpreter, matching ext-letters' src/charstring.c bit for bit.
 */
final class PHPCffCharstring
{
    /**
     * @param array{count: int, offSize: int, offsets: ?PHPFontBytes, data: ?PHPFontBytes} $global
     * @param array{count: int, offSize: int, offsets: ?PHPFontBytes, data: ?PHPFontBytes} $local
     * @param array{count: int, offSize: int, offsets: ?PHPFontBytes, data: ?PHPFontBytes} $charstrings
     * @param ?CData $charset uint16_t, each glyph's SID; null for CFF2
     * @param list<int>|null $normalized
     */
    public static function run(
        bool $cff2,
        int $maxstack,
        array $global,
        array $local,
        array $charstrings,
        ?CData $charset,
        ?PHPItemVariationStore $ivs,
        ?array $normalized,
        int $seed,
        int $vsindex,
        int $glyph,
        PHPFontBytes $charstring,
        PHPOutlineBuilder $out,
    ): void {
        $builder = ['x' => 0, 'y' => 0, 'begun' => false, 'first' => 0];
        $random = $seed;
        $instructions = 20000000;

        self::executeRun(
            $cff2, $maxstack, $global, $local, $charstrings, $charset, $ivs, $normalized,
            $vsindex, $glyph, $charstring, false, 0, 0, $out, $builder, $random, $instructions,
        );
        self::closeContour($out, $builder);
    }

    /**
     * @param array{count: int, offSize: int, offsets: ?PHPFontBytes, data: ?PHPFontBytes} $global
     * @param array{count: int, offSize: int, offsets: ?PHPFontBytes, data: ?PHPFontBytes} $local
     * @param array{count: int, offSize: int, offsets: ?PHPFontBytes, data: ?PHPFontBytes} $charstrings
     * @param ?CData $charset uint16_t, each glyph's SID; null for CFF2
     * @param list<int>|null $normalized
     * @param array{x: int, y: int, begun: bool, first: int} $builder
     */
    private static function executeRun(
        bool $cff2,
        int $maxstack,
        array $global,
        array $local,
        array $charstrings,
        ?CData $charset,
        ?PHPItemVariationStore $ivs,
        ?array $normalized,
        int $initialVsindex,
        int $glyph,
        PHPFontBytes $charstring,
        bool $seac,
        int $startCurX,
        int $startCurY,
        PHPOutlineBuilder $out,
        array &$builder,
        int &$random,
        int &$instructions,
    ): void {
        $stack = [];
        $storage = array_fill(0, 32, 0);
        $vsindex = $initialVsindex;
        $blended = false;
        $scalars = null;
        $curX = $startCurX;
        $curY = $startCurY;
        $pathX = 0;
        $pathY = 0;
        $startX = 0;
        $startY = 0;
        $moved = false;
        $movePending = true;
        $pathOpen = false;
        $haveWidth = $cff2;
        $maskSet = false;
        $stems = 0;

        $levels = [['bytes' => $charstring, 'at' => 0]];
        $level = 0;

        $realAt = static fn (array $s, int $i): int => $s[$i][1] ? $s[$i][0] : PHPFontBytes::toInt32($s[$i][0] << 16);
        $push = static function (int $v, bool $fixed) use (&$stack, $maxstack, $glyph): void {
            if (count($stack) === $maxstack) {
                throw new TypographyException("Glyph {$glyph}'s charstring puts more than {$maxstack} numbers on its stack.");
            }
            $stack[] = [PHPFontBytes::toInt32($v), $fixed];
        };
        $popFixed = static function () use (&$stack, $glyph): int {
            if ($stack === []) {
                throw new TypographyException("Glyph {$glyph}'s charstring takes a number from an empty stack.");
            }
            $top = array_pop($stack);

            return $top[1] ? $top[0] : PHPFontBytes::toInt32($top[0] << 16);
        };
        $popInt = static function () use (&$stack, $glyph): int {
            if ($stack === []) {
                throw new TypographyException("Glyph {$glyph}'s charstring takes a number from an empty stack.");
            }
            $top = array_pop($stack);
            if ($top[1]) {
                throw new TypographyException("Glyph {$glyph}'s charstring gives a 16.16 number where an integer is taken.");
            }

            return $top[0];
        };
        $readByte = static function (array &$buf) use ($glyph): int {
            $b = $buf['bytes']->u8($buf['at']);
            if (is_null($b)) {
                throw new TypographyException("Glyph {$glyph}'s charstring ends inside an operator or a number.");
            }
            $buf['at']++;

            return $b;
        };
        $addPoint = static function (int $x, int $y, int $tag) use ($out, $glyph): void {
            if ($out->points() > 32767) {
                throw new TypographyException("Glyph {$glyph}'s charstring draws more than 32767 points.");
            }
            $out->push($x, $y, $tag);
        };
        $segmentStart = static function () use (&$moved, &$movePending, &$pathOpen, &$pathX, &$pathY, $out, &$builder, $addPoint, $glyph): void {
            if (! $moved) {
                throw new TypographyException("Glyph {$glyph}'s charstring draws before its first move.");
            }
            if ($movePending) {
                self::closeContour($out, $builder);
                $builder['x'] = $pathX;
                $builder['y'] = $pathY;
                $movePending = false;
                $pathOpen = true;
            }
            if (! $builder['begun']) {
                $builder['begun'] = true;
                $builder['first'] = $out->points();
                $addPoint($builder['x'], $builder['y'], PHPOutlineTag::ON->value);
            }
        };
        $lineTo = static function (int $x, int $y) use (&$pathX, &$pathY, &$builder, $segmentStart, $addPoint): void {
            if ($pathX === $x && $pathY === $y) {
                return;
            }
            $segmentStart();
            $pathX = $builder['x'] = $x;
            $pathY = $builder['y'] = $y;
            $addPoint($x, $y, PHPOutlineTag::ON->value);
        };
        $lineBy = static function (int $dx, int $dy) use (&$curX, &$curY, $lineTo): void {
            $curX = PHPFontBytes::addInt32($curX, $dx);
            $curY = PHPFontBytes::addInt32($curY, $dy);
            $lineTo($curX, $curY);
        };
        $curveTo = static function (int $x1, int $y1, int $x2, int $y2, int $x3, int $y3) use (&$curX, &$curY, &$pathX, &$pathY, &$builder, $segmentStart, $addPoint): void {
            $segmentStart();
            $addPoint($x1, $y1, PHPOutlineTag::CUBIC->value);
            $addPoint($x2, $y2, PHPOutlineTag::CUBIC->value);
            $addPoint($x3, $y3, PHPOutlineTag::ON->value);
            $curX = $pathX = $builder['x'] = $x3;
            $curY = $pathY = $builder['y'] = $y3;
        };
        $closeOpenPath = static function () use (&$pathOpen, &$movePending, &$startX, &$startY, $lineTo): void {
            if ($pathOpen) {
                $lineTo($startX, $startY);
                $movePending = true;
                $pathOpen = false;
            }
        };
        $moveTo = static function () use (&$curX, &$curY, &$startX, &$startY, &$pathX, &$pathY, &$moved, &$movePending, &$maskSet, $closeOpenPath): void {
            $closeOpenPath();
            $startX = $pathX = $curX;
            $startY = $pathY = $curY;
            $moved = true;
            $movePending = true;
            $maskSet = true;
        };
        $checkWidth = static function (int $expected, string $opName) use (&$stack, &$haveWidth, $cff2, $glyph): void {
            $cnt = count($stack);
            $width = ! $cff2 && ! $haveWidth && $cnt === $expected + 1;
            if ($cnt !== $expected && ! $width) {
                throw new TypographyException("Glyph {$glyph}'s charstring gives {$opName} {$cnt} operands; it takes {$expected}.");
            }
            $haveWidth = true;
        };
        $doStems = static function (bool $allowEmpty) use (&$stack, &$haveWidth, &$maskSet, &$stems, $cff2, $glyph): void {
            $cnt = count($stack);
            $width = ($cnt & 1) !== 0;
            if ($width && ($cff2 || $haveWidth)) {
                throw new TypographyException("Glyph {$glyph}'s charstring gives stems an odd number of edges.");
            }
            if ($cnt < ($width ? 3 : 2) && ! $allowEmpty) {
                throw new TypographyException("Glyph {$glyph}'s charstring declares a stem hint with no stem.");
            }
            if ($cnt > ($width ? 1 : 0) && $maskSet) {
                throw new TypographyException("Glyph {$glyph}'s charstring declares stems after its hint mask is fixed.");
            }
            $stems += intdiv($cnt - ($width ? 1 : 0), 2);
            if ($stems > 96) {
                throw new TypographyException("Glyph {$glyph}'s charstring declares more than 96 stems.");
            }
            $haveWidth = true;
            $stack = [];
        };

        for (;;) {
            if ($instructions === 0) {
                throw new TypographyException("Glyph {$glyph}'s charstring runs past its 20000000 instructions.");
            }
            $instructions--;
            $buf = &$levels[$level];
            // The end of a subroutine's bytes is its return, and the end of the charstring's its endchar.
            if ($buf['at'] === $buf['bytes']->length) {
                unset($buf);
                if ($level > 0) {
                    $level--;
                    continue;
                }
                if ($cff2) {
                    if ($stack !== []) {
                        throw new TypographyException("Glyph {$glyph}'s charstring ends with numbers no operator takes.");
                    }
                    $closeOpenPath();

                    return;
                }
                $op = 14;
            } else {
                $op = $buf['bytes']->u8($buf['at']++);
            }
            if ($op >= 32 || $op === 28) {
                if ($op === 28) {
                    $b1 = $readByte($buf);
                    $b2 = $readByte($buf);
                    $push(PHPFontBytes::toInt16(($b1 << 8) | $b2), false);
                } elseif ($op <= 246) {
                    $push($op - 139, false);
                } elseif ($op <= 254) {
                    $b1 = $readByte($buf);
                    $v = $op <= 250 ? ($op - 247) * 256 + $b1 + 108 : -($op - 251) * 256 - $b1 - 108;
                    $push($v, false);
                } else {
                    $u = $buf['bytes']->u32($buf['at']);
                    if (is_null($u)) {
                        throw new TypographyException("Glyph {$glyph}'s charstring ends inside a number.");
                    }
                    $buf['at'] += 4;
                    $push(PHPFontBytes::toInt32($u), true);
                }
                unset($buf);
                continue;
            }

            switch ($op) {
                case 1:
                case 3:
                case 18:
                case 23:
                    $doStems(false);
                    break;
                case 19:
                case 20:
                    $doStems(true);
                    if ($op === 19) {
                        $maskSet = true;
                    }
                    $maskBytes = intdiv($stems + 7, 8);
                    for ($i = 0; $i < $maskBytes; $i++) {
                        $readByte($buf);
                    }
                    break;
                case 21:
                case 22:
                case 4:
                    $dx = 0;
                    $dy = 0;
                    $checkWidth($op === 21 ? 2 : 1, $op === 21 ? 'rmoveto' : ($op === 22 ? 'hmoveto' : 'vmoveto'));
                    if ($op === 21) {
                        $dy = $popFixed();
                        $dx = $popFixed();
                    } elseif ($op === 22) {
                        $dx = $popFixed();
                    } else {
                        $dy = $popFixed();
                    }
                    $curX = PHPFontBytes::addInt32($curX, $dx);
                    $curY = PHPFontBytes::addInt32($curY, $dy);
                    $moveTo();
                    $stack = [];
                    break;
                case 5:
                    $cnt = count($stack);
                    if ($cnt < 2 || $cnt % 2 !== 0) {
                        throw new TypographyException("Glyph {$glyph}'s charstring gives rlineto no pairs, or half a pair.");
                    }
                    for ($i = 0; $i < $cnt; $i += 2) {
                        $lineBy($realAt($stack, $i), $realAt($stack, $i + 1));
                    }
                    $stack = [];
                    break;
                case 6:
                case 7:
                    $cnt = count($stack);
                    if ($cnt === 0) {
                        throw new TypographyException("Glyph {$glyph}'s charstring gives a line no operand.");
                    }
                    $isX = $op === 6;
                    for ($i = 0; $i < $cnt; $i++, $isX = ! $isX) {
                        $d = $realAt($stack, $i);
                        $lineBy($isX ? $d : 0, $isX ? 0 : $d);
                    }
                    $stack = [];
                    break;
                case 8:
                case 24:
                case 25:
                    $cnt = count($stack);
                    if (($op === 8 && ($cnt < 6 || $cnt % 6 !== 0))
                        || ($op === 24 && ($cnt < 8 || ($cnt - 2) % 6 !== 0))
                        || ($op === 25 && ($cnt < 8 || $cnt % 2 !== 0))) {
                        throw new TypographyException("Glyph {$glyph}'s charstring gives a curve operator a count of operands it does not take.");
                    }
                    $curves = $op === 8 ? intdiv($cnt, 6) : ($op === 24 ? intdiv($cnt - 2, 6) : 1);
                    $lines = $op === 25 ? intdiv($cnt - 6, 2) : ($op === 24 ? 1 : 0);
                    $i = 0;
                    if ($op === 25) {
                        for ($l = 0; $l < $lines; $l++, $i += 2) {
                            $lineBy($realAt($stack, $i), $realAt($stack, $i + 1));
                        }
                    }
                    for ($c = 0; $c < $curves; $c++, $i += 6) {
                        $x1 = PHPFontBytes::addInt32($realAt($stack, $i), $curX);
                        $y1 = PHPFontBytes::addInt32($realAt($stack, $i + 1), $curY);
                        $x2 = PHPFontBytes::addInt32($realAt($stack, $i + 2), $x1);
                        $y2 = PHPFontBytes::addInt32($realAt($stack, $i + 3), $y1);
                        $x3 = PHPFontBytes::addInt32($realAt($stack, $i + 4), $x2);
                        $y3 = PHPFontBytes::addInt32($realAt($stack, $i + 5), $y2);
                        $curveTo($x1, $y1, $x2, $y2, $x3, $y3);
                    }
                    if ($op === 24) {
                        $lineBy($realAt($stack, $i), $realAt($stack, $i + 1));
                    }
                    $stack = [];
                    break;
                case 26:
                case 27:
                    $vv = $op === 26;
                    $cnt = count($stack);
                    if ($cnt < 4 || $cnt % 4 > 1) {
                        throw new TypographyException("Glyph {$glyph}'s charstring gives vvcurveto or hhcurveto a count of operands it does not take.");
                    }
                    $i = 0;
                    while ($i < $cnt) {
                        $x1 = $curX;
                        $y1 = $curY;
                        if ((($cnt - $i) & 1) !== 0) {
                            if ($vv) {
                                $x1 = PHPFontBytes::addInt32($realAt($stack, $i), $curX);
                            } else {
                                $y1 = PHPFontBytes::addInt32($realAt($stack, $i), $curY);
                            }
                            $i++;
                        }
                        if ($vv) {
                            $y1 = PHPFontBytes::addInt32($realAt($stack, $i), $curY);
                        } else {
                            $x1 = PHPFontBytes::addInt32($realAt($stack, $i), $curX);
                        }
                        $x2 = PHPFontBytes::addInt32($realAt($stack, $i + 1), $x1);
                        $y2 = PHPFontBytes::addInt32($realAt($stack, $i + 2), $y1);
                        $x3 = $vv ? $x2 : PHPFontBytes::addInt32($realAt($stack, $i + 3), $x2);
                        $y3 = $vv ? PHPFontBytes::addInt32($realAt($stack, $i + 3), $y2) : $y2;
                        $curveTo($x1, $y1, $x2, $y2, $x3, $y3);
                        $i += 4;
                    }
                    $stack = [];
                    break;
                case 30:
                case 31:
                    $horizontal = $op === 31;
                    $cnt = count($stack);
                    if ($cnt < 4 || $cnt % 4 > 1) {
                        throw new TypographyException("Glyph {$glyph}'s charstring gives vhcurveto or hvcurveto a count of operands it does not take.");
                    }
                    for ($i = 0; $i < $cnt; $i += 4) {
                        if ($horizontal) {
                            $x1 = PHPFontBytes::addInt32($realAt($stack, $i), $curX);
                            $y1 = $curY;
                            $x2 = PHPFontBytes::addInt32($realAt($stack, $i + 1), $x1);
                            $y2 = PHPFontBytes::addInt32($realAt($stack, $i + 2), $y1);
                            $y3 = PHPFontBytes::addInt32($realAt($stack, $i + 3), $y2);
                            $x3 = $cnt - $i === 5 ? PHPFontBytes::addInt32($realAt($stack, $i + 4), $x2) : $x2;
                        } else {
                            $x1 = $curX;
                            $y1 = PHPFontBytes::addInt32($realAt($stack, $i), $curY);
                            $x2 = PHPFontBytes::addInt32($realAt($stack, $i + 1), $x1);
                            $y2 = PHPFontBytes::addInt32($realAt($stack, $i + 2), $y1);
                            $x3 = PHPFontBytes::addInt32($realAt($stack, $i + 3), $x2);
                            $y3 = $cnt - $i === 5 ? PHPFontBytes::addInt32($realAt($stack, $i + 4), $y2) : $y2;
                        }
                        if ($cnt - $i === 5) {
                            $i++;
                        }
                        $horizontal = ! $horizontal;
                        $curveTo($x1, $y1, $x2, $y2, $x3, $y3);
                    }
                    $stack = [];
                    break;
                case 10:
                case 29:
                    $subrs = $op === 10 ? $local : $global;
                    $v = $popInt();
                    if ($level === 16) {
                        throw new TypographyException("Glyph {$glyph}'s charstring nests subroutines deeper than 16.");
                    }
                    $bias = $subrs['count'] < 1240 ? 107 : ($subrs['count'] < 33900 ? 1131 : 32768);
                    $number = $v + $bias;
                    if ($number < 0 || $number >= $subrs['count']) {
                        $which = $op === 10 ? 'local' : 'global';
                        throw new TypographyException("Glyph {$glyph}'s charstring calls {$which} subroutine {$v} of {$subrs['count']}.");
                    }
                    unset($buf);
                    $level++;
                    $levels[$level] = ['bytes' => PHPCff::indexGet($subrs, $number), 'at' => 0];
                    break;
                case 11:
                    if ($cff2) {
                        throw new TypographyException("Glyph {$glyph}'s charstring uses operator 11, which CFF2 reserves.");
                    }
                    if ($level === 0) {
                        throw new TypographyException("Glyph {$glyph}'s charstring returns from the glyph's own charstring.");
                    }
                    unset($buf);
                    $level--;
                    break;
                case 14:
                    if ($cff2) {
                        throw new TypographyException("Glyph {$glyph}'s charstring uses operator 14, which CFF2 reserves.");
                    }
                    unset($buf);
                    $cnt = count($stack);
                    if ($cnt === 0 || $cnt === 1) {
                        $checkWidth(0, 'endchar');
                        $closeOpenPath();

                        return;
                    }
                    $checkWidth(4, 'endchar');
                    $closeOpenPath();
                    if ($seac) {
                        throw new TypographyException("Glyph {$glyph}'s charstring nests a seac in a seac component.");
                    }
                    $achar = $popInt();
                    $bchar = $popInt();
                    $ady = $popFixed();
                    $adx = $popFixed();
                    $accent = self::seacGlyph($charstrings, $charset, $achar, $glyph);
                    $base = self::seacGlyph($charstrings, $charset, $bchar, $glyph);
                    self::executeRun(
                        $cff2, $maxstack, $global, $local, $charstrings, $charset, $ivs, $normalized,
                        $initialVsindex, $glyph, $accent, true, $adx, $ady, $out, $builder, $random, $instructions,
                    );
                    self::executeRun(
                        $cff2, $maxstack, $global, $local, $charstrings, $charset, $ivs, $normalized,
                        $initialVsindex, $glyph, $base, true, 0, 0, $out, $builder, $random, $instructions,
                    );

                    return;
                case 15:
                    if (! $cff2) {
                        throw new TypographyException("Glyph {$glyph}'s charstring uses operator 15, which Type 2 reserves.");
                    }
                    if ($blended) {
                        throw new TypographyException("Glyph {$glyph}'s charstring sets vsindex after a blend.");
                    }
                    $v = $popInt();
                    if ($stack !== [] || $v < 0 || is_null($ivs) || $v >= count($ivs->data)) {
                        throw new TypographyException("Glyph {$glyph}'s charstring sets vsindex {$v}, which the variation store lacks.");
                    }
                    $vsindex = $v;
                    break;
                case 16:
                    if (! $cff2) {
                        throw new TypographyException("Glyph {$glyph}'s charstring uses operator 16, which Type 2 reserves.");
                    }
                    if (is_null($ivs)) {
                        throw new TypographyException("Glyph {$glyph}'s charstring blends in a table with no variation store.");
                    }
                    $n = $popInt();
                    if (is_null($scalars)) {
                        if ($vsindex >= count($ivs->data)) {
                            throw new TypographyException("Glyph {$glyph}'s charstring blends with vsindex {$vsindex}, which the variation store lacks.");
                        }
                        $scalars = $ivs->cff2Scalars($vsindex, $normalized);
                    }
                    $regions = count($scalars);
                    $operands = ($n < 0 ? 0 : $n) * ($regions + 1);
                    if ($n < 0 || $operands > count($stack)) {
                        throw new TypographyException("Glyph {$glyph}'s charstring blends {$n} values from ".count($stack).' numbers.');
                    }
                    $base = count($stack) - $operands;
                    $delta = $base + $n;
                    for ($i = 0; $i < $n; $i++) {
                        $sum = $realAt($stack, $base + $i);
                        for ($r = 0; $r < $regions; $r++) {
                            $sum = PHPFontBytes::addInt32($sum, PHPFontBytes::toInt32(PHPFontBytes::mulFix($scalars[$r], $realAt($stack, $delta++))));
                        }
                        $stack[$base + $i] = [$sum, true];
                    }
                    $stack = array_slice($stack, 0, $base + $n);
                    $blended = true;
                    break;
                case 12:
                    $b1 = $readByte($buf);
                    self::executeEscape(
                        $cff2, $b1, $glyph, $stack, $storage, $random, $curX, $curY, $maskSet,
                        $realAt, $push, $popFixed, $popInt, $curveTo,
                    );
                    break;
                default:
                    $kind = $cff2 ? 'CFF2' : 'Type 2';
                    throw new TypographyException("Glyph {$glyph}'s charstring uses operator {$op}, which {$kind} reserves.");
            }
            unset($buf);
        }
    }

    /**
     * @param list<array{int, bool}> $stack
     * @param list<int> $storage
     */
    private static function executeEscape(
        bool $cff2,
        int $op,
        int $glyph,
        array &$stack,
        array &$storage,
        int &$random,
        int $curX,
        int $curY,
        bool &$maskSet,
        callable $realAt,
        callable $push,
        callable $popFixed,
        callable $popInt,
        callable $curveTo,
    ): void {
        if ($op === 34 || $op === 35 || $op === 36 || $op === 37) {
            $maskSet = true;
            $specs = [
                34 => [[true, false, true, true, true, false, true, false, true, false, true, false], 7, false],
                35 => [[true, true, true, true, true, true, true, true, true, true, true, true], 13, false],
                36 => [[true, true, true, true, true, false, true, false, true, true, true, false], 9, false],
                37 => [[true, true, true, true, true, true, true, true, true, true, false, false], 11, true],
            ];
            [$read, $expected, $conditional] = $specs[$op];
            if (count($stack) !== $expected) {
                throw new TypographyException("Glyph {$glyph}'s charstring gives a flex ".count($stack)." operands; it takes {$expected}.");
            }
            $vals = array_fill(0, 14, 0);
            $vals[0] = $curX;
            $vals[1] = $curY;
            $hflex = ! $read[9];
            $idx = 0;
            for ($i = 0; $i < ($hflex ? 9 : 10); $i++) {
                $vals[$i + 2] = $vals[$i];
                if ($read[$i]) {
                    $vals[$i + 2] = PHPFontBytes::addInt32($vals[$i + 2], $realAt($stack, $idx++));
                }
            }
            if ($hflex) {
                $vals[11] = $curY;
            }
            if ($conditional) {
                $sx = PHPFontBytes::subInt32($vals[10], $curX);
                $sy = PHPFontBytes::subInt32($vals[11], $curY);
                $last = $realAt($stack, $idx);
                $sx = $sx < 0 ? PHPFontBytes::toInt32(-$sx) : $sx;
                $sy = $sy < 0 ? PHPFontBytes::toInt32(-$sy) : $sy;
                if ($sx > $sy) {
                    $vals[12] = PHPFontBytes::addInt32($vals[10], $last);
                    $vals[13] = $curY;
                } else {
                    $vals[12] = $curX;
                    $vals[13] = PHPFontBytes::addInt32($vals[11], $last);
                }
            } else {
                $vals[12] = $read[10] ? PHPFontBytes::addInt32($vals[10], $realAt($stack, $idx++)) : $curX;
                $vals[13] = $read[11] ? PHPFontBytes::addInt32($vals[11], $realAt($stack, $idx)) : $curY;
            }
            for ($j = 0; $j < 2; $j++) {
                $curveTo($vals[$j * 6 + 2], $vals[$j * 6 + 3], $vals[$j * 6 + 4], $vals[$j * 6 + 5], $vals[$j * 6 + 6], $vals[$j * 6 + 7]);
            }
            $stack = [];

            return;
        }
        if ($cff2) {
            throw new TypographyException("Glyph {$glyph}'s charstring uses operator 12 {$op}, which CFF2 reserves.");
        }
        switch ($op) {
            case 0:
                if ($stack !== []) {
                    throw new TypographyException("Glyph {$glyph}'s charstring gives dotsection operands.");
                }

                return;
            case 3:
            case 4:
            case 15:
                $c = $popFixed();
                $a = $popFixed();
                $push($op === 3 ? ($a !== 0 && $c !== 0 ? 1 : 0) : ($op === 4 ? ($a !== 0 || $c !== 0 ? 1 : 0) : ($a === $c ? 1 : 0)), false);

                return;
            case 5:
                $a = $popFixed();
                $push($a === 0 ? 1 : 0, false);

                return;
            case 9:
                $a = $popFixed();
                $push($a === -0x80000000 ? 0x7FFFFFFF : ($a < 0 ? -$a : $a), true);

                return;
            case 14:
                $a = $popFixed();
                $push($a === -0x80000000 ? 0x7FFFFFFF : -$a, true);

                return;
            case 10:
            case 11:
                $c = $popFixed();
                $a = $popFixed();
                $push($op === 10 ? PHPFontBytes::addInt32($a, $c) : PHPFontBytes::subInt32($a, $c), true);

                return;
            case 12:
                $c = $popFixed();
                $a = $popFixed();
                $push(PHPFontBytes::toInt32(PHPFontBytes::divFix($a, $c)), true);

                return;
            case 24:
                $c = $popFixed();
                $a = $popFixed();
                $push(PHPFontBytes::toInt32(PHPFontBytes::mulFix($a, $c)), true);

                return;
            case 26:
                $a = $popFixed();
                if ($a > 0) {
                    $root = $a < 10 ? $a : ($a >> 1);
                    for (;;) {
                        $next = ($root + PHPFontBytes::divFix($a, $root) + 1) >> 1;
                        if ($next === $root) {
                            break;
                        }
                        $root = $next;
                    }
                    $a = PHPFontBytes::toInt32($next);
                } else {
                    $a = 0;
                }
                $push($a, true);

                return;
            case 18:
                $popFixed();

                return;
            case 20:
                $c = $popInt();
                $a = $popFixed();
                if ($c < 0 || $c >= 32) {
                    throw new TypographyException("Glyph {$glyph}'s charstring puts a value outside its 32 transient places.");
                }
                $storage[$c] = $a;

                return;
            case 21:
                $c = $popInt();
                if ($c < 0 || $c >= 32) {
                    throw new TypographyException("Glyph {$glyph}'s charstring gets a value outside its 32 transient places.");
                }
                $push($storage[$c], true);

                return;
            case 22:
                $e = $popFixed();
                $d = $popFixed();
                $c = $popFixed();
                $a = $popFixed();
                $push($d <= $e ? $a : $c, true);

                return;
            case 23:
                $a = ($random & 0xFFFF) + 1;
                $random = ($random ^ (($random << 13) & 0xFFFFFFFF)) & 0xFFFFFFFF;
                $random = ($random ^ ($random >> 17)) & 0xFFFFFFFF;
                $random = ($random ^ (($random << 5) & 0xFFFFFFFF)) & 0xFFFFFFFF;
                $push($a, true);

                return;
            case 27:
                $a = $popFixed();
                $push($a, true);
                $push($a, true);

                return;
            case 28:
                $c = $popFixed();
                $a = $popFixed();
                $push($c, true);
                $push($a, true);

                return;
            case 29:
                $c = $popInt();
                $cnt = count($stack);
                if ($cnt === 0) {
                    throw new TypographyException("Glyph {$glyph}'s charstring indexes an empty stack.");
                }
                if ($c >= 0 && $c >= $cnt) {
                    throw new TypographyException("Glyph {$glyph}'s charstring indexes past the bottom of its stack.");
                }
                $push($realAt($stack, $c < 0 ? $cnt - 1 : $cnt - 1 - $c), true);

                return;
            case 30:
                $c = $popInt();
                $a = $popInt();
                if ($a < 0 || $a > count($stack)) {
                    throw new TypographyException("Glyph {$glyph}'s charstring rolls more entries than its stack holds.");
                }
                if ($a >= 2) {
                    $shift = $c < 0 ? -((-$c) % $a) : ($c % $a);
                    if ($shift !== 0) {
                        $last = [0, false];
                        $start = -1;
                        $idx = -1;
                        for ($i = 0; $i < $a; $i++) {
                            if ($start === $idx) {
                                $start++;
                                $idx = $start;
                                $last = $stack[$idx];
                            }
                            $idx += $shift;
                            if ($idx >= $a) {
                                $idx -= $a;
                            } elseif ($idx < 0) {
                                $idx += $a;
                            }
                            $tmp = $stack[$idx];
                            $stack[$idx] = $last;
                            $last = $tmp;
                        }
                    }
                }

                return;
            default:
                throw new TypographyException("Glyph {$glyph}'s charstring uses operator 12 {$op}, which Type 2 charstrings reserve.");
        }
    }

    /**
     * @param array{x: int, y: int, begun: bool, first: int} $builder
     */
    private static function closeContour(PHPOutlineBuilder $out, array &$builder): void
    {
        if (! $builder['begun']) {
            return;
        }
        $builder['begun'] = false;
        $n = $out->points();
        if ($builder['first'] === $n) {
            return;
        }
        if ($n - $builder['first'] > 1
            && $out->tag($n - 1) === PHPOutlineTag::ON->value
            && $out->x($builder['first']) === $out->x($n - 1)
            && $out->y($builder['first']) === $out->y($n - 1)) {
            $out->pop();
            $n--;
        }
        if ($n - $builder['first'] === 1) {
            $out->pop();

            return;
        }
        $out->endContour();
    }

    /**
     * @param array{count: int, offSize: int, offsets: ?PHPFontBytes, data: ?PHPFontBytes} $charstrings
     * @param ?CData $charset uint16_t, each glyph's SID; null for CFF2
     */
    private static function seacGlyph(array $charstrings, ?CData $charset, int $code, int $glyph): PHPFontBytes
    {
        $encoding = [
            0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0,
            0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0,
            1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16,
            17, 18, 19, 20, 21, 22, 23, 24, 25, 26, 27, 28, 29, 30, 31, 32,
            33, 34, 35, 36, 37, 38, 39, 40, 41, 42, 43, 44, 45, 46, 47, 48,
            49, 50, 51, 52, 53, 54, 55, 56, 57, 58, 59, 60, 61, 62, 63, 64,
            65, 66, 67, 68, 69, 70, 71, 72, 73, 74, 75, 76, 77, 78, 79, 80,
            81, 82, 83, 84, 85, 86, 87, 88, 89, 90, 91, 92, 93, 94, 95, 0,
            0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0,
            0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0,
            0, 96, 97, 98, 99, 100, 101, 102, 103, 104, 105, 106, 107, 108, 109, 110,
            0, 111, 112, 113, 114, 0, 115, 116, 117, 118, 119, 120, 121, 122, 0, 123,
            0, 124, 125, 126, 127, 128, 129, 130, 131, 0, 132, 133, 0, 134, 135, 136,
            137, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0,
            0, 138, 0, 139, 0, 0, 0, 0, 140, 141, 142, 143, 0, 0, 0, 0,
            0, 144, 0, 0, 0, 145, 0, 0, 146, 147, 148, 149, 0, 0, 0, 0,
        ];
        if ($code >= 0 && $code <= 255) {
            $sid = $encoding[$code];
            for ($g = 0; $g < $charstrings['count']; $g++) {
                if (! is_null($charset) && $charset[$g] === $sid) {
                    return PHPCff::indexGet($charstrings, $g);
                }
            }
        }
        throw new TypographyException("Glyph {$glyph}'s seac names standard code {$code}, which no glyph of the charset has.");
    }
}
