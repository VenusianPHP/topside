<?php

namespace Surface\Contracts\Toolkits\UI;

use InvalidArgumentException;

final readonly class Transition
{
    public function __construct(
        public TKTransition $kind,
        public float $seconds = 0.25,
    ) {
        if ($seconds < 0.0) {
            throw new InvalidArgumentException("Transition duration cannot be negative: {$seconds}.");
        }
    }

    /**
     * @param self|string|array{0: TKTransition|string, 1?: int|float} $value
     */
    public static function parse(self|string|array $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        if (is_array($value)) {
            $vals = array_values($value);
            if (count($vals) < 1 || count($vals) > 2) {
                throw new InvalidArgumentException('Transition array expects [TKTransition, seconds].');
            }
            $kind = $vals[0] instanceof TKTransition
                ? $vals[0]
                : (TKTransition::tryFrom(strtolower(trim((string) $vals[0]))) ?? throw new InvalidArgumentException("Invalid transition kind [{$vals[0]}]."));
            $seconds = isset($vals[1]) ? (float) $vals[1] : 0.25;

            return new self($kind, $seconds);
        }

        $parts = preg_split('/\s+/', trim($value), -1, PREG_SPLIT_NO_EMPTY);
        if ($parts === false || count($parts) < 1 || count($parts) > 2) {
            throw new InvalidArgumentException("Invalid transition [{$value}]: expected 'kind' or 'kind seconds'.");
        }

        $kind = TKTransition::tryFrom(strtolower($parts[0]));
        if (is_null($kind)) {
            throw new InvalidArgumentException("Invalid transition kind [{$parts[0]}]: expected fade, slide-down, or move-right.");
        }

        $seconds = 0.25;
        if (isset($parts[1])) {
            if (!is_numeric($parts[1])) {
                throw new InvalidArgumentException("Invalid transition duration [{$parts[1]}].");
            }
            $seconds = (float) $parts[1];
        }

        return new self($kind, $seconds);
    }

    public function equals(?self $other): bool
    {
        return !is_null($other)
            && $this->kind === $other->kind
            && $this->seconds === $other->seconds;
    }
}
