<?php

namespace Surface\Toolkits\UI;

use DateTimeImmutable;
use Surface\Toolkits\ToolkitAPI;
use Surface\Contracts\Toolkits\Exceptions\ToolkitException;
use Surface\Contracts\Toolkits\Exceptions\UnregisteredPrimitiveException;
use Surface\Contracts\Toolkits\Mail\Views\PrimitiveClicked;
use Surface\Contracts\Toolkits\UI\Insets;
use Surface\Contracts\Toolkits\UI\ListRow;
use Surface\Contracts\Toolkits\UI\TreeNode;
use Surface\Contracts\Toolkits\UI\TableColumn;
use Surface\Contracts\Toolkits\UI\CollectionItem;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Toolkits\UI\TKRow as RowContract;
use Surface\Contracts\Toolkits\UI\TKFlow as FlowContract;
use Surface\Contracts\Toolkits\UI\TKGrid as GridContract;
use Surface\Contracts\Toolkits\UI\TKLink as LinkContract;
use Surface\Contracts\Toolkits\UI\TKTree as TreeContract;
use Surface\Contracts\Toolkits\UI\TKFixed as FixedContract;
use Surface\Contracts\Toolkits\UI\TKImage as ImageContract;
use Surface\Contracts\Toolkits\UI\TKLabel as LabelContract;
use Surface\Contracts\Toolkits\UI\TKTable as TableContract;
use Surface\Contracts\Toolkits\UI\TKVideo as VideoContract;
use Surface\Contracts\Toolkits\UI\TKAudio as AudioContract;
use Surface\Contracts\Toolkits\UI\TKButton as ButtonContract;
use Surface\Contracts\Toolkits\UI\TKCanvas as CanvasContract;
use Surface\Contracts\Toolkits\UI\TKColumn as ColumnContract;
use Surface\Contracts\Toolkits\UI\TKSlider as SliderContract;
use Surface\Contracts\Toolkits\UI\TKToggle as ToggleContract;
use Surface\Contracts\Toolkits\UI\TKOverlay as OverlayContract;
use Surface\Contracts\Toolkits\UI\TKSpinner as SpinnerContract;
use Surface\Contracts\Toolkits\UI\TKTabView as TabViewContract;
use Surface\Contracts\Toolkits\UI\TKWebView as WebViewContract;
use Surface\Contracts\Toolkits\UI\TKCheckbox as CheckboxContract;
use Surface\Contracts\Toolkits\UI\TKComboBox as ComboBoxContract;
use Surface\Contracts\Toolkits\UI\TKDropdown as DropdownContract;
use Surface\Contracts\Toolkits\UI\TKListView as ListViewContract;
use Surface\Contracts\Toolkits\UI\TKTextArea as TextAreaContract;
use Surface\Contracts\Toolkits\UI\TKPrimitive as PrimitiveContract;
use Surface\Contracts\Toolkits\UI\TKSeparator as SeparatorContract;
use Surface\Contracts\Toolkits\UI\TKScrollBar as ScrollBarContract;
use Surface\Contracts\Toolkits\UI\TKSplitView as SplitViewContract;
use Surface\Contracts\Toolkits\UI\TKTextInput as TextInputContract;
use Surface\Contracts\Toolkits\UI\TKDatepicker as DatepickerContract;
use Surface\Contracts\Toolkits\UI\TKRadioGroup as RadioGroupContract;
use Surface\Contracts\Toolkits\UI\TKScrollView as ScrollViewContract;
use Surface\Contracts\Toolkits\UI\TKProgressBar as ProgressBarContract;
use Surface\Contracts\Toolkits\UI\TKToggleButton as ToggleButtonContract;
use Surface\Contracts\Toolkits\UI\TKCollectionView as CollectionViewContract;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup as GroupContract;
use Surface\Contracts\Toolkits\UI\TKSpacer as SpacerContract;
use Surface\Contracts\Toolkits\UI\TKSegmentedControl as SegmentedControlContract;

abstract class TKPrimitiveGroup extends TKPrimitive implements GroupContract
{
    /** @var array<string, TKPrimitive> */
    protected array $children = [];

    private bool $clickable = false;

    abstract protected function attachChildNative(TKPrimitive $child): void;

    abstract protected function detachChildNative(TKPrimitive $child): void;

    abstract protected function reorderChildNative(TKPrimitive $child, int $index): void;

    /**
     * @return list<PrimitiveContract>
     */
    public function children(): array
    {
        return array_values($this->children);
    }

