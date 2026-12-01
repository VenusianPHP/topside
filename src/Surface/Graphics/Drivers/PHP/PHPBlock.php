<?php

namespace Surface\Graphics\Drivers\PHP;

use FFI;
use FFI\CData;

/**
 * One block of the php driver's path memory: an array of kinds and an array of numbers, each filled from the front.
 * What is written is never written again, so a range of it stays as it is for as long as the block is held.
 *
 * Both arrays hold the same count, and room is asked of the numbers alone: a path never has more kinds than numbers,
 * as every segment but a close adds two numbers or more, and a close follows such a segment. So every path in the
 * block, and all of them together, have used no more kinds than numbers.
 *
 * One path at a time is the block's writer: the one whose range ends where the block's written memory ends. It keeps
 * no end of its own while it is; release() gives it one. A block its recorder has left behind has no writer, so a
 * block and its paths do not keep each other alive.
 */
final class PHPBlock
{
    /** How many kinds are written: where the next one goes. */
    public int $usedKinds = 0;

    /** How many numbers are written: where the next one goes. */
    public int $usedNumbers = 0;

    /** The path whose end is this block's, or null. */
    public ?PHPPath $writer = null;

    /** uint8_t[size] */
    public CData $kinds;

    /** double[size] */
    public CData $numbers;

    /** The kinds as a pointer, to copy from and to at a place. */
    public CData $kindsPointer;

    /** The numbers as a pointer, to copy from and to at a place. */
    public CData $numbersPointer;

    public readonly int $kindsAddress;

    public readonly int $numbersAddress;

    /** What a reader of this block's addresses holds. */
    public readonly PHPBlockOwner $owner;

    /**
     * @param PHPBlocks $blocks The memory the block is part of: where a path that outgrows it finds room.
     * @param int $size How many kinds the block takes, and how many numbers.
     */
    public function __construct(public readonly PHPBlocks $blocks, FFI $ffi, public readonly int $size)
    {
        $this->kinds = $ffi->new("uint8_t[{$size}]");
        $this->numbers = $ffi->new("double[{$size}]");
        $this->kindsPointer = $ffi->cast('uint8_t*', $this->kinds);
        $this->numbersPointer = $ffi->cast('double*', $this->numbers);
        $this->kindsAddress = $ffi->cast('uintptr_t', $this->kindsPointer)->cdata;
        $this->numbersAddress = $ffi->cast('uintptr_t', $this->numbersPointer)->cdata;
        $this->owner = new PHPBlockOwner($this->kinds, $this->numbers);
    }

    /** Gives the writer its end, which is the block's, and leaves the block with no writer. */
    public function release(): void
    {
        if ($this->writer !== null) {
            $this->writer->endKind = $this->usedKinds;
            $this->writer->endNumber = $this->usedNumbers;
            $this->writer = null;
        }
    }
}
