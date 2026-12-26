<?php

namespace Surface\Contracts\Toolkits\UI;

use DateTimeImmutable;
use Surface\Contracts\Drawing\DrawingSurface;

interface TKPrimitiveGroup extends TKPrimitive
{
    /**
     * @return list<TKPrimitive>
     */
    public function children(): array;

    public function find(string $path): ?TKPrimitive;

    public function column(string $name, int $spacing = 0, Insets|int $padding = 0): TKColumn;

    public function row(string $name, int $spacing = 0, Insets|int $padding = 0): TKRow;

    public function label(string $name, string $text): TKLabel;

    public function button(string $name, string $label): TKButton;

    public function textInput(string $name, string $value = '', ?string $placeholder = null): TKTextInput;

    public function textArea(string $name, string $value = ''): TKTextArea;

    public function checkbox(string $name, string $label, bool $checked = false): TKCheckbox;

    public function toggle(string $name, bool $on = false): TKToggle;

    public function toggleButton(string $name, string $label, bool $pressed = false): TKToggleButton;

    /**
     * @param list<string> $segments
     */
    public function segmentedControl(string $name, array $segments = [], int $selected = 0): TKSegmentedControl;

    /**
     * Labelled options with exactly one selected, one under the other or, horizontal, side by side.
     *
     * @param list<string> $options
     */
    public function radioGroup(string $name, array $options = [], int $selected = 0, bool $horizontal = false): TKRadioGroup;

    /**
     * @param list<string> $options
     */
    public function dropdown(string $name, array $options = [], int $selected = 0): TKDropdown;

    /**
     * @param list<string> $options
     */
    public function comboBox(string $name, string $value = '', array $options = []): TKComboBox;

    public function datepicker(string $name, ?DateTimeImmutable $date = null): TKDatepicker;

    public function slider(string $name, float $min = 0.0, float $max = 100.0, float $value = 0.0): TKSlider;

    public function progressBar(string $name, ?float $fraction = 0.0): TKProgressBar;

    public function spinner(string $name, bool $spinning = true): TKSpinner;

    public function separator(string $name, bool $horizontal = true): TKSeparator;

    public function link(string $name, string $text, string $url): TKLink;

    public function image(string $name, ?string $file = null): TKImage;

    public function scrollView(string $name, bool $horizontal = false, bool $vertical = true): TKScrollView;

    /**
     * A scroll bar on its own, for something that scrolls what it draws itself. Its numbers are in the unit
     * the view counts in; see TKScrollBar for what each means.
     */
    public function scrollBar(string $name, bool $horizontal = false, float $maximum = 0.0, float $page = 0.0, float $value = 0.0): TKScrollBar;

    public function splitView(string $name, bool $horizontal = true, float $position = 0.5): TKSplitView;

    /**
     * @param list<string> $titles
     * @param bool $managed whether its tabs are opened, closed and moved, each with a Tab in place of an entry in $titles
     */
    public function tabView(string $name, array $titles = [], int $selected = 0, bool $managed = false): TKTabView;

    public function grid(string $name, int $columns = 2, int $spacing = 0): TKGrid;

    public function flow(string $name, int $spacing = 0): TKFlow;

    public function fixed(string $name): TKFixed;

    public function overlay(string $name): TKOverlay;

    /**
     * @param list<ListRow> $rows
     */
    public function listView(string $name, array $rows = []): TKListView;

    /**
     * @param list<CollectionItem> $items
     */
    public function collectionView(string $name, array $items = []): TKCollectionView;

    /**
     * @param list<TableColumn> $columns
     * @param list<array<string, string>> $rows
     */
    public function table(string $name, array $columns = [], array $rows = []): TKTable;

    /**
     * @param list<TreeNode> $nodes
     */
    public function tree(string $name, array $nodes = []): TKTree;

    public function webView(string $name, ?string $url = null): TKWebView;

    public function video(string $name, ?string $source = null): TKVideo;

    public function audio(string $name, ?string $source = null): TKAudio;

    /**
     * A canvas hosting the surface, made to suit it. With no surface it is a bare widget.
     */
    public function canvas(string $name, ?DrawingSurface $surface = null): TKCanvas;

    public function spacer(string $name): TKSpacer;

    public function setClickable(bool $clickable): static;

    public function isClickable(): bool;

    /** Called by the toolkit when a person clicks the container while it is clickable. */
    public function containerClicked(): void;
}
