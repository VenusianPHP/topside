<?php

namespace Surface\Contracts\Toolkits\Mail\Menus;

/**
 * A context menu closed. It follows the mail of the item chosen in it, and is not MenuMail itself, so what
 * listens for that hears each choice once.
 */
final readonly class ContextMenuClosed
{
    /**
     * @param string $path the primitive the menu was opened on
     * @param string|null $id the item chosen; null when the menu closed with nothing chosen
     * @param bool|string|null $value a toggle's new state or the option chosen; null for any other item
     */
    public function __construct(
        public string $window,
        public string $path,
        public string $uuid,
        public ?string $id = null,
        public bool|string|null $value = null,
    ) {}
}
