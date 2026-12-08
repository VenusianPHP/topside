<?php

namespace Surface\Typography\Catalogs;

use Surface\Contracts\Typography\FontCatalog;
use Surface\Contracts\Typography\TypographyException;
use Surface\Typography\Drivers\PHP\PHPMemory;

/** 'php': topside's pure-PHP OpenType font catalog over typography.files. */
class PHPFontCatalogDriver extends FontCatalogDriver
{
    private ?PHPFontCatalog $catalog = null;

    /**
     * @param list<string> $files font files and directories from typography.files
     *
     * @throws TypographyException When the ffi extension is not loaded.
     */
    public function __construct(private readonly array $files = [])
    {
        PHPMemory::ffi();
    }

    public function driver(): string
    {
        return 'php';
    }

    public function catalog(): FontCatalog
    {
        return $this->catalog ??= new PHPFontCatalog($this->files);
    }
}
