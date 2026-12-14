<?php

namespace Surface\Contracts\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;

interface TKPrimitive
{
    public function name(): string;

    public function path(): string;

    public function uuid(): string;

    public function kit(): WindowKit;

    public function parent(): ?TKPrimitiveGroup;

    public function isRemoved(): bool;

    public function remove(): void;

    public function setVisible(bool $visible): static;

    public function isVisible(): bool;

    public function show(): static;

    public function hide(): static;

    public function setEnabled(bool $enabled): static;

    public function isEnabled(): bool;

    public function moveTo(int $index): static;

    public function native(): mixed;

    public function style(): Style;

    public function setStyle(Style $style): static;

    /**
     * @return array{0: int, 1: int}
     */
    public function size(): array;
}
