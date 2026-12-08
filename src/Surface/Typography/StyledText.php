<?php

namespace Surface\Typography;

use Surface\Contracts\NutsAndBolts\Paint;
use Surface\Contracts\Typography\TypographyException;

/**
 * A text whose parts differ in font or paint, to set as one: for every byte of it a font, and a paint or null, which
 * is the paint it is drawn in. Every offset is a byte of the text.
 */
class StyledText
{
    private string $text = '';

    /** @var list<array{int, int, Font, ?Paint}> */
    private array $spans = [];

    /**
     * @param Font $font the font of what is added with none
     * @param Paint|null $paint the paint of what is added with none
     */
    public function __construct(public readonly Font $font, public readonly ?Paint $paint = null) {}

    /**
     * Adds text at the end, in the base font and the base paint where it is given none.
     *
     * @throws TypographyException When the text is not UTF-8.
     */
    public function add(string $text, ?Font $font = null, ?Paint $paint = null): static
    {
        if (preg_match('//u', $text) !== 1) {
            throw new TypographyException('A text to set is UTF-8.');
        }
        $from = strlen($this->text);
        $this->text .= $text;
        self::append($this->spans, $from, strlen($this->text), $font ?? $this->font, $paint ?? $this->paint);

        return $this;
    }

    /**
     * Gives bytes $from up to $to a font, a paint or both, over what they had; a null leaves what they had.
     *
     * @throws TypographyException When the bytes are not a range of the text, or one end is inside a character.
     */
    public function style(int $from, int $to, ?Font $font = null, ?Paint $paint = null): static
    {
        $length = strlen($this->text);
        if ($from < 0 || $to > $length || $from > $to) {
            throw new TypographyException("Bytes {$from} up to {$to} are not a range of the text's {$length} bytes.");
        }
        foreach ([$from, $to] as $at) {
            if ($at < $length && (ord($this->text[$at]) & 0xC0) === 0x80) {
                throw new TypographyException("Bytes {$from} up to {$to} are not whole characters: byte {$at} is inside one.");
            }
        }
        $spans = [];
        foreach ($this->spans as [$first, $end, $spanFont, $spanPaint]) {
            self::append($spans, $first, min($end, $from), $spanFont, $spanPaint);
            self::append($spans, max($first, $from), min($end, $to), $font ?? $spanFont, $paint ?? $spanPaint);
            self::append($spans, max($first, $to), $end, $spanFont, $spanPaint);
        }
        $this->spans = $spans;

        return $this;
    }

    /** The whole text. */
    public function text(): string
    {
        return $this->text;
    }

    /**
     * The text as spans, in order, with no gap and no overlap, and no two neighbors of one font and one paint.
     *
     * @return list<array{int, int, Font, ?Paint}> Each span's first byte, the byte after its last, its font and its paint.
     */
    public function spans(): array
    {
        return $this->spans;
    }

    /**
     * Adds a span at the end, joined to the last where the two have one font and one paint; none for no bytes.
     *
     * @param list<array{int, int, Font, ?Paint}> $spans
     */
    private static function append(array &$spans, int $from, int $to, Font $font, ?Paint $paint): void
    {
        if ($from >= $to) {
            return;
        }
        $last = array_key_last($spans);
        if (! is_null($last) && $spans[$last][3] === $paint && $spans[$last][2]->key() === $font->key()) {
            $spans[$last][1] = $to;

            return;
        }
        $spans[] = [$from, $to, $font, $paint];
    }
}
