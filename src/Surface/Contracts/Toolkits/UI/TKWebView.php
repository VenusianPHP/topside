<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKWebView extends TKPrimitive
{
    public function url(): ?string;

    public function loadUrl(string $url): static;

    public function loadHtml(string $html, ?string $baseUrl = null): static;
}
