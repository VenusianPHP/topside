<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class Overlay extends Element
{
    public static function make(): self { return new self(); }

    public function onClick(Closure $handler): self
    {
        $this->handlers['click'] = $handler;

        return $this;
    }

    public function kind(): string { return 'overlay'; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive { return $parent->overlay($name); }
}
