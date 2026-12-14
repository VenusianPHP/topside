<?php

namespace Surface\Contracts\Toolkits\UI;

use InvalidArgumentException;

final readonly class Insets
{
    public function __construct(
        public int $top = 0,
        public int $right = 0,
        public int $bottom = 0,
        public int $left = 0,
    ) {}

    public static function all(int $value): self
    {
        return new self($value, $value, $value, $value);
    }

    public static function symmetric(int $vertical = 0, int $horizontal = 0): self
    {
        return new self($vertical, $horizontal, $vertical, $horizontal);
    }

    public static function from(self|int $value): self
    {
        return is_int($value) ? self::all($value) : $value;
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
            return self::all($value);
        }

        $parts = is_array($value)
            ? array_values($value)
            : (preg_split('/\s+/', trim($value), -1, PREG_SPLIT_NO_EMPTY) ?: []);

        $nums = [];
        foreach ($parts as $part) {
            if (!is_numeric($part)) {
                throw new InvalidArgumentException("Invalid insets value [{$part}].");
            }
            $nums[] = (int) $part;
        }

        return match (count($nums)) {
            1 => new self($nums[0], $nums[0], $nums[0], $nums[0]),
            2 => new self($nums[0], $nums[1], $nums[0], $nums[1]),
            3 => new self($nums[0], $nums[1], $nums[2], $nums[1]),
            4 => new self($nums[0], $nums[1], $nums[2], $nums[3]),
            default => throw new InvalidArgumentException('Insets expects 1 to 4 numbers.'),
        };
    }

    public function equals(?self $other): bool
    {
        return !is_null($other)
            && $this->top === $other->top
            && $this->right === $other->right
            && $this->bottom === $other->bottom
            && $this->left === $other->left;
    }
}
