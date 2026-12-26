<?php

namespace Surface\Toolkits\Views;

use Closure;
use Surface\Toolkits\Dialogs\Dialog;
use Surface\Contracts\Toolkits\WindowKit;

final readonly class Mount
{
    /**
     * @param WindowKit|null $kit the window's Kit host
     * @param object|null $navigator the window's navigation, so a view that navigates stays in its window
     * @param (Closure(): void)|null $refresh re-renders the view while it is on screen
     * @param Dialog|null $dialog the dialog the view is in; null for a view in the window itself
     */
    public function __construct(
        public ?WindowKit $kit = null,
        public ?object $navigator = null,
        public ?Closure $refresh = null,
        public ?Dialog $dialog = null,
    ) {}
}
