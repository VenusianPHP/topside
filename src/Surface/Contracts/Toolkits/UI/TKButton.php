<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKButton extends TKPrimitive
{
    public function label(): string;

    public function setLabel(string $label): static;

    public function buttonStyle(): ButtonStyle;

    /**
     * How the button is drawn. A toolkit that draws only its own push button keeps the style it
     * is given and goes on drawing its own.
     */
    public function setButtonStyle(ButtonStyle $style): static;

    public function role(): ButtonRole;

    /**
     * What the button is for: Return presses the default one of its dialog or window, and Escape the cancel
     * one, each while it is enabled. A toolkit that does not bind the keys keeps the role it is given.
     */
    public function setRole(ButtonRole $role): static;

    public function symbol(): ?string;

    /**
     * The toolkit's own name for an icon shown with the label (an SF Symbol name on AppKit, an icon
     * theme name on GTK); null for none.
     */
    public function setSymbol(?string $symbol): static;

    public function icon(): ?string;

    /**
     * A picture file shown with the label, in place of a symbol; null for none.
     */
    public function setIcon(?string $icon): static;

    public function iconPosition(): IconPosition;

    /**
     * Beside the label or over it. A toolkit that cannot draw an icon over a label puts it before the label.
     */
    public function setIconPosition(IconPosition $position): static;
}
