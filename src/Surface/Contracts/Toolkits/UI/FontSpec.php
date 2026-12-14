<?php

namespace Surface\Contracts\Toolkits\UI;

use InvalidArgumentException;

final readonly class FontSpec
{
    public function __construct(
        public float $size,
        public FontWeight $weight = FontWeight::REGULAR,
    ) {
        if ($size <= 0.0) {
            throw new InvalidArgumentException("Font size must be positive, got {$size}.");
        }
    }

    public static function parse(self|string|int|float $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return new self((float) $value);
        }

        $parts = preg_split('/\s+/', trim($value), -1, PREG_SPLIT_NO_EMPTY);
        if ($parts === false || count($parts) < 1 || count($parts) > 2 || !is_numeric($parts[0])) {
            throw new InvalidArgumentException("Invalid font [{$value}]: expected 'size' or 'size weight'.");
        }

        $size = (float) $parts[0];
        $weight = FontWeight::REGULAR;

        if (isset($parts[1])) {
            $parsed = FontWeight::tryFrom(strtolower($parts[1]));
            if (is_null($parsed)) {
                throw new InvalidArgumentException("Invalid font weight [{$parts[1]}]: expected regular, medium, semibold, or bold.");
            }
            $weight = $parsed;
        }

        return new self($size, $weight);
    }

    public function equals(?self $other): bool
    {
        return !is_null($other)
            && $this->size === $other->size
            && $this->weight === $other->weight;
    }
}
