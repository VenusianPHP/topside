<?php

namespace Venusian\Topside\Tests\Fixtures\Toolkits;

use Surface\Contracts\Toolkits\Trash;

class TestTrash implements Trash
{
    /** @var list<string> each path it was given, taken or not */
    public array $given = [];

    /** Why it takes nothing; null while it takes what it is given. */
    public ?string $refuses = null;

    public function available(): bool
    {
        return true;
    }

    public function put(string $path): ?string
    {
        $this->given[] = $path;

        return $this->refuses;
    }
}
