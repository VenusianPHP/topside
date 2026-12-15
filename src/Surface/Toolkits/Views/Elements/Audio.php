<?php

namespace Surface\Toolkits\Views\Elements;

use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class Audio extends MediaElement
{
    public static function make(?string $source = null): self { return new self($source); }

    public function kind(): string { return 'audio'; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive { return $parent->audio($name, $this->source); }
}
