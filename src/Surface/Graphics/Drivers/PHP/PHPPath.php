<?php

namespace Surface\Graphics\Drivers\PHP;

use FFI;
use Surface\Contracts\NutsAndBolts\PathBuilder;
use Surface\NutsAndBolts\PathMemory;

/**
 * The php driver's path: a range of its recorder's blocks, laid out as PathMemory says, written into as the author's
 * calls are made. It checks nothing it is given: its caller is trusted to start with moveTo(), to give finite numbers
 * and to add nothing to a kept path. A segment after close() starts a new subpath at the closed one's start, as a
 * Path's does: that is the layout, not a check. While it is its block's writer its end is
 * the block's, and a segment moves the block's end alone. A path that is added to when it is not the writer, or when
 * its block is full, first moves what it has to where there is room, by a native copy of the kinds and one of the
 * numbers, and is that block's writer.
 *
 * What a recorded call or a group's clip holds, and so what a reader or clip() is handed, is a kept path: the same
 * range, not copied, which is not added to. The author's path goes on after it.
 *
 * It is made by its recorder, which sets $block and $maker. It cannot be cloned.
 */
final class PHPPath implements PathBuilder
{
    /** A bit of $state: the last segment is a close, so the next one first moves to the start of that subpath. */
    private const int CLOSED = 1;

    /** A bit of $state: the path is one a recorder keeps. */
    private const int KEPT = 2;

    /** A bit of $state: the path has no segment yet. */
    private const int EMPTY = 4;

    /** The block the path is in; for a path with no segment, the one that was current when it was made. */
    public PHPBlock $block;

    /** The number of the recorder whose path this is. */
    public int $maker = 0;

    public int $firstKind = 0;

    public int $firstNumber = 0;

    /** Where the path ends, while it is not its block's writer. */
    public int $endKind = 0;

    public int $endNumber = 0;

    /** Where the numbers of the open subpath's M are, counted from the path's first number. */
    private int $moveAt = 0;

    /** 0 for a path whose subpath is open: any bit sends a segment that goes on from it the slow way. */
    private int $state = self::EMPTY;

    /** A kept path's memory, made the first time it is asked for: a kept path does not change. */
    private ?PathMemory $memory = null;

    public function moveTo(float $x, float $y): static
    {
        $block = $this->block;
        $at = $block->usedNumbers;
        if ($block->writer !== $this || $at + 2 > $block->size) {
            $block = $this->move(2);
            $at = $block->usedNumbers;
        }
        $block->kinds[$block->usedKinds++] = 77;
        $block->numbers[$at] = $x;
        $block->numbers[$at + 1] = $y;
        $block->usedNumbers = $at + 2;
        $this->moveAt = $at - $this->firstNumber;
        $this->state = 0;

        return $this;
    }

    public function lineTo(float $x, float $y): static
    {
        if ($this->state !== 0) {
            $this->ready();
        }
        $block = $this->block;
        $at = $block->usedNumbers;
        if ($block->writer !== $this || $at + 2 > $block->size) {
            $block = $this->move(2);
            $at = $block->usedNumbers;
        }
        $block->kinds[$block->usedKinds++] = 76;
        $block->numbers[$at] = $x;
        $block->numbers[$at + 1] = $y;
        $block->usedNumbers = $at + 2;

        return $this;
    }

    public function quadTo(float $cx, float $cy, float $x, float $y): static
    {
        if ($this->state !== 0) {
            $this->ready();
        }
        $block = $this->block;
        $at = $block->usedNumbers;
        if ($block->writer !== $this || $at + 4 > $block->size) {
            $block = $this->move(4);
            $at = $block->usedNumbers;
        }
        $block->kinds[$block->usedKinds++] = 81;
        $block->numbers[$at] = $cx;
        $block->numbers[$at + 1] = $cy;
        $block->numbers[$at + 2] = $x;
        $block->numbers[$at + 3] = $y;
        $block->usedNumbers = $at + 4;

        return $this;
    }

