<?php

namespace Venusian\Topside\Tests\Fixtures\Toolkits;

use Surface\Contracts\Toolkits\UI\TKColumn;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\Dialogs\NativeDialog;

/**
 * A dialog that is on no screen, and keeps what it was told.
 */
class TestNativeDialog implements NativeDialog
{
    /** @var list<string> each call, in order */
    public array $told = [];

    public ?TKPrimitive $focus = null;

    /** How many primitives the content held as the dialog went off the screen. */
    public ?int $heldAtClose = null;

    public function __construct(
        public readonly string $window,
        public readonly TKColumn $content,
    ) {}

    public function show(?TKPrimitive $focus): void
    {
        $this->told[] = 'show';
        $this->focus = $focus;
    }

    public function fit(): void
    {
        $this->told[] = 'fit';
    }

    public function close(): void
    {
        $this->told[] = 'close';
        $this->heldAtClose = count($this->content->children());
    }
}
