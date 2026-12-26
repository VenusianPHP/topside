<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKDropdown extends TKPrimitive
{
    /**
     * @return list<string>
     */
    public function options(): array;

    /**
     * @param list<string> $options
     */
    public function setOptions(array $options): static;

    public function selected(): int;

    public function setSelected(int $index): static;

    /**
     * @return list<OptionIcon|null>
     */
    public function icons(): array;

    /**
     * The icon beside each option, by the option's index; null where an option has none.
     *
     * @param list<OptionIcon|null> $icons
     */
    public function setIcons(array $icons): static;

    public function iconOnly(): bool;

    /**
     * Whether the closed dropdown shows the selected option's icon alone, without its title. The
     * open list always shows the titles.
     */
    public function setIconOnly(bool $iconOnly): static;
}
