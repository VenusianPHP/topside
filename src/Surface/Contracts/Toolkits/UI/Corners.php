<?php

namespace Surface\Contracts\Toolkits\UI;

use InvalidArgumentException;

final readonly class Corners
{
    public function __construct(
        public int $topLeft = 0,
        public int $topRight = 0,
        public int $bottomRight = 0,
        public int $bottomLeft = 0,
    ) {
        foreach ([$topLeft, $topRight, $bottomRight, $bottomLeft] as $r) {
            if ($r < 0) {
                throw new InvalidArgumentException("Corner radius cannot be negative: {$r}.");
            }
        }
    }

    /**
     * @param self|string|array<int, int|float|string>|int $value
     */
    public static function parse(self|string|array|int $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        if (is_int($value)) {
            return new self($value, $value, $value, $value);
        }

        $parts = is_array($value)
            ? array_values($value)
            : (preg_split('/\s+/', trim($value), -1, PREG_SPLIT_NO_EMPTY) ?: []);

        $nums = [];
        foreach ($parts as $part) {
            if (!is_numeric($part)) {
                throw new InvalidArgumentException("Invalid corner radius value [{$part}].");
            }
            $nums[] = (int) $part;
        }

        return match (count($nums)) {
            1 => new self($nums[0], $nums[0], $nums[0], $nums[0]),
            2 => new self($nums[0], $nums[1], $nums[0], $nums[1]),
            3 => new self($nums[0], $nums[1], $nums[2], $nums[1]),
            4 => new self($nums[0], $nums[1], $nums[2], $nums[3]),
            default => throw new InvalidArgumentException('Corner radius expects 1 to 4 numbers.'),
        };
    }

    public function equals(?self $other): bool
    {
        return !is_null($other)
            && $this->topLeft === $other->topLeft
            && $this->topRight === $other->topRight
            && $this->bottomRight === $other->bottomRight
            && $this->bottomLeft === $other->bottomLeft;
    }
}
