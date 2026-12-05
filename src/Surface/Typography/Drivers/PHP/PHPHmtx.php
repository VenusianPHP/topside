<?php

namespace Surface\Typography\Drivers\PHP;

use Surface\Contracts\Typography\TypographyException;

/**
 * Horizontal metrics, 'hmtx' with 'HVAR' at a variable face's coordinates, read as the c shaper reads them.
 */
final class PHPHmtx
{
    /**
     * @param ?array{count: int, entrySize: int, innerBits: int, entries: PHPFontBytes} $advMap
     */
    private function __construct(
        private readonly PHPFontBytes $hmtx,
        private readonly int $numHMetrics,
        private readonly ?PHPItemVariationStore $hvarIvs,
        private readonly ?array $advMap,
    ) {}

    public static function read(PHPSfnt $sfnt, int $numHMetrics, int $axisCount): self
    {
        $t = $sfnt->table('hmtx');
        if (is_null($t)) {
            throw new TypographyException("The face has no 'hmtx' table.");
        }
        if ($numHMetrics === 0 || $numHMetrics * 4 > $t->length) {
            throw new TypographyException("The 'hmtx' table is {$t->length} bytes, short of {$numHMetrics} horizontal metrics.");
        }

        $hvarIvs = null;
        $advMap = null;
        $hvar = $axisCount > 0 ? $sfnt->table('HVAR') : null;
        if (! is_null($hvar)) {
            $version = $hvar->u32(0);
            $ivsOff = $hvar->u32(4);
            $advOff = $hvar->u32(8);
            if ($version === 0x00010000 && ! is_null($ivsOff) && ! is_null($advOff) && $ivsOff < $hvar->length) {
                // A store that does not hold leaves the advances as hmtx has them; a map that does not hold leaves
                // the glyph number as the inner index, as the c shaper reads them.
                try {
                    $hvarIvs = PHPItemVariationStore::read($hvar, $ivsOff, $axisCount, 'HVAR');
                } catch (TypographyException) {
                    $hvarIvs = null;
                }
                if (! is_null($hvarIvs) && $advOff !== 0 && $advOff < $hvar->length) {
                    try {
                        $advMap = $hvarIvs->readMap($hvar, $advOff, 'HVAR');
                    } catch (TypographyException) {
                        $advMap = null;
                    }
                }
            }
        }

        return new self($t, $numHMetrics, $hvarIvs, $advMap);
    }

    /**
     * @param ?list<int> $coords
     */
    public function advance(int $glyph, ?array $coords): int
    {
        if ($this->numHMetrics === 0) {
            return 0;
        }
        $idx = $glyph < $this->numHMetrics ? $glyph : ($this->numHMetrics - 1);
        $result = $this->hmtx->u16($idx * 4) ?? 0;

        if (! is_null($this->hvarIvs) && ! is_null($coords)) {
            $outer = 0;
            $inner = $glyph & 0xFFFF;
            if (! is_null($this->advMap)) {
                [$outer, $inner] = PHPItemVariationStore::mapEntry($this->advMap, $glyph);
            }
            $result += $this->hvarIvs->delta($outer, $inner, $coords);
        }

        return $result;
    }
}
