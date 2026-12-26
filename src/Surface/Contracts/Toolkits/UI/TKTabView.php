<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKTabView extends TKPrimitiveGroup
{
    /**
     * The place of the page on show. It stays that page's as others are inserted, removed and moved.
     */
    public function selected(): int;

    public function setSelected(int $index): static;

    /**
     * @return list<string>
     */
    public function titles(): array;

    /**
     * Only for a tab view made with titles: one that manages its tabs has them from each Tab.
     *
     * @param list<string> $titles
     */
    public function setTitles(array $titles): static;

    /**
     * Opens a tab at a place among the others, the last one at most, and answers its page, which is empty.
     * This, and the calls below, are for a tab view made to manage its tabs.
     *
     * @param string $name the page's name
     */
    public function insertTab(int $index, string $name, Tab $tab): TKColumn;

    /**
     * Closes a tab and removes its page. The other pages are left as they are.
     */
    public function removeTab(int $index): static;

    /**
     * Changes what the tab of a page shows.
     */
    public function setTab(TKPrimitive $page, Tab $tab): static;

    /**
     * @return list<Tab> in the order of the bar
     */
    public function tabs(): array;

    /**
     * Whether each tab that can be closed has a control for it. Its press posts TabCloseRequested and removes
     * nothing.
     */
    public function setClosable(bool $closable): static;

    public function isClosable(): bool;

    /**
     * Whether a person can drag a tab along the bar, which posts TabsReordered as it is let go.
     */
    public function setReorderable(bool $reorderable): static;

    public function isReorderable(): bool;
}
