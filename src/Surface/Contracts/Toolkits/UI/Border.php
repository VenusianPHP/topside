<?php

namespace Surface\Contracts\Toolkits\UI;

use InvalidArgumentException;
use Surface\NutsAndBolts\Color;

final readonly class Border
{
    public function __construct(
        public int $width,
        public Color $color,
    ) {
        if ($width < 0) {
            throw new InvalidArgumentException("Border width cannot be negative: {$width}.");
        }
    }

    public static function parse(self|string $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        $parts = preg_split('/\s+/', trim($value), -1, PREG_SPLIT_NO_EMPTY);
        if ($parts === false || count($parts) !== 2 || !is_numeric($parts[0])) {
            throw new InvalidArgumentException("Invalid border [{$value}]: expected 'width color'.");
        }

        return new self((int) $parts[0], Color::hex($parts[1]));
    }

    public function equals(?self $other): bool
    {
        return !is_null($other)
            && $this->width === $other->width
            && $this->color->equals($other->color);
    }
}
