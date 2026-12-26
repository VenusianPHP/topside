<?php

namespace Surface\Toolkits\UI;

use Closure;
use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\Tab;
use Surface\Contracts\Toolkits\UI\TKColumn;
use Surface\Toolkits\ToolkitLibraryConnectionBridge;
use Surface\Contracts\Toolkits\Mail\Views\TabSelected;
use Surface\Contracts\Toolkits\Mail\Views\TabsReordered;
use Surface\Contracts\Toolkits\Exceptions\ToolkitException;
use Surface\Contracts\Toolkits\Mail\Views\TabCloseRequested;
use Surface\Contracts\Toolkits\UI\TKTabView as TabViewContract;
use Surface\Contracts\Toolkits\UI\TKPrimitive as PrimitiveContract;

/**
 * Pages of which one is on show, each with a tab.
 *
 * A tab view with titles gives its pages the entries of a list, by their order. One that manages its tabs
 * has a Tab for each page, which stays with the page as others are opened, closed and moved. This class
 * keeps the books for both; a toolkit's tab view shows them, and takes up applyTab(), applyClosable() and
 * applyReorderable() where its library can.
 */
abstract class TKTabView extends TKPrimitiveGroup implements TabViewContract
{
    /** @var list<string> */
    protected array $titles;

    protected int $selected;

    /** @var array<string, Tab> what the tab of each page shows, by the page's name, while the tabs are managed */
    private array $tabs = [];

    private bool $closable = false;

    private bool $reorderable = false;

