<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use Surface\Contracts\Toolkits\UI\TKLink;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class Link extends Element
{
    public function __construct(
        private string $text = '',
        private string $url = '',
    ) {}

    public static function make(string $text = '', string $url = ''): self { return new self($text, $url); }

    public function onClick(Closure $handler): self { $this->handlers['click'] = $handler; return $this; }

    public function kind(): string { return 'link'; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive { return $parent->link($name, $this->text, $this->url); }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        parent::apply($primitive, $before);
        if ($primitive instanceof TKLink) {
            if (!$before instanceof self || $before->text !== $this->text) { $primitive->setText($this->text); }
            if (!$before instanceof self || $before->url !== $this->url) { $primitive->setUrl($this->url); }
        }
    }
}
