<?php

namespace Surface\Typography\Drivers\PHP;

use FFI;
use FFI\CData;
use Surface\Contracts\Typography\TypographyException;

/**
 * Memory the php drivers read and write through FFI: a pointer of a type at an address, the address of a pointer,
 * and memory of their own that lives as long as the CData that holds it.
 */
final class PHPMemory
{
    private static ?FFI $ffi = null;

    private static ?FFI $files = null;

    /** @throws TypographyException When the ffi extension is not loaded. */
    public static function ffi(): FFI
    {
        if (! extension_loaded('ffi')) {
            throw new TypographyException('The php typography drivers read memory through the ffi extension, which is not loaded.');
        }

        return self::$ffi ??= FFI::cdef();
    }

    /** The C library's calls that read a file into memory. */
    public static function files(): FFI
    {
        self::ffi();

        return self::$files ??= FFI::cdef('
            typedef struct FILE FILE;
            FILE *fopen(const char *path, const char *mode);
            size_t fread(void *into, size_t size, size_t count, FILE *file);
            int fclose(FILE *file);
        ');
    }

    /**
     * A pointer to $type at an address, holding the address in storage of its own: a cast shares the storage of what
     * it casts, so a pointer cast from an integer would outlive the integer's storage.
     */
    public static function at(int $address, string $type): CData
    {
        $ffi = self::ffi();
        $pointer = $ffi->new("{$type}*");
        $ffi->cast('uintptr_t*', FFI::addr($pointer))[0] = $address;

        return $pointer;
    }

    /** The address a pointer holds. */
    public static function address(CData $pointer): int
    {
        return self::ffi()->cast('uintptr_t', $pointer)->cdata;
    }

    /** $count values of $type, zeroed, owned by the CData answered; at least one, so it always has an address. */
    public static function owned(string $type, int $count): CData
    {
        return self::ffi()->new("{$type}[".max(1, $count).']');
    }

    /** Memory of its own holding $bytes, copied natively; at least one byte, so it always has an address. */
    public static function bytes(string $bytes): CData
    {
        $owned = self::owned('uint8_t', strlen($bytes));
        if ($bytes !== '') {
            FFI::memcpy($owned, $bytes, strlen($bytes));
        }

        return $owned;
    }

    /** The address of the first value of memory owned(). */
    public static function first(CData $owned, string $type): int
    {
        return self::address(self::ffi()->cast("{$type}*", FFI::addr($owned)));
    }

    /** Copies $bytes bytes from one address to another, natively. */
    public static function copy(int $to, int $from, int $bytes): void
    {
        if ($bytes > 0) {
            FFI::memcpy(self::at($to, 'uint8_t'), self::at($from, 'uint8_t'), $bytes);
        }
    }

    /**
     * A column of 32-bit values, each $step bytes after the one before, to read where it lies: a pointer to $type, and how
     * many values apart two of the column's are. A column whose values lie apart by no whole number of them is copied
     * together first, natively, into memory the pointer is of.
     *
     * @return array{CData, int}
     */
    public static function column(int $address, int $step, int $count, string $type): array
    {
        if ($step % 4 === 0) {
            return [self::at($address, $type), intdiv($step, 4)];
        }
        $together = self::owned($type, $count);
        $first = self::first($together, $type);
        for ($i = 0; $i < $count; $i++) {
            self::copy($first + 4 * $i, $address + $step * $i, 4);
        }

        return [$together, 1];
    }

    /** A signed integer of $bytes bytes, 1, 2, 4 or 8, at an address. */
    public static function signed(int $address, int $bytes): int
    {
        return self::at($address, match ($bytes) { 1 => 'int8_t', 2 => 'int16_t', 4 => 'int32_t', default => 'int64_t' })[0];
    }
}