    public function find(string $path): ?PrimitiveContract
    {
        if ($path === '') {
            return null;
        }

        $segments = explode('.', $path);
        $current = $this;

        foreach ($segments as $segment) {
            if (!$current instanceof self || !isset($current->children[$segment])) {
                return null;
            }

            $current = $current->children[$segment];
        }

        return $current;
    }

    public function admit(string $name): void
    {
        $this->guardLive();
        self::guardName($name);

        if (isset($this->children[$name])) {
            throw new ToolkitException("Container [{$this->path()}] already has a child named [{$name}].");
        }
    }

    public function adopt(TKPrimitive $child): void
    {
        $this->children[$child->name()] = $child;
        $this->attachChildNative($child);
    }

    public function disown(TKPrimitive $child): void
    {
        $name = $child->name();
        if (!isset($this->children[$name]) || $this->children[$name] !== $child) {
            return;
        }

        unset($this->children[$name]);
        $this->detachChildNative($child);
    }

    public function reorderChild(TKPrimitive $child, int $index): void
    {
        $this->guardLive();

        $name = $child->name();
        if (!isset($this->children[$name]) || $this->children[$name] !== $child) {
            return;
        }

        $ordered = array_values($this->children);
        $current = array_search($child, $ordered, true);
        if ($current === false) {
            return;
        }

        $clamped = max(0, min($index, count($ordered) - 1));
        if ($current === $clamped) {
            return;
        }

        array_splice($ordered, $current, 1);
        array_splice($ordered, $clamped, 0, [$child]);

        $rebuilt = [];
        foreach ($ordered as $item) {
            $rebuilt[$item->name()] = $item;
        }

        $this->children = $rebuilt;
        $this->reorderChildNative($child, $clamped);
    }

    public function remove(): void
    {
        foreach (array_values($this->children) as $child) {
            if (!$child->isRemoved()) {
                $child->remove();
            }
        }

        parent::remove();
    }

    public function column(string $name, int $spacing = 0, Insets|int $padding = 0): ColumnContract
    {
        return $this->create(ColumnContract::class, $name, $spacing, Insets::from($padding));
    }

    public function row(string $name, int $spacing = 0, Insets|int $padding = 0): RowContract
    {
        return $this->create(RowContract::class, $name, $spacing, Insets::from($padding));
    }

    public function label(string $name, string $text): LabelContract
    {
        return $this->create(LabelContract::class, $name, $text);
    }

    public function button(string $name, string $label): ButtonContract
    {
        return $this->create(ButtonContract::class, $name, $label);
    }

    public function textInput(string $name, string $value = '', ?string $placeholder = null): TextInputContract
    {
        return $this->create(TextInputContract::class, $name, $value, $placeholder);
    }

    public function textArea(string $name, string $value = ''): TextAreaContract
    {
        return $this->create(TextAreaContract::class, $name, $value);
    }

    public function checkbox(string $name, string $label, bool $checked = false): CheckboxContract
    {
        return $this->create(CheckboxContract::class, $name, $label, $checked);
    }

    public function toggle(string $name, bool $on = false): ToggleContract
    {
        return $this->create(ToggleContract::class, $name, $on);
    }

    public function toggleButton(string $name, string $label, bool $pressed = false): ToggleButtonContract
    {
        return $this->create(ToggleButtonContract::class, $name, $label, $pressed);
    }

    /**
     * @param list<string> $segments
     */
    public function segmentedControl(string $name, array $segments = [], int $selected = 0): SegmentedControlContract
    {
        return $this->create(SegmentedControlContract::class, $name, $segments, $selected);
    }

    /**
     * @param list<string> $options
     */
    public function radioGroup(string $name, array $options = [], int $selected = 0, bool $horizontal = false): RadioGroupContract
    {
        return $this->create(RadioGroupContract::class, $name, $options, $selected, $horizontal);
    }

    /**
     * @param list<string> $options
     */
    public function dropdown(string $name, array $options = [], int $selected = 0): DropdownContract
    {
        return $this->create(DropdownContract::class, $name, $options, $selected);
    }

    /**
     * @param list<string> $options
     */
    public function comboBox(string $name, string $value = '', array $options = []): ComboBoxContract
    {
        return $this->create(ComboBoxContract::class, $name, $value, $options);
    }

    public function datepicker(string $name, ?DateTimeImmutable $date = null): DatepickerContract
    {
        return $this->create(DatepickerContract::class, $name, $date);
    }

    public function slider(string $name, float $min = 0.0, float $max = 100.0, float $value = 0.0): SliderContract
    {
        return $this->create(SliderContract::class, $name, $min, $max, $value);
    }

    public function progressBar(string $name, ?float $fraction = 0.0): ProgressBarContract
    {
        return $this->create(ProgressBarContract::class, $name, $fraction);
    }

