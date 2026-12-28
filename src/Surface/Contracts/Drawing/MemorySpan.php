<?php

namespace Surface\Contracts\Drawing;

/**
 * Bytes in memory the caller owns, named by where they start and how many there are. The caller keeps
 * them as they are for as long as what was made from them says it reads them. PHP never reads through
 * the address.
 */
final readonly class MemorySpan
{
    /**
     * @param int $address the first byte
     * @param int $length how many bytes
     */
    public function __construct(
        public int $address,
        public int $length,
    ) {}
}
