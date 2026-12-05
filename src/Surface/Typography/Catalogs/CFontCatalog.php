<?php

namespace Surface\Typography\Catalogs;

use LetterCatalog;
use LetterException;
use Surface\Contracts\Typography\FontCatalog;
use Surface\Contracts\Typography\FontSlant;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FontRequest;
use Surface\NutsAndBolts\FontSource;
use Surface\Typography\Drivers\C\CMemory;
use ValueError;

/**
 * Topside's own C font catalog over ext-letters' LetterCatalog: scans typography.files only (no system font
 * configuration) so an application gets the exact same answers on every machine.
 */
final class CFontCatalog implements FontCatalog
{
    private readonly LetterCatalog $native;

    /** @param list<string> $files */
    public function __construct(array $files = [])
    {
        CMemory::extension();
        $this->native = CMemory::ask(static fn (): LetterCatalog => new LetterCatalog($files));
    }

    public function match(FontRequest $request, float $size): FontSource
    {
        $hit = CMemory::ask(fn (): array => $this->native->match($request->families, $request->weight, $request->slant->value, $size));

        return new FontSource($hit['path'], $hit['index'], $hit['variations']);
    }

    public function covering(FontRequest $request, float $size, int $codepoint, int $skip = 0): ?FontSource
    {
        $hit = CMemory::ask(fn (): ?array => $this->native->covering($request->families, $request->weight, $request->slant->value, $size, $codepoint, $skip));
        if (is_null($hit)) {
            return null;
        }

        return new FontSource($hit['path'], $hit['index'], $hit['variations']);
    }

    public function describe(FontSource $source): FontRequest
    {
        try {
            $info = $this->native->describe($source->path, $source->index);
        } catch (LetterException|ValueError $refusal) {
            throw new TypographyException("Cannot describe {$source->key()}: {$refusal->getMessage()}", 0, $refusal);
        }

        return new FontRequest(
            [$info['family']],
            $info['weight'],
            FontSlant::from($info['slant']),
        );
    }
}
