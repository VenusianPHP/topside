<?php

namespace Venusian\Topside\Tests\Fakes\Typography;

use Surface\Contracts\Typography\FontCatalog;
use Surface\Typography\Catalogs\FontCatalogDriver;

/** 'fake': the fake catalog, or the one it is given, as a package would register it. */
class FakeCatalogDriver extends FontCatalogDriver
{
    public function __construct(private ?FakeCatalog $catalog = null) {}

    public function driver(): string
    {
        return 'fake';
    }

    public function catalog(): FontCatalog
    {
        return $this->catalog ??= new FakeCatalog();
    }
}
