<?php

namespace Venusian\Topside\Tests\Fakes;

/** Memory a test holds with ext-posi, which only the tests use: its bytes lie at $address until it is let go. */
final class HeldMemory
{
    public readonly int $address;

    public function __construct(string $bytes)
    {
        $this->address = posi_mem_alloc(max(1, strlen($bytes)));
        if ($bytes !== '') {
            posi_mem_write($this->address, $bytes, 0);
        }
    }

    public function __destruct()
    {
        posi_mem_free($this->address);
    }

    private function __clone() {}

    /** Writes bytes at the address of memory a test holds. */
    public static function write(int $address, string $bytes): void
    {
        if ($bytes !== '') {
            posi_mem_write($address, $bytes, 0);
        }
    }

    /** The bytes at an address, anyone's. */
    public static function read(int $address, int $length): string
    {
        if ($length === 0) {
            return '';
        }
        $copy = posi_mem_alloc($length);
        memcpy($copy, $address, $length);
        $bytes = posi_mem_read($copy, $length, 0);
        posi_mem_free($copy);

        return $bytes;
    }
}
