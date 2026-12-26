<?php

namespace Surface\Contracts\Toolkits\UI;

use InvalidArgumentException;

/**
 * The icon beside one option of a dropdown: the toolkit's own name for an icon, or a picture
 * file, whichever the toolkit can show. A toolkit shows the file when it is given both.
 */
final readonly class OptionIcon
{
    public function __construct(
        public ?string $symbol = null,
        public ?string $file = null,
    ) {}

    /**
     * @param self|string|array{symbol?: ?string, file?: ?string}|null $value a name alone is a symbol
     */
    public static function parse(self|string|array|null $value): ?self
    {
        if ($value instanceof self || is_null($value)) {
            return $value;
        }

        if (is_string($value)) {
            return $value === '' ? null : new self(symbol: $value);
        }

        foreach (array_keys($value) as $key) {
            if ($key !== 'symbol' && $key !== 'file') {
                throw new InvalidArgumentException("Invalid option icon key [{$key}]: expected symbol or file.");
            }
        }

        $symbol = $value['symbol'] ?? null;
        $file = $value['file'] ?? null;

        return is_null($symbol) && is_null($file) ? null : new self($symbol, $file);
    }

    public function equals(?self $other): bool
    {
        return ! is_null($other) && $this->symbol === $other->symbol && $this->file === $other->file;
    }
}
