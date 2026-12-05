<?php

namespace Venusian\Topside\Tests\Fakes\Typography;

use Surface\Contracts\Typography\FontShaper;
use Surface\Contracts\Typography\ShapedRun;
use Surface\Contracts\Typography\TextDirection;
use Surface\NutsAndBolts\FontSource;

/**
 * A shaper that writes one glyph for each character of the range into memory, as a library keeps its answer in
 * records: the glyph is the character's code point where the source has it and 0 where it does not, its cluster is
 * the byte it starts at, and it advances the source's width in drawing units, 64 integers to a unit. The two
 * characters of a ligature it is given are one glyph, the first's, advancing both widths. A right-to-left run is
 * written last glyph first, as a shaper answers one. It writes down what it is asked.
 */
class CharShaper implements FontShaper
{
    /** @var list<array{int, int, string, TextDirection, ?string, string}> each range, the source's key, the direction, script and language */
    public array $shaped = [];

    /**
     * @param array<string, array{list<array{int, int}>, float}> $faces by source key: the code point ranges it has and
     *                                                                   how far each glyph advances
     * @param list<string> $ligatures pairs of characters made into one glyph
     */
    public function __construct(public array $faces, public array $ligatures = []) {}

    public function shape(string $text, int $from, int $to, FontSource $source, float $size, TextDirection $direction, ?string $script, string $language): ShapedRun
    {
        $this->shaped[] = [$from, $to, $source->key(), $direction, $script, $language];
        [$ranges, $advance] = $this->faces[$source->key()] ?? [[], 10.0];
        $glyphs = [];
        $at = $from;
        while ($at < $to) {
            $character = mb_substr(substr($text, $at, 4), 0, 1, 'UTF-8');
            $codepoint = mb_ord($character, 'UTF-8');
            $next = mb_substr(substr($text, $at + strlen($character), 4), 0, 1, 'UTF-8');
            $has = array_filter($ranges, static fn (array $range): bool => $codepoint >= $range[0] && $codepoint <= $range[1]) !== [];
            $width = (int) round($advance * 64);
            if ($at + strlen($character) < $to && in_array($character.$next, $this->ligatures, true)) {
                $glyphs[] = [$has ? $codepoint : 0, $at, 2 * $width, 0, 0, 0];
                $at += strlen($character) + strlen($next);
                continue;
            }
            $glyphs[] = [$has ? $codepoint : 0, $at, $width, 0, 0, 0];
            $at += strlen($character);
        }
        if ($direction === TextDirection::RIGHT_TO_LEFT) {
            $glyphs = array_reverse($glyphs);
        }

        return new RecordShapedRun($glyphs, 64, $from, $to);
    }
}
