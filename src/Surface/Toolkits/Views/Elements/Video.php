<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use Surface\Contracts\Toolkits\UI\TKVideo;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class Video extends Element
{
    private bool $controls = false;

    public function __construct(
        private ?string $source = null,
    ) {}

    public static function make(?string $source = null): self { return new self($source); }

    public function controls(bool $controls = true): self
    {
        $this->controls = $controls;

        return $this;
    }

    public function onPlaying(Closure $handler): self { $this->handlers['playing'] = $handler; return $this; }

    public function onPaused(Closure $handler): self { $this->handlers['paused'] = $handler; return $this; }

    public function onEnded(Closure $handler): self { $this->handlers['ended'] = $handler; return $this; }

    public function onFailed(Closure $handler): self { $this->handlers['failed'] = $handler; return $this; }

    public function kind(): string { return 'video'; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive { return $parent->video($name, $this->source); }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        if ($primitive instanceof TKVideo && (!$before instanceof self || $before->source !== $this->source)) {
            $primitive->setSource($this->source);
        }

        parent::apply($primitive, $before);
    }
}
