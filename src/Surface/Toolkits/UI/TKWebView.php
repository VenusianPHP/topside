<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\TKWebView as WebViewContract;
use Surface\Contracts\Toolkits\Mail\Views\WebViewLoaded;
use Surface\Contracts\Toolkits\Mail\Views\WebViewFailed;

abstract class TKWebView extends TKPrimitive implements WebViewContract
{
    protected ?string $url;

    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        ?string $url = null,
    ) {
        $this->url = $url;

        parent::__construct($name, $kit, $parent);
    }

    abstract protected function applyUrl(string $url): void;

    abstract protected function applyHtml(string $html, ?string $baseUrl): void;

    public function url(): ?string { return $this->url; }

    public function loadUrl(string $url): static
    {
        $this->guardLive();
        $this->url = $url;
        $this->applyUrl($url);

        return $this;
    }

    public function loadHtml(string $html, ?string $baseUrl = null): static
    {
        $this->guardLive();
        $this->url = $baseUrl;
        $this->applyHtml($html, $baseUrl);

        return $this;
    }

    protected function loaded(string $url): void
    {
        $this->url = $url;
        $this->post(new WebViewLoaded($this->kit->name(), $this->path(), $this->uuid(), $url));
    }

    protected function failed(string $error): void
    {
        $this->post(new WebViewFailed($this->kit->name(), $this->path(), $this->uuid(), $error));
    }
}
