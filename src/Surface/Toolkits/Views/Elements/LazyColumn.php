<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use Surface\Contracts\Toolkits\UI\Insets;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

/**
 * Virtualized vertical list: builds a ScrollView holding a Column with a lead spacer,
 * the built rows (first..last), and a tail spacer so only visible + overscan rows exist.
 */
final class LazyColumn extends Element
{
    private int $spacing = 0;

    private int $overscan = 2;

    private int $first = 0;

    private int $last = -1;

    private ?Closure $onWindow = null;

    private ?Closure $onNearEnd = null;

    private ?int $nearEndFiredForCount = null;

    public function __construct(
        private int $count,
        private int $rowHeight,
    ) {}

    public static function make(int $count, int $rowHeight): self
    {
        return new self($count, $rowHeight);
    }

    public function spacing(int $spacing): self
    {
        $this->spacing = $spacing;

        return $this;
    }

    public function overscan(int $overscan): self
    {
        $this->overscan = max(0, $overscan);

        return $this;
    }

    public function first(int $first): self
    {
        $this->first = $first;

        return $this;
    }

    public function last(int $last): self
    {
        $this->last = $last;

        return $this;
    }

    public function onWindow(Closure $handler): self
    {
        $this->onWindow = $handler;

        return $this;
    }

    public function onNearEnd(Closure $handler): self
    {
        $this->onNearEnd = $handler;

        return $this;
    }

    /**
     * Run with the width and height of what is seen of the list, in points, as it is laid out and
     * whenever it scrolls. A page that fits its rows to the list's width reads it here.
     */
    public function onResized(Closure $handler): self
    {
        $this->handlers['resized'] = $handler;

        return $this;
    }

    public function kind(): string
    {
        return 'lazyColumn';
    }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive
    {
        return $parent->scrollView($name, horizontal: false, vertical: true);
    }

    /**
     * @return list<Element|null>
     */
    public function children(): array
    {
        if ($this->count <= 0) {
            return [];
        }

        $step = $this->rowHeight + $this->spacing;
        $leadHeight = max(0, $this->first * $step);
        $tailCount = max(0, $this->count - 1 - $this->last);
        $tailHeight = max(0, $tailCount * $step);

        $column = Column::make($this->spacing)->fill('horizontal');
        $padding = $this->style()->padding;
        if (!is_null($padding)) {
            $column->padding($padding);
        }

        $rows = [];
        $rows[] = Spacer::make()->key('lead')->minSize([0, $leadHeight])->maxSize([0, $leadHeight]);
        foreach ($this->children as $child) {
            $rows[] = $child;
        }
        $rows[] = Spacer::make()->key('tail')->minSize([0, $tailHeight])->maxSize([0, $tailHeight]);

        return [$column->with(...$rows)];
    }

    /**
     * @return array<string, Closure>
     */
    public function handlers(): array
    {
        $handlers = $this->handlers;
        $handlers['scroll'] = function (int $x, int $y, int $width, int $height): void {
            $this->handleScroll($y, $height);
        };

        return $handlers;
    }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        if ($before instanceof self) {
            $this->nearEndFiredForCount = $before->nearEndFiredForCount;
        }

        parent::apply($primitive, $before);
    }

    private function handleScroll(int $y, int $height): void
    {
        if ($this->count <= 0) {
            return;
        }

        $step = max(1, $this->rowHeight + $this->spacing);
        $paddingTop = ($this->style()->padding ?? new Insets())->top;

        $first = max(0, (int) floor(($y - $paddingTop) / $step) - $this->overscan);
        $last = min($this->count - 1, (int) ceil(($y + $height - $paddingTop) / $step) + $this->overscan);

        if ($first !== $this->first || $last !== $this->last) {
            if (!is_null($this->onWindow)) {
                ($this->onWindow)($first, $last);
            }
        }

        if ($last === $this->count - 1 && $this->nearEndFiredForCount !== $this->count) {
            $this->nearEndFiredForCount = $this->count;
            if (!is_null($this->onNearEnd)) {
                ($this->onNearEnd)();
            }
        }
    }
}
