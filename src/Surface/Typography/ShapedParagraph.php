<?php

namespace Surface\Typography;

use Surface\Contracts\Typography\OrderedText;
use Surface\NutsAndBolts\BreakMemory;
use Surface\NutsAndBolts\BreakValues;

/**
 * A paragraph as the setter keeps it, whatever the width it is set at: its pieces in the order of the text, which no
 * two hold the same byte of, its directions as its orderer worked them out, and where its lines may end.
 */
readonly class ShapedParagraph
{
    /** @param list<ShapedPiece> $pieces */
    public function __construct(
        public string $text,
        public array $pieces,
        public OrderedText $ordered,
        public BreakMemory $breaks,
        public BreakValues $values,
    ) {}
}
