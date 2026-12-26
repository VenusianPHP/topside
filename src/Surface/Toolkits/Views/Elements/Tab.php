<?php

namespace Surface\Toolkits\Views\Elements;

use Surface\Contracts\Toolkits\UI\Insets;
use Surface\Contracts\Toolkits\UI\TKColumn;
use Surface\Contracts\Toolkits\UI\TKTabView;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;
use Surface\Contracts\Toolkits\UI\Tab as TabDescription;
use Surface\Contracts\Toolkits\Exceptions\ViewException;

/**
 * One tab of a TabView, around its page. The page is a column: its children, its spacing and every common
 * attribute are the page's, and the title, the mark and the close control the tab's.
 */
final class Tab extends Element
{
    private bool $changed = false;

    private bool $closable = true;

    private int $spacing = 0;

    public function __construct(private readonly string $title = '') {}

    public static function make(string $title = ''): self { return new self($title); }

    /**
     * Whether the tab is marked as holding something changed.
     */
    public function changed(bool $changed = true): self { $this->changed = $changed; return $this; }

    /**
     * Whether the tab has a close control, in a TabView that hears `close`.
     */
    public function closable(bool $closable = true): self { $this->closable = $closable; return $this; }

    public function spacing(int $spacing): self { $this->spacing = $spacing; return $this; }

    public function kind(): string { return 'tab'; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive
    {
        if (!$parent instanceof TKTabView) {
            throw new ViewException("[{$parent->path()}] is no tab view, and holds a <Tab>.");
        }

        return $parent->insertTab(count($parent->children()), $name, $this->described());
    }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        $tabs = $primitive->parent();

        if ($tabs instanceof TKTabView) {
            $tabs->setTab($primitive, $this->described());
        }

        if ($primitive instanceof TKColumn) {
            $padding = $this->style()->padding ?? new Insets();

            if (!$before instanceof self || $before->spacing !== $this->spacing) {
                $primitive->setSpacing($this->spacing);
            }

            if (!$before instanceof self || !$padding->equals($before->style()->padding ?? new Insets())) {
                $primitive->setPadding($padding);
            }
        }

        parent::apply($primitive, $before);
    }

    private function described(): TabDescription
    {
        return new TabDescription($this->key ?? '', $this->title, $this->changed, $this->closable);
    }
}
