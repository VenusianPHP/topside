<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKScrollView extends TKPrimitiveGroup
{
    public function horizontal(): bool;

    public function vertical(): bool;

    public function spacing(): int;

    /**
     * The space between one child of the scrolled content and the next, in points.
     */
    public function setSpacing(int $spacing): static;

    /**
     * @return array{0: int, 1: int}
     */
    public function offset(): array;

    /**
     * Scrolls so that the point $x, $y of the content is at the upper-left corner of what is seen, as near as
     * the content reaches. An axis the view does not scroll stays as it is. Nothing is posted.
     */
    public function scrollTo(int $x, int $y): static;

    /**
     * @return array{0: int, 1: int}
     */
    public function viewport(): array;
}
