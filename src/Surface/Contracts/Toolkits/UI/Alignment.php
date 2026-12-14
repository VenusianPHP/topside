<?php

namespace Surface\Contracts\Toolkits\UI;

use InvalidArgumentException;

final readonly class Alignment
{
    public function __construct(
        public ?Align $horizontal = null,
        public ?Align $vertical = null,
    ) {}

    public static function parse(self|string $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        $parts = preg_split('/\s+/', trim($value), -1, PREG_SPLIT_NO_EMPTY);
        if ($parts === false || count($parts) < 1 || count($parts) > 2) {
            throw new InvalidArgumentException("Invalid alignment [{$value}]: expected '<h>' or '<h> <v>'.");
        }

        $h = self::parseAxis($parts[0], $value);
        $v = isset($parts[1]) ? self::parseAxis($parts[1], $value) : null;

        return new self($h, $v);
    }

    public function equals(?self $other): bool
    {
        return !is_null($other)
            && $this->horizontal === $other->horizontal
            && $this->vertical === $other->vertical;
    }

    private static function parseAxis(string $token, string $raw): Align
    {
        return match (strtolower($token)) {
            'start' => Align::START,
            'center' => Align::CENTER,
            'end' => Align::END,
            default => throw new InvalidArgumentException("Invalid alignment token [{$token}] in [{$raw}]: expected start, center, or end."),
        };
    }
}
