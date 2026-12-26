<?php

namespace Surface\Contracts\Toolkits\Mail\Views;

use Surface\Contracts\Toolkits\UI\TextMotion;
use Surface\Contracts\Toolkits\UI\TextCommand;
use Surface\Contracts\Toolkits\Mail\PrimitiveMail;

/**
 * A person gave a canvas an editing command, by a key the system translated.
 */
final readonly class CanvasCommanded implements PrimitiveMail
{
    /**
     * @param TextMotion|null $motion where to; null for a command that goes nowhere
     */
    public function __construct(
        public string $window,
        public string $path,
        public string $uuid,
        public TextCommand $command,
        public ?TextMotion $motion,
    ) {}

    public function window(): string { return $this->window; }

    public function path(): string { return $this->path; }

    public function uuid(): string { return $this->uuid; }
}