    public function cubicTo(float $c1x, float $c1y, float $c2x, float $c2y, float $x, float $y): static
    {
        if ($this->state !== 0) {
            $this->ready();
        }
        $block = $this->block;
        $at = $block->usedNumbers;
        if ($block->writer !== $this || $at + 6 > $block->size) {
            $block = $this->move(6);
            $at = $block->usedNumbers;
        }
        $block->kinds[$block->usedKinds++] = 67;
        $block->numbers[$at] = $c1x;
        $block->numbers[$at + 1] = $c1y;
        $block->numbers[$at + 2] = $c2x;
        $block->numbers[$at + 3] = $c2y;
        $block->numbers[$at + 4] = $x;
        $block->numbers[$at + 5] = $y;
        $block->usedNumbers = $at + 6;

        return $this;
    }

    /** Joins the end of the subpath to its start; nothing when no subpath is open. */
    public function close(): static
    {
        if ($this->state !== 0) {
            return $this;
        }
        $block = $this->block;
        if ($block->writer !== $this) {
            $block = $this->move(0);
        }
        $block->kinds[$block->usedKinds++] = 90;
        $this->state = self::CLOSED;

        return $this;
    }

    /** The segments as lists, worked out from the memory. */
    public function ops(): array
    {
        $block = $this->block;
        $end = $block->writer === $this ? $block->usedKinds : $this->endKind;
        $kinds = $block->kinds;
        $numbers = $block->numbers;
        $at = $this->firstNumber;
        $ops = [];
        for ($i = $this->firstKind; $i < $end; $i++) {
            $kind = $kinds[$i];
            $op = [chr($kind)];
            for ($left = match ($kind) { 77, 76 => 2, 81 => 4, 67 => 6, 90 => 0 }; $left > 0; $left--) {
                $op[] = $numbers[$at++];
            }
            $ops[] = $op;
        }

        return $ops;
    }

    /** The box of every point and control point, [x0, y0, x1, y1]; null for a path with no point. */
    public function bounds(): ?array
    {
        $block = $this->block;
        $end = $block->writer === $this ? $block->usedNumbers : $this->endNumber;
        if ($end === $this->firstNumber) {
            return null;
        }
        $numbers = $block->numbers;
        $xs = [];
        $ys = [];
        for ($i = $this->firstNumber; $i < $end; $i += 2) {
            $xs[] = $numbers[$i];
            $ys[] = $numbers[$i + 1];
        }

        return [min($xs), min($ys), max($xs), max($ys)];
    }

    /** Read from the memory: at most six kinds and ten numbers, whatever the path's length. */
    public function rect(): ?array
    {
        [$end] = $this->ends();
        $count = $end - $this->firstKind;
        if ($count < 4 || $count > 6) {
            return null;
        }
        $kinds = $this->block->kinds;
        $first = $this->firstKind;
        if ($kinds[$first] !== 77 || $kinds[$first + 1] !== 76 || $kinds[$first + 2] !== 76 || $kinds[$first + 3] !== 76) {
            return null;
        }
        $lines = $count > 4 && $kinds[$first + 4] === 76 ? 4 : 3;
        $after = $count - 1 - $lines;
        if ($after > 1 || ($after === 1 && $kinds[$first + $count - 1] !== 90)) {
            return null;
        }
        $numbers = $this->block->numbers;
        $at = $this->firstNumber;
        [$x0, $y0, $x1, $y1] = [$numbers[$at], $numbers[$at + 1], $numbers[$at + 2], $numbers[$at + 3]];
        [$x2, $y2, $x3, $y3] = [$numbers[$at + 4], $numbers[$at + 5], $numbers[$at + 6], $numbers[$at + 7]];
        if ($lines === 4 && ($numbers[$at + 8] !== $x0 || $numbers[$at + 9] !== $y0)) {
            return null;
        }
        $levelFirst = $y0 === $y1 && $x0 !== $x1 && $x1 === $x2 && $y1 !== $y2 && $y2 === $y3 && $x2 !== $x3 && $x3 === $x0 && $y3 !== $y0;
        $uprightFirst = $x0 === $x1 && $y0 !== $y1 && $y1 === $y2 && $x1 !== $x2 && $x2 === $x3 && $y2 !== $y3 && $y3 === $y0 && $x3 !== $x0;
        if (! $levelFirst && ! $uprightFirst) {
            return null;
        }

        return [min($x0, $x2), min($y0, $y2), max($x0, $x2), max($y0, $y2)];
    }

