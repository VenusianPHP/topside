<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use Surface\Contracts\Toolkits\UI\TKTabView;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;
use Surface\Contracts\Toolkits\Exceptions\ViewException;

/**
 * Pages of which one is on show. Its children are the pages, with a list of titles beside them, or a <Tab>
 * around each, for tabs that are opened, closed and reordered.
 */
final class TabView extends Element
{
    /** @param list<string> $titles */
    public function __construct(
        private array $titles = [],
        private int $selected = 0,
    ) {}

    /** @param list<string> $titles */
    public static function make(array $titles = [], int $selected = 0): self { return new self($titles, $selected); }

    public function selected(int $index): self { $this->selected = $index; return $this; }

    /**
     * @param Closure(int, string|int=): void $handler called with the index, and with the key of a <Tab>
     */
    public function onChange(Closure $handler): self { $this->handlers['change'] = $handler; return $this; }

    /**
     * A tab's close control was pressed. The tabs have one while there is this handler, and the tab stays
     * until a render leaves it out.
     *
     * @param Closure(string|int): void $handler called with the tab's key
     */
    public function onClose(Closure $handler): self { $this->handlers['close'] = $handler; return $this; }

    /**
     * A tab was dragged to another place. Tabs can be dragged while there is this handler, and go back where
     * they were when the next render has them in the old order.
     *
     * @param Closure(list<string|int>): void $handler called with every tab's key, in the new order
     */
    public function onReorder(Closure $handler): self { $this->handlers['reorder'] = $handler; return $this; }

    public function kind(): string { return 'tabView'; }

    public function sameShape(Element $other): bool
    {
        return $other instanceof self && $other->managed() === $this->managed();
    }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive
    {
        return $parent->tabView($name, $this->titles, $this->selected, $this->managed());
    }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        $this->guardTabs();
        parent::apply($primitive, $before);

        if ($primitive instanceof TKTabView) {
            if ($this->managed()) {
                $primitive->setClosable(isset($this->handlers['close']));
                $primitive->setReorderable(isset($this->handlers['reorder']));
            } elseif (!$before instanceof self || $before->titles !== $this->titles) {
                $primitive->setTitles($this->titles);
            }
        }
    }

    /**
     * The index is one of the order given with it, so the page is chosen once the pages are there. A view that
     * names the page it named before leaves the one a person chose on show.
     */
    public function completed(TKPrimitive $primitive, ?Element $before): void
    {
        $same = $before instanceof self
            && ($before->selected === $this->selected)
            && ($before->selectedKey() === $this->selectedKey());

        if ($primitive instanceof TKTabView && !$same) {
            $primitive->setSelected($this->selected);
        }
    }

    private function managed(): bool
    {
        return isset($this->handlers['close'])
            || isset($this->handlers['reorder'])
            || array_any($this->children, static fn (?Element $child): bool => $child instanceof Tab);
    }

    private function selectedKey(): ?string
    {
        $key = (array_values(array_filter($this->children))[$this->selected] ?? null)?->keyed();

        return is_null($key) ? null : (string) $key;
    }

    private function guardTabs(): void
    {
        if (!$this->managed()) {
            return;
        }

        if ($this->titles !== []) {
            throw new ViewException('A <TabView> takes its titles from its <Tab> elements, or from [titles], not from both.');
        }

        foreach (array_filter($this->children) as $child) {
            if (!$child instanceof Tab) {
                throw new ViewException("A <TabView> whose tabs open, close or move holds only <Tab> elements, and was given [{$child->kind()}].");
            }

            if (is_null($child->keyed())) {
                throw new ViewException('A <Tab> has no [key]: its page could not be told from the others.');
            }
        }
    }
}
