<?php

namespace Surface\Contracts\Toolkits\UI;

/**
 * What the tab of a page shows, in a tab view that manages its tabs.
 */
final readonly class Tab
{
    /**
     * @param string|int $key what the tab is told apart by: mail about it carries this
     * @param bool $changed whether it is marked as holding something changed
     * @param bool $closable whether it has a close control while its tab view's tabs can be closed
     */
    public function __construct(
        public string|int $key,
        public string $title,
        public bool $changed = false,
        public bool $closable = true,
    ) {}

    public function equals(self $other): bool
    {
        return ((string) $this->key === (string) $other->key)
            && ($this->title === $other->title)
            && ($this->changed === $other->changed)
            && ($this->closable === $other->closable);
    }
}