    public function memory(): PathMemory
    {
        if ($this->memory !== null) {
            return $this->memory;
        }
        if ($this->state & self::EMPTY) {
            return new PathMemory(0, 0, 0, 0, $this);
        }
        $block = $this->block;
        $writes = $block->writer === $this;
        $memory = new PathMemory(
            $block->kindsAddress + $this->firstKind,
            ($writes ? $block->usedKinds : $this->endKind) - $this->firstKind,
            $block->numbersAddress + 8 * $this->firstNumber,
            ($writes ? $block->usedNumbers : $this->endNumber) - $this->firstNumber,
            $block->owner,
        );
        if ($this->state & self::KEPT) {
            $this->memory = $memory;
        }

        return $memory;
    }

    /** Whether $other has the same segments: the same path, or the same kinds and the same bytes of numbers. */
    public function same(self $other): bool
    {
        if ($other === $this) {
            return true;
        }
        [$kinds, $numbers] = $this->ends();
        [$otherKinds, $otherNumbers] = $other->ends();
        $count = $kinds - $this->firstKind;
        $numberCount = $numbers - $this->firstNumber;
        if ($count !== $otherKinds - $other->firstKind || $numberCount !== $otherNumbers - $other->firstNumber) {
            return false;
        }

        return $count === 0 || (
            FFI::memcmp($this->block->kindsPointer + $this->firstKind, $other->block->kindsPointer + $other->firstKind, $count) === 0
            && ($numberCount === 0 || FFI::memcmp($this->block->numbersPointer + $this->firstNumber, $other->block->numbersPointer + $other->firstNumber, 8 * $numberCount) === 0)
        );
    }

    /** The path as it is now, for a recorder to keep: the same range, with the same maker; a kept path is its own. */
    public function kept(): self
    {
        if ($this->state & self::KEPT) {
            return $this;
        }
        $kept = clone $this;
        $block = $this->block;
        if ($block->writer === $this) {
            $kept->endKind = $block->usedKinds;
            $kept->endNumber = $block->usedNumbers;
        }
        $kept->state |= self::KEPT;

        return $kept;
    }

    /** A copy made from outside would not know where it ends while this path is the writer. */
    private function __clone() {}

    /** @return array{int, int} Where the path ends: its kinds, its numbers. */
    private function ends(): array
    {
        $block = $this->block;

        return $block->writer === $this ? [$block->usedKinds, $block->usedNumbers] : [$this->endKind, $this->endNumber];
    }

    /**
     * Takes the end of a block with room for $numbers more numbers, moves what the path has there, and makes the path
     * that block's writer. A path with no segment has nothing to move.
     */
    private function move(int $numbers): PHPBlock
    {
        $from = $this->block;
        if (($this->state & self::EMPTY) && $from === $from->blocks->current && $from->usedNumbers + $numbers <= $from->size) {
            $from->release();
            $from->writer = $this;
            $this->firstKind = $from->usedKinds;
            $this->firstNumber = $from->usedNumbers;

            return $from;
        }
        if ($from->writer === $this) {
            $from->release();
        }
        $haveKinds = $this->endKind - $this->firstKind;
        $haveNumbers = $this->endNumber - $this->firstNumber;
        $to = $from->blocks->room($haveNumbers + $numbers);
        $to->release();
        if ($haveKinds > 0) {
            FFI::memcpy($to->kindsPointer + $to->usedKinds, $from->kindsPointer + $this->firstKind, $haveKinds);
            FFI::memcpy($to->numbersPointer + $to->usedNumbers, $from->numbersPointer + $this->firstNumber, 8 * $haveNumbers);
        }
        $this->block = $to;
        $this->firstKind = $to->usedKinds;
        $this->firstNumber = $to->usedNumbers;
        $to->usedKinds += $haveKinds;
        $to->usedNumbers += $haveNumbers;
        $to->writer = $this;

        return $to;
    }

    /** Before a segment that goes on from the current point: after a close, a move to the closed subpath's start. */
    private function ready(): void
    {
        if ($this->state & self::CLOSED) {
            $at = $this->firstNumber + $this->moveAt;
            $this->moveTo($this->block->numbers[$at], $this->block->numbers[$at + 1]);
        }
    }
}
