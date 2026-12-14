<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\Mail\Views\ScrollViewMoved;
use Surface\Contracts\Toolkits\UI\TKScrollView as ScrollViewContract;

abstract class TKScrollView extends TKPrimitiveGroup implements ScrollViewContract
{
    protected bool $horizontal;

    protected bool $vertical;

    /** @var array{0: int, 1: int} */
    protected array $offset = [0, 0];

    /** @var array{0: int, 1: int} */
    protected array $viewport = [0, 0];

    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        bool $horizontal = false,
        bool $vertical = true,
    ) {
        $this->horizontal = $horizontal;
        $this->vertical = $vertical;

        parent::__construct($name, $kit, $parent);
    }

    public function horizontal(): bool { return $this->horizontal; }

    public function vertical(): bool { return $this->vertical; }

    /**
     * @return array{0: int, 1: int}
     */
    public function offset(): array { return $this->offset; }

    /**
     * @return array{0: int, 1: int}
     */
    public function viewport(): array { return $this->viewport; }

    protected function scrolled(int $x, int $y, int $width, int $height): void
    {
        $this->offset = [$x, $y];
        $this->viewport = [$width, $height];

        if (!$this->isRemoved()) {
            $this->kit->postLatest(
                $this->uuid(),
                new ScrollViewMoved($this->kit->name(), $this->path(), $this->uuid(), $x, $y, $width, $height),
            );
        }
    }
}
