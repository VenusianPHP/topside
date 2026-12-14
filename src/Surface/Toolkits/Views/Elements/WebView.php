<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use Surface\Contracts\Toolkits\UI\TKWebView;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class WebView extends Element
{
    private ?string $html = null;

    private ?string $baseUrl = null;

    public function __construct(
        private ?string $url = null,
    ) {}

    public static function make(?string $url = null): self { return new self($url); }

    public function html(string $html, ?string $baseUrl = null): self
    {
        $this->html = $html;
        $this->baseUrl = $baseUrl;

        return $this;
    }

    public function onLoaded(Closure $handler): self { $this->handlers['loaded'] = $handler; return $this; }

    public function onFailed(Closure $handler): self { $this->handlers['failed'] = $handler; return $this; }

    public function kind(): string { return 'webView'; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive { return $parent->webView($name, $this->url); }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        if ($primitive instanceof TKWebView) {
            if (!is_null($this->html) && (!$before instanceof self || $before->html !== $this->html || $before->baseUrl !== $this->baseUrl)) {
                $primitive->loadHtml($this->html, $this->baseUrl);
            } elseif (!is_null($this->url) && (!$before instanceof self || $before->url !== $this->url)) {
                $primitive->loadUrl($this->url);
            }
        }

        parent::apply($primitive, $before);
    }
}
