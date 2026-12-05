<?php

namespace Surface\Typography\Shapers;

use LetterException;
use LetterShaper;
use Surface\Contracts\Typography\FontShaper;
use Surface\Contracts\Typography\ShapedRun;
use Surface\Contracts\Typography\TextDirection;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FontSource;
use ValueError;

/** OpenType shaper backed by the letters extension's LetterShaper. */
final class CFontShaper implements FontShaper
{
    /** @var array<string, LetterShaper> */
    private array $shapers = [];

    public function shape(
        string $text,
        int $from,
        int $to,
        FontSource $source,
        float $size,
        TextDirection $direction,
        ?string $script,
        string $language,
    ): ShapedRun {
        $shaper = $this->open($source);

        try {
            $run = $shaper->shape(
                $text,
                $from,
                $to,
                $size,
                $direction === TextDirection::RIGHT_TO_LEFT,
                $script,
                $language,
            );
        } catch (LetterException|ValueError $refusal) {
            throw new TypographyException("Cannot shape {$source->key()}: {$refusal->getMessage()}", 0, $refusal);
        }

        return new CShapedRun($run);
    }

    private function open(FontSource $source): LetterShaper
    {
        $key = $source->key();
        if (isset($this->shapers[$key])) {
            return $this->shapers[$key];
        }

        try {
            $shaper = new LetterShaper($source->path, $source->index, $source->variations);
        } catch (LetterException|ValueError $refusal) {
            throw new TypographyException("Cannot open {$key}: {$refusal->getMessage()}", 0, $refusal);
        }

        return $this->shapers[$key] = $shaper;
    }
}
