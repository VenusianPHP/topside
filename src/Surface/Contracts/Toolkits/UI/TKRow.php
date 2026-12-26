<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKRow extends TKPrimitiveGroup
{
    public function spacing(): int;

    public function setSpacing(int $spacing): static;

    public function padding(): Insets;

    public function setPadding(Insets|int $padding): static;

    public function justify(): Justify;

    /**
     * Where the children are held along the axis when there is room to spare.
     */
    public function setJustify(Justify $justify): static;

    public function homogeneous(): bool;

    /**
     * Whether every child is given the same width, however much each holds.
     */
    public function setHomogeneous(bool $homogeneous): static;
}
