<?php

namespace Surface\Typography\Catalogs;

use Surface\Contracts\Typography\FontCatalog;
use Surface\Contracts\Typography\TypographyException;
use Surface\Typography\Drivers\C\CMemory;

/** 'c': topside's own OpenType font catalog over ext-letters' LetterCatalog. */
class CFontCatalogDriver extends FontCatalogDriver
{
    private ?CFontCatalog $catalog = null;

    /**
     * @param list<string> $files font files and directories from typography.files
     *
     * @throws TypographyException When the letters extension is not loaded.
     */
    public function __construct(private readonly array $files = [])
    {
        CMemory::extension();
    }

    public function driver(): string
    {
        return 'c';
    }

    public function catalog(): FontCatalog
    {
        return $this->catalog ??= new CFontCatalog($this->files);
    }
}
