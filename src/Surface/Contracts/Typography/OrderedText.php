<?php

namespace Surface\Contracts\Typography;

/** A paragraph's directions and scripts as its orderer worked them out. It holds what its driver worked out for as long as it is held. */
interface OrderedText
{
    /**
     * The stretches of one direction and one script, in the order of the text: the order they are shaped and fitted in.
     *
     * @return list<array{int, int, TextDirection, string}> Each stretch's first byte, the byte after its last, its
     *                                                      direction and its ISO 15924 script.
     */
    public function stretches(): array;

    /**
     * The stretches of the line of bytes $from up to $to, in the order they are drawn.
     *
     * @return list<array{int, int, TextDirection}> Each stretch's first byte, the byte after its last, and its direction.
     */
    public function line(int $from, int $to): array;
}
