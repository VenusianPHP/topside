<?php

namespace Surface\NutsAndBolts;

use InvalidArgumentException;

final readonly class Color
{
    public function __construct(
        public int $r,
        public int $g,
        public int $b,
        public int $a = 255,
    ) {
        foreach (['r' => $r, 'g' => $g, 'b' => $b, 'a' => $a] as $channel => $value) {
            if ($value < 0 || $value > 255) {
                throw new InvalidArgumentException("Color channel [{$channel}] must be between 0 and 255, got {$value}.");
            }
        }
    }

    public static function rgba(int $r, int $g, int $b, int $a = 255): self
    {
        return new self($r, $g, $b, $a);
    }

    public static function hex(string $hex): self
    {
        $clean = ltrim(trim($hex), '#');

        if (preg_match('/^[0-9a-fA-F]{6}$/', $clean) === 1) {
            return new self(
                hexdec(substr($clean, 0, 2)),
                hexdec(substr($clean, 2, 2)),
                hexdec(substr($clean, 4, 2)),
                255,
            );
        }

        if (preg_match('/^[0-9a-fA-F]{8}$/', $clean) === 1) {
            return new self(
                hexdec(substr($clean, 0, 2)),
                hexdec(substr($clean, 2, 2)),
                hexdec(substr($clean, 4, 2)),
                hexdec(substr($clean, 6, 2)),
            );
        }

        throw new InvalidArgumentException("Invalid hex color [{$hex}]: expected #RRGGBB or #RRGGBBAA.");
    }

    public static function parse(self|string $value): self
    {
        return $value instanceof self ? $value : self::hex($value);
    }

    public function toHex(): string
    {
        return $this->a === 255
            ? sprintf('#%02X%02X%02X', $this->r, $this->g, $this->b)
            : sprintf('#%02X%02X%02X%02X', $this->r, $this->g, $this->b, $this->a);
    }

    public function toCssRgba(): string
    {
        $alpha = round($this->a / 255, 4);

        return "rgba({$this->r}, {$this->g}, {$this->b}, {$alpha})";
    }

    public function equals(?self $other): bool
    {
        return !is_null($other)
            && $this->r === $other->r
            && $this->g === $other->g
            && $this->b === $other->b
            && $this->a === $other->a;
    }
}
