<?php

namespace Surface\Toolkits\Views\Elements;

use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class Video extends MediaElement
{
    public static function make(?string $source = null): self { return new self($source); }

    public function kind(): string { return 'video'; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive { return $parent->video($name, $this->source); }
}