    public function spinner(string $name, bool $spinning = true): SpinnerContract
    {
        return $this->create(SpinnerContract::class, $name, $spinning);
    }

    public function separator(string $name, bool $horizontal = true): SeparatorContract
    {
        return $this->create(SeparatorContract::class, $name, $horizontal);
    }

    public function link(string $name, string $text, string $url): LinkContract
    {
        return $this->create(LinkContract::class, $name, $text, $url);
    }

    public function image(string $name, ?string $file = null): ImageContract
    {
        return $this->create(ImageContract::class, $name, $file);
    }

    public function scrollView(string $name, bool $horizontal = false, bool $vertical = true): ScrollViewContract
    {
        return $this->create(ScrollViewContract::class, $name, $horizontal, $vertical);
    }

    public function scrollBar(string $name, bool $horizontal = false, float $maximum = 0.0, float $page = 0.0, float $value = 0.0): ScrollBarContract
    {
        return $this->create(ScrollBarContract::class, $name, $horizontal, $maximum, $page, $value);
    }

    public function splitView(string $name, bool $horizontal = true, float $position = 0.5): SplitViewContract
    {
        return $this->create(SplitViewContract::class, $name, $horizontal, $position);
    }

    /**
     * @param list<string> $titles
     */
    public function tabView(string $name, array $titles = [], int $selected = 0, bool $managed = false): TabViewContract
    {
        return $this->create(TabViewContract::class, $name, $titles, $selected, $managed);
    }

    public function grid(string $name, int $columns = 2, int $spacing = 0): GridContract
    {
        return $this->create(GridContract::class, $name, $columns, $spacing);
    }

    public function flow(string $name, int $spacing = 0): FlowContract
    {
        return $this->create(FlowContract::class, $name, $spacing);
    }

    public function fixed(string $name): FixedContract
    {
        return $this->create(FixedContract::class, $name);
    }

    public function overlay(string $name): OverlayContract
    {
        return $this->create(OverlayContract::class, $name);
    }

    /**
     * @param list<ListRow> $rows
     */
    public function listView(string $name, array $rows = []): ListViewContract
    {
        return $this->create(ListViewContract::class, $name, $rows);
    }

    /**
     * @param list<CollectionItem> $items
     */
    public function collectionView(string $name, array $items = []): CollectionViewContract
    {
        return $this->create(CollectionViewContract::class, $name, $items);
    }

    /**
     * @param list<TableColumn> $columns
     * @param list<array<string, string>> $rows
     */
    public function table(string $name, array $columns = [], array $rows = []): TableContract
    {
        return $this->create(TableContract::class, $name, $columns, $rows);
    }

    /**
     * @param list<TreeNode> $nodes
     */
    public function tree(string $name, array $nodes = []): TreeContract
    {
        return $this->create(TreeContract::class, $name, $nodes);
    }

    public function webView(string $name, ?string $url = null): WebViewContract
    {
        return $this->create(WebViewContract::class, $name, $url);
    }

    public function video(string $name, ?string $source = null): VideoContract
    {
        return $this->create(VideoContract::class, $name, $source);
    }

    public function audio(string $name, ?string $source = null): AudioContract
    {
        return $this->create(AudioContract::class, $name, $source);
    }

    public function canvas(string $name, ?DrawingSurface $surface = null): CanvasContract
    {
        return $this->create(CanvasContract::class, $name, $surface);
    }

    public function spacer(string $name): SpacerContract
    {
        return $this->create(SpacerContract::class, $name);
    }

    public function setClickable(bool $clickable): static
    {
        $this->guardLive();

        if ($this->clickable !== $clickable) {
            $this->clickable = $clickable;
            $api = $this->kit->api();
            if ($api instanceof ToolkitAPI) {
                $api->watchClicks($this, $clickable);
            }
        }

        return $this;
    }

    public function isClickable(): bool
    {
        return $this->clickable;
    }

    public function containerClicked(): void
    {
        $this->post(new PrimitiveClicked($this->kit->name(), $this->path(), $this->uuid()));
    }

    /**
     * @template T of PrimitiveContract
     * @param class-string<T> $contract
     * @return T
     */
    protected function create(string $contract, string $name, mixed ...$args): PrimitiveContract
    {
        $this->admit($name);

        $class = $this->kit->bridge()->primitiveFor($contract);
        if (is_null($class)) {
            throw new UnregisteredPrimitiveException($this->kit->bridge()->toolkit(), $contract);
        }

        return new $class($name, $this->kit, $this, ...$args);
    }
}