    /**
     * @param list<string> $titles
     * @param bool $managed whether each page has a Tab of its own in place of an entry in $titles
     */
    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        array $titles = [],
        int $selected = 0,
        protected readonly bool $managed = false,
    ) {
        $this->titles = $managed ? [] : array_values($titles);
        $this->selected = max(0, $selected);

        parent::__construct($name, $kit, $parent);
    }

    abstract protected function applySelected(int $index): void;

    /**
     * @param list<string> $titles
     */
    abstract protected function applyTitles(array $titles): void;

    /**
     * Shows a page's tab as it is described now, its mark included, and answers whether it did. A toolkit
     * whose tabs show only a title leaves it, and is given the titles by applyTitles().
     */
    protected function applyTab(TKPrimitive $page, Tab $tab): bool
    {
        return false;
    }

    /**
     * Gives the tabs that can be closed a close control, or takes it from them, and answers whether it did.
     * Its press is reported with closePressed().
     */
    protected function applyClosable(bool $closable): bool
    {
        return false;
    }

    /**
     * Lets a person drag a tab along the bar, or no longer, and answers whether it did. The place where a tab
     * is let go is reported with tabDropped().
     */
    protected function applyReorderable(bool $reorderable): bool
    {
        return false;
    }

    public function selected(): int { return $this->selected; }

    public function setSelected(int $index): static
    {
        $this->guardLive();
        $clamped = max(0, $index);
        if ($this->selected !== $clamped) {
            $this->selected = $clamped;
            $this->quietly(fn () => $this->applySelected($clamped));
        }

        return $this;
    }

    public function titles(): array { return $this->titles; }

    public function setTitles(array $titles): static
    {
        $this->guardLive();

        if ($this->managed) {
            throw new ToolkitException("Tab view [{$this->path()}] manages its tabs: each has a title of its own.");
        }

        $values = array_values($titles);
        if ($this->titles !== $values) {
            $this->titles = $values;
            $this->quietly(fn () => $this->applyTitles($values));
        }

        return $this;
    }

    public function insertTab(int $index, string $name, Tab $tab): TKColumn
    {
        $this->guardManaged();
        $this->admit($name);
        $this->guardKey($tab);

        $this->tabs[$name] = $tab;

        return $this->column($name)->moveTo($index);
    }

    public function removeTab(int $index): static
    {
        $this->guardManaged();
        $page = $this->children()[$index] ?? null;

        if (is_null($page)) {
            throw new ToolkitException("Tab view [{$this->path()}] has no tab at [{$index}].");
        }

        $page->remove();

        return $this;
    }

    public function setTab(PrimitiveContract $page, Tab $tab): static
    {
        $this->guardManaged();
        $name = $page->name();

        if (($this->children[$name] ?? null) !== $page) {
            throw new ToolkitException("Tab view [{$this->path()}] holds no page [{$page->path()}].");
        }

        $before = $this->tabs[$name];

        if (!$tab->equals($before)) {
            $this->guardKey($tab, $name);
            $this->tabs[$name] = $tab;
            $this->titles = $this->tabTitles();

            if ($tab->title !== $before->title) {
                $this->quietly(fn () => $this->applyTitles($this->titles));
            }

            $this->showTab($page, $tab);
        }

        return $this;
    }

    public function tabs(): array
    {
        return $this->managed ? array_map($this->tabOf(...), array_values($this->children)) : [];
    }

    public function setClosable(bool $closable): static
    {
        $this->guardManaged();

        if ($this->closable !== $closable) {
            $this->closable = $closable;
            $taken = false;
            $this->quietly(function () use ($closable, &$taken): void { $taken = $this->applyClosable($closable); });

            if ($closable && !$taken) {
                $this->refuse('has no close control on a tab');
            }
        }

        return $this;
    }

    public function isClosable(): bool { return $this->closable; }

    public function setReorderable(bool $reorderable): static
    {
        $this->guardManaged();

        if ($this->reorderable !== $reorderable) {
            $this->reorderable = $reorderable;
            $taken = false;
            $this->quietly(function () use ($reorderable, &$taken): void { $taken = $this->applyReorderable($reorderable); });

            if ($reorderable && !$taken) {
                $this->refuse('drags no tab along its bar');
            }
        }

        return $this;
    }

    public function isReorderable(): bool { return $this->reorderable; }

    /**
     * A page put in a managed tab view without a tab gets one with the page's name.
     */
    public function adopt(TKPrimitive $child): void
    {
        $name = $child->name();

        if ($this->managed) {
            $this->tabs[$name] ??= new Tab($name, $name);
            $this->titles[] = $this->tabs[$name]->title;
        }

        $this->keepingSelection(fn () => parent::adopt($child));

        if ($this->managed) {
            $this->showTab($child, $this->tabs[$name]);
        }
    }

    public function disown(TKPrimitive $child): void
    {
        if (($this->children[$child->name()] ?? null) === $child) {
            $this->keepingSelection(fn () => parent::disown($child));
            unset($this->tabs[$child->name()]);

            if ($this->managed) {
                $this->titles = $this->tabTitles();
            }
        }
    }

    public function reorderChild(TKPrimitive $child, int $index): void
    {
        $this->keepingSelection(fn () => parent::reorderChild($child, $index));

        if ($this->managed) {
            $this->titles = $this->tabTitles();
        }
    }

    /**
     * What the tab of a page shows, for a toolkit's tab view that manages its tabs.
     */
    protected function tabOf(TKPrimitive $page): Tab
    {
        return $this->tabs[$page->name()];
    }

    /**
     * The library reports the page on show changed.
     */
    protected function tabChanged(int $index): void
    {
        $index = max(0, $index);
        if ($this->selected === $index) {
            return;
        }

        $this->selected = $index;
        $page = array_keys($this->children)[$index] ?? '';
        $this->post(new TabSelected($this->kit->name(), $this->path(), $this->uuid(), $this->selected, ($this->tabs[$page] ?? null)?->key));
    }

    /**
     * The library reports a tab's close control pressed. The tab stays until the view removes it.
     */
    protected function closePressed(TKPrimitive $page): void
    {
        if ($this->closable && $this->holds($page) && $this->tabOf($page)->closable) {
            $this->post(new TabCloseRequested($this->kit->name(), $this->path(), $this->uuid(), $this->tabOf($page)->key));
        }
    }

    /**
     * The library reports a dragged tab let go at a place in the bar. The tab goes there, and the new order is
     * posted, unless it is where it was.
     */
    protected function tabDropped(TKPrimitive $page, int $index): void
    {
        if ($this->reorderable && $this->holds($page)) {
            $before = array_keys($this->children);
            $this->reorderChild($page, $index);

            if (array_keys($this->children) !== $before) {
                $this->post(new TabsReordered(
                    $this->kit->name(), $this->path(), $this->uuid(), array_map(static fn (Tab $tab): string|int => $tab->key, $this->tabs()),
                ));
            }
        }
    }

    /**
     * Changes the pages and keeps the one on show, wherever it is afterwards. When it was removed, the page
     * that took its place is on show, or the last one. A library picks a page of its own meanwhile.
     */
    private function keepingSelection(Closure $change): void
    {
        $wanted = $this->selected;
        $shown = $this->children()[$wanted] ?? null;

        $this->quietly($change);

        $children = $this->children();
        $at = is_null($shown) ? false : array_search($shown, $children, true);

        $this->selected = match (true) {
            $at !== false => $at,
            !is_null($shown) => max(0, min($wanted, count($children) - 1)),
            default => $wanted,
        };

        if (isset($children[$this->selected])) {
            $this->quietly(fn () => $this->applySelected($this->selected));
        }
    }

    private function showTab(TKPrimitive $page, Tab $tab): void
    {
        $taken = false;
        $this->quietly(function () use ($page, $tab, &$taken): void { $taken = $this->applyTab($page, $tab); });

        if ($tab->changed && !$taken) {
            $this->refuse('has no mark for a changed tab');
        }
    }

    /**
     * @return list<string>
     */
    private function tabTitles(): array
    {
        return array_map(static fn (Tab $tab): string => $tab->title, $this->tabs());
    }

    private function holds(TKPrimitive $page): bool
    {
        return ($this->children[$page->name()] ?? null) === $page;
    }

    private function refuse(string $what): void
    {
        $bridge = $this->kit->bridge();

        if ($bridge instanceof ToolkitLibraryConnectionBridge) {
            $bridge->logFailureOnce("Toolkit [{$bridge->toolkit()}] {$what}.");
        }
    }

    private function guardManaged(): void
    {
        $this->guardLive();

        if (!$this->managed) {
            throw new ToolkitException("Tab view [{$this->path()}] was made with titles: it does not manage its tabs.");
        }
    }

    /**
     * @param string|null $page the name of the page the tab is for, when it has one already
     */
    private function guardKey(Tab $tab, ?string $page = null): void
    {
        foreach ($this->children as $other) {
            if (($other->name() !== $page) && ((string) $this->tabOf($other)->key === (string) $tab->key)) {
                throw new ToolkitException("Two tabs of [{$this->path()}] have the key [{$tab->key}].");
            }
        }
    }
}
