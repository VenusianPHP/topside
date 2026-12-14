<?php

namespace Surface\Toolkits\UI;

use Surface\Toolkits\ToolkitAPI;
use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\TKLink as LinkContract;
use Surface\Contracts\Toolkits\Mail\Views\ButtonClicked;

abstract class TKLink extends TKPrimitive implements LinkContract
{
    protected string $text;

    protected string $url;

    protected bool $nativeOpensLink = false;

    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        string $text = '',
        string $url = '',
    ) {
        $this->text = $text;
        $this->url = $url;

        parent::__construct($name, $kit, $parent);
    }

    abstract protected function applyText(string $text): void;

    abstract protected function applyUrl(string $url): void;

    public function text(): string { return $this->text; }

    public function setText(string $text): static
    {
        $this->guardLive();
        if ($this->text !== $text) {
            $this->text = $text;
            $this->quietly(fn () => $this->applyText($text));
        }

        return $this;
    }

    public function url(): string { return $this->url; }

    public function setUrl(string $url): static
    {
        $this->guardLive();
        if ($this->url !== $url) {
            $this->url = $url;
            $this->quietly(fn () => $this->applyUrl($url));
        }

        return $this;
    }

    protected function clicked(): void
    {
        if (!$this->nativeOpensLink && $this->url !== '') {
            $api = $this->kit->api();
            if ($api instanceof ToolkitAPI) {
                $api->openLink($this->url);
            }
        }

        $this->post(new ButtonClicked($this->kit->name(), $this->path(), $this->uuid()));
    }
}
