<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKTextInput extends TKPrimitive
{
    public function value(): string;

    public function setValue(string $value): static;

    public function placeholder(): ?string;

    public function setPlaceholder(?string $placeholder): static;

    public function secret(): bool;

    /**
     * Whether what is typed is hidden, as a password is.
     */
    public function setSecret(bool $secret): static;

    public function borderless(): bool;

    /**
     * Whether the field is drawn without the toolkit's own frame and background, so it reads as
     * part of whatever it sits in.
     */
    public function setBorderless(bool $borderless): static;

    /**
     * Whether the field has the keyboard focus. A toolkit that does not report focus answers false.
     */
    public function focused(): bool;

    public function search(): bool;

    /**
     * Whether the field is the toolkit's own search field: its search glyph, its shape and its
     * button to clear what was typed.
     */
    public function setSearch(bool $search): static;
}
