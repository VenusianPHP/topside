<?php

namespace Surface\Contracts\Toolkits\UI;

use InvalidArgumentException;

final readonly class Size
{
    public function __construct(
        public int $width = 0,
        public int $height = 0,
    ) {
        if ($width < 0 || $height < 0) {
            throw new InvalidArgumentException("Size dimensions cannot be negative: [{$width}, {$height}].");
        }
    }

    /**
     * @param self|string|array{0: int|float|string, 1: int|float|string} $value
     */
    public static function parse(self|string|array $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        if (is_array($value)) {
            if (count($value) !== 2) {
                throw new InvalidArgumentException('Size array must have exactly 2 elements [width, height].');
            }
            $vals = array_values($value);

            return new self((int) $vals[0], (int) $vals[1]);
        }

        $parts = preg_split('/\s+/', trim($value), -1, PREG_SPLIT_NO_EMPTY);
        if ($parts === false || count($parts) !== 2 || !is_numeric($parts[0]) || !is_numeric($parts[1])) {
            throw new InvalidArgumentException("Invalid size [{$value}]: expected 'width height'.");
        }

        return new self((int) $parts[0], (int) $parts[1]);
    }

    public function equals(?self $other): bool
    {
        return !is_null($other)
            && $this->width === $other->width
            && $this->height === $other->height;
    }
}
