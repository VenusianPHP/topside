<?php

namespace Surface\Contracts\Toolkits\UI;

/**
 * Labelled options of which exactly one is selected, one under the other or side by side.
 */
interface TKRadioGroup extends TKPrimitive
{
    /**
     * @return list<string>
     */
    public function options(): array;

    /**
     * The option at the selected index stays selected, or the last one when there are fewer.
     *
     * @param list<string> $options
     */
    public function setOptions(array $options): static;

    /** The index of the selected option; -1 only while the group has none. */
    public function selected(): int;

    /** Selects an option, a disabled one too. An index out of range is the nearest there is. */
    public function setSelected(int $index): static;

    /**
     * @return list<int> the indexes of the options a person cannot choose, in order
     */
    public function disabledOptions(): array;

    /**
     * @param list<int> $indexes one with no option there says nothing until there is
     */
    public function setDisabledOptions(array $indexes): static;

    /** Whether the options are side by side. It is settled when the group is made. */
    public function horizontal(): bool;
}
