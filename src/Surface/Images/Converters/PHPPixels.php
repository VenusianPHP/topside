<?php

namespace Surface\Images\Converters;

use FFI;

/**
 * Memory for pixels, the C library's, freed with the object. It is not FFI's own: FFI::new() ends the process when the
 * memory cannot be had.
 */
final class PHPPixels
{
    private static ?FFI $c = null;

    private function __construct(public readonly int $address) {}

    public function __destruct()
    {
        self::c()->free($this->address);
    }

    private function __clone() {}

    /** Memory of this many bytes; null when it cannot be had. */
    public static function allocate(int $bytes): ?self
    {
        $address = self::c()->malloc($bytes);

        return $address === 0 ? null : new self($address);
    }

    /** Copies $bytes bytes from an address to $offset bytes into this memory. */
    public function copy(int $offset, int $from, int $bytes): void
    {
        self::c()->memcpy($this->address + $offset, $from, $bytes);
    }

    /** The C library's calls, with every address an integer. */
    private static function c(): FFI
    {
        return self::$c ??= FFI::cdef('
            uintptr_t malloc(size_t bytes);
            void free(uintptr_t address);
            uintptr_t memcpy(uintptr_t to, uintptr_t from, size_t bytes);
        ');
    }
}
