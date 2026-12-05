<?php

namespace Surface\Typography\Catalogs;

use Surface\Contracts\Typography\FontCatalog;

/** 'php': topside's pure-PHP OpenType font catalog over typography.files. */
class PHPFontCatalogDriver extends FontCatalogDriver
{
    private ?PHPFontCatalog $catalog = null;

    /** @param list<string> $files font files and directories from typography.files */
    public function __construct(private readonly array $files = []) {}

    public function driver(): string
    {
        return 'php';
    }

    public function catalog(): FontCatalog
    {
        return $this->catalog ??= new PHPFontCatalog($this->files);
    }
}
