<?php

namespace Surface\NutsAndBolts;

/**
 * One color plane of a planar format, or one palette entry of an index format.
 *
 * $color is an EInkColor value. $inverted: in a planar format this channel packs its color as 0 and the background
 * as 1. $code: the code stored for this entry in an index format; null means the channel's position in its palette.
 * A FormatSpec refuses $inverted outside planes and a $code in planes.
 */
readonly class ChannelSpec
{
    public function __construct(
        public int $color,
        public bool $inverted = false,
        public ?int $code = null,
    ) {}
}
