<?php

namespace Surface\Typography;

use Surface\Contracts\Typography\CaretBreaker;
use Surface\Contracts\Typography\OrderedText;
use Surface\Contracts\Typography\Typesetter;
use Surface\NutsAndBolts\BreakMemory;
use Surface\NutsAndBolts\BreakValues;

/**
 * A paragraph as the setter keeps it, whatever the width it is set at: its pieces in the order of the text, which no
 * two hold the same byte of, its directions as its orderer worked them out, and where its lines may end; and, once they
 * are asked for, its caret stops and its word boundaries.
 */
class ShapedParagraph
{
    /** @var array{BreakMemory, int}|null */
    private ?array $stops = null;

    /** @var array{BreakMemory, int}|null */
    private ?array $words = null;

    /**
     * @param list<ShapedPiece> $pieces
     * @param string $language what it was shaped in
     */
    public function __construct(
        public readonly string $text,
        public readonly array $pieces,
        public readonly OrderedText $ordered,
        public readonly BreakMemory $breaks,
        public readonly BreakValues $values,
        public readonly string $language,
    ) {}

    /**
     * Its caret stops, found the first time they are asked for, with the byte value of one.
     *
     * @return array{BreakMemory, int}
     */
    public function stops(CaretBreaker $breaker, Typesetter $typesetter): array
    {
        if (is_null($this->stops)) {
            $memory = $typesetter->breakMemory(strlen($this->text));
            $this->stops = [$memory, $breaker->stops($this->text, $this->language, $memory)];
        }

        return $this->stops;
    }

    /**
     * Its word boundaries, found the first time they are asked for, with the byte value of one.
     *
     * @return array{BreakMemory, int}
     */
    public function words(CaretBreaker $breaker, Typesetter $typesetter): array
    {
        if (is_null($this->words)) {
            $memory = $typesetter->breakMemory(strlen($this->text));
            $this->words = [$memory, $breaker->words($this->text, $this->language, $memory)];
        }

        return $this->words;
    }
}
