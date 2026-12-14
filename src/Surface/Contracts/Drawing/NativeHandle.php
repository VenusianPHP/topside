<?php

namespace Surface\Contracts\Drawing;

/**
 * A host's native window object, for whoever draws to make its own graphics surface from. The
 * addresses are integers and PHP never reads through them.
 */
final readonly class NativeHandle
{
    /**
     * @param NativeHandleKind $kind what $address points at
     * @param int $address the object's address, or the window id on X11
     * @param int $display the connection the object belongs to, or 0 where the kind has none
     */
    public function __construct(
        public NativeHandleKind $kind,
        public int $address,
        public int $display = 0,
    ) {}
}
