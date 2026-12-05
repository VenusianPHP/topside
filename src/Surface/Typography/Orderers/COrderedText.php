<?php

namespace Surface\Typography\Orderers;

use LetterOrdered;
use Surface\Contracts\Typography\OrderedText;
use Surface\Contracts\Typography\TextDirection;
use Surface\Contracts\Typography\TypographyException;
use Surface\Typography\Drivers\C\CMemory;

/**
 * A paragraph as ext-letters' LetterOrdered worked it out once: its levels by UAX #9 and its script runs, kept by the
 * extension. A stretch's or a run's direction is its level's: odd is right to left. One native call for each answer.
 */
final class COrderedText implements OrderedText
{
    /** @var list<array{int, int, TextDirection, string}>|null */
    private ?array $stretches = null;

    public function __construct(
        private readonly string $text,
        private readonly LetterOrdered $ordered,
    ) {}

    public function stretches(): array
    {
        return $this->stretches ??= array_map(
            static fn (array $s): array => [$s[0], $s[1], self::direction($s[2]), $s[3]],
            $this->ordered->stretches(),
        );
    }

    /** @throws TypographyException When the bytes are not a range of the paragraph, or either end is inside a character. */
    public function line(int $from, int $to): array
    {
        LineRange::check($this->text, $from, $to);

        return array_map(
            static fn (array $run): array => [$run[0], $run[1], self::direction($run[2])],
            CMemory::ask(fn (): array => $this->ordered->line($from, $to)),
        );
    }

    private static function direction(int $level): TextDirection
    {
        return ($level & 1) === 1 ? TextDirection::RIGHT_TO_LEFT : TextDirection::LEFT_TO_RIGHT;
    }
}
