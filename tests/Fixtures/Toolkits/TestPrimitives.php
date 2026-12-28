<?php

namespace Venusian\Topside\Tests\Fixtures\Toolkits;

use DateTimeImmutable;
use Surface\Contracts\Toolkits\UI\ButtonRole;
use Surface\Contracts\Toolkits\UI\ButtonStyle;
use Surface\Contracts\Toolkits\UI\IconPosition;
use Surface\Contracts\Toolkits\UI\ImageScaling;
use Surface\Contracts\Toolkits\UI\Justify;
use Surface\Contracts\Toolkits\UI\Tab;
use Surface\Contracts\Toolkits\UI\TextMotion;
use Surface\Contracts\Toolkits\UI\TextCommand;
use Surface\Toolkits\UI\TKColumn;
use Surface\Toolkits\UI\TKRow;
use Surface\Toolkits\UI\TKFlow;
use Surface\Toolkits\UI\TKGrid;
use Surface\Toolkits\UI\TKFixed;
use Surface\Toolkits\UI\TKOverlay;
use Surface\Toolkits\UI\TKScrollBar;
use Surface\Toolkits\UI\TKScrollView;
use Surface\Toolkits\UI\TKSplitView;
use Surface\Toolkits\UI\TKTabView;
use Surface\Toolkits\UI\TKLabel;
use Surface\Toolkits\UI\TKButton;
use Surface\Toolkits\UI\TKLink;
use Surface\Toolkits\UI\TKTextInput;
use Surface\Toolkits\UI\TKTextArea;
use Surface\Toolkits\UI\TKCheckbox;
use Surface\Toolkits\UI\TKToggle;
use Surface\Toolkits\UI\TKToggleButton;
use Surface\Toolkits\UI\TKSegmentedControl;
use Surface\Toolkits\UI\TKRadioGroup;
use Surface\Toolkits\UI\TKDropdown;
use Surface\Toolkits\UI\TKComboBox;
use Surface\Toolkits\UI\TKDatepicker;
use Surface\Toolkits\UI\TKSlider;
use Surface\Toolkits\UI\TKProgressBar;
use Surface\Toolkits\UI\TKSpinner;
use Surface\Toolkits\UI\TKSeparator;
use Surface\Toolkits\UI\TKImage;
use Surface\Toolkits\UI\TKListView;
use Surface\Toolkits\UI\TKCollectionView;
use Surface\Toolkits\UI\TKTable;
use Surface\Toolkits\UI\TKTree;
use Surface\Toolkits\UI\TKWebView;
use Surface\Toolkits\UI\TKVideo;
use Surface\Toolkits\UI\TKAudio;
use Surface\Toolkits\UI\TKCanvas;
use Surface\Toolkits\UI\TKSpacer;
use Surface\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\Insets;
use Surface\Drawing\ShaderSurface;
use Surface\Contracts\Input\Key;
use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Input\PointerButton;
use Surface\Contracts\Drawing\NativeHandle;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\OutputsPixels;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Drawing\SurfaceBacking;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\NativeHandleKind;

class TestColumn extends TKColumn
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'column', 'name' => $this->name]; }
    protected function applySpacing(int $spacing): void { $this->node->spacing = $spacing; }
    protected function applyJustify(Justify $justify): void { $this->node->justify = $justify; }
    protected function applyPadding(Insets $padding): void { $this->node->padding = $padding; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function attachChildNative(TKPrimitive $child): void {}
    protected function detachChildNative(TKPrimitive $child): void {}
    protected function reorderChildNative(TKPrimitive $child, int $index): void {}
    protected function destroyNative(): void { $this->node->destroyed = true; }
    public function simulateClick(): void { $this->containerClicked(); }
}

class TestRow extends TKRow
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'row', 'name' => $this->name]; }
    protected function applySpacing(int $spacing): void { $this->node->spacing = $spacing; }
    protected function applyHomogeneous(bool $homogeneous): void { $this->node->homogeneous = $homogeneous; }
    protected function applyJustify(Justify $justify): void { $this->node->justify = $justify; }
    protected function applyPadding(Insets $padding): void { $this->node->padding = $padding; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function attachChildNative(TKPrimitive $child): void {}
    protected function detachChildNative(TKPrimitive $child): void {}
    protected function reorderChildNative(TKPrimitive $child, int $index): void {}
    protected function destroyNative(): void { $this->node->destroyed = true; }
    public function simulateClick(): void { $this->containerClicked(); }
}

class TestOverlay extends TKOverlay
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'overlay', 'name' => $this->name]; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function attachChildNative(TKPrimitive $child): void {}
    protected function detachChildNative(TKPrimitive $child): void {}
    protected function reorderChildNative(TKPrimitive $child, int $index): void {}
    protected function destroyNative(): void { $this->node->destroyed = true; }
    public function simulateClick(): void { $this->containerClicked(); }
}

class TestFlow extends TKFlow
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'flow', 'name' => $this->name]; }
    protected function applySpacing(int $spacing): void { $this->node->spacing = $spacing; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function attachChildNative(TKPrimitive $child): void {}
    protected function detachChildNative(TKPrimitive $child): void {}
    protected function reorderChildNative(TKPrimitive $child, int $index): void {}
    protected function destroyNative(): void { $this->node->destroyed = true; }
}

class TestGrid extends TKGrid
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'grid', 'name' => $this->name]; }
    protected function applyColumns(int $columns): void { $this->node->columns = $columns; }
    protected function applySpacing(int $spacing): void { $this->node->spacing = $spacing; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function attachChildNative(TKPrimitive $child): void {}
    protected function detachChildNative(TKPrimitive $child): void {}
    protected function reorderChildNative(TKPrimitive $child, int $index): void {}
    protected function destroyNative(): void { $this->node->destroyed = true; }
}

class TestFixed extends TKFixed
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'fixed', 'name' => $this->name]; }
    protected function applyChildFrame(\Surface\Contracts\Toolkits\UI\TKPrimitive $child, int $x, int $y, ?int $width, ?int $height): void {}
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function attachChildNative(TKPrimitive $child): void {}
    protected function detachChildNative(TKPrimitive $child): void {}
    protected function reorderChildNative(TKPrimitive $child, int $index): void {}
    protected function destroyNative(): void { $this->node->destroyed = true; }
}

class TestScrollView extends TKScrollView
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'scrollView', 'name' => $this->name]; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function attachChildNative(TKPrimitive $child): void {}
    protected function detachChildNative(TKPrimitive $child): void {}
    protected function reorderChildNative(TKPrimitive $child, int $index): void {}
    protected function destroyNative(): void { $this->node->destroyed = true; }
    protected function applySpacing(int $spacing): void { $this->node->spacing = $spacing; }
    public function simulateScroll(int $x, int $y, int $width, int $height): void { $this->scrolled($x, $y, $width, $height); }

    /** Whether this library scrolls from code. */
    public bool $takesOffset = true;

    /** @var array{0: int, 1: int} the width and height of the content as laid out so far */
    public array $extent = [0, 0];

    /** @var array{0: int, 1: int}|null how much is seen once the layout is brought up to date; null for no change */
    public ?array $shows = null;

    /** @var list<array{0: int, 1: int}> each offset asked for */
    public array $asked = [];

    /** Goes as far as the content reaches, and reports the move as a library reports any. */
    protected function applyOffset(int $x, int $y): ?array
    {
        if (!$this->takesOffset) {
            return parent::applyOffset($x, $y);
        }

        $this->asked[] = [$x, $y];
        [$width, $height] = $this->shows ?? $this->viewport;
        $this->scrolled(
            max(0, min($x, $this->extent[0] - $width)),
            max(0, min($y, $this->extent[1] - $height)),
            $width,
            $height,
        );

        return $this->offset;
    }
}

class TestScrollBar extends TKScrollBar
{
    public object $node;

    /** Whether the library reports a change PHP makes as it does a person's. */
    public bool $echoes = false;

    /** @var list<array{0: string, 1: float, 2?: float}> each hook called, with what it was given */
    public array $calls = [];

    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'scrollBar', 'active' => $this->scrolls()]; }
    protected function applyValue(float $value): void
    {
        $this->calls[] = ['value', $value];

        if ($this->echoes) {
            $this->moved($value);
        }
    }
    protected function applyRange(float $maximum, float $page): void
    {
        $this->calls[] = ['range', $maximum, $page];
        $this->node->active = $this->isEnabled() && $this->scrolls();

        if ($this->echoes) {
            $this->moved($this->value);
        }
    }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->active = $enabled && $this->scrolls(); }
    protected function destroyNative(): void { $this->node->destroyed = true; }
    public function share(): float { return $this->proportion(); }
    public function simulateMove(float $value): void { $this->moved($value); }
    public function simulatePage(int $pages): void { $this->paged($pages); }
}

class TestSplitView extends TKSplitView
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'splitView', 'name' => $this->name]; }
    protected function applyPosition(float $position): void { $this->node->position = $position; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function attachChildNative(TKPrimitive $child): void {}
    protected function detachChildNative(TKPrimitive $child): void {}
    protected function reorderChildNative(TKPrimitive $child, int $index): void {}
    protected function destroyNative(): void { $this->node->destroyed = true; }
}

class TestTabView extends TKTabView
{
    public object $node;

    /** Whether this library marks, closes and drags tabs. */
    public static bool $managesTabs = true;

    /** @var list<array{0: string, 1: Tab}> each page's name and tab, as it was shown */
    public array $shownTabs = [];

    /** @var list<array{0: string, 1: bool}> what it was told of closing and dragging */
    public array $told = [];

    protected function applyTab(TKPrimitive $page, Tab $tab): bool
    {
        if (self::$managesTabs) {
            $this->shownTabs[] = [$page->name(), $tab];
        }

        return self::$managesTabs || parent::applyTab($page, $tab);
    }
    protected function applyClosable(bool $closable): bool
    {
        $this->told[] = ['closable', $closable];

        return self::$managesTabs || parent::applyClosable($closable);
    }
    protected function applyReorderable(bool $reorderable): bool
    {
        $this->told[] = ['reorderable', $reorderable];

        return self::$managesTabs || parent::applyReorderable($reorderable);
    }
    public function simulateSelect(int $index): void { $this->tabChanged($index); }
    public function simulateClose(int $index): void { $this->closePressed($this->children()[$index]); }
    public function simulateDrop(int $from, int $to): void { $this->tabDropped($this->children()[$from], $to); }
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'tabView', 'name' => $this->name]; }
    protected function applyTitles(array $titles): void { $this->node->titles = $titles; }
    protected function applySelected(int $index): void { $this->node->selected = $index; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function attachChildNative(TKPrimitive $child): void {}
    protected function detachChildNative(TKPrimitive $child): void {}
    protected function reorderChildNative(TKPrimitive $child, int $index): void {}
    protected function destroyNative(): void { $this->node->destroyed = true; }
}

class TestLabel extends TKLabel
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'label', 'text' => $this->text]; }
    protected function applyText(string $text): void { $this->node->text = $text; }
    protected function applyTruncated(bool $truncated): void { $this->node->truncated = $truncated; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function destroyNative(): void { $this->node->destroyed = true; }
}

class TestButton extends TKButton
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'button', 'label' => $this->label]; }
    protected function applyLabel(string $label): void { $this->node->label = $label; }
    protected function applyButtonStyle(ButtonStyle $style): void { $this->node->style = $style; }
    protected function applyIcon(?string $symbol, ?string $file, IconPosition $position): void { $this->node->icon = [$symbol, $file, $position]; }
    protected function applyRole(ButtonRole $role): void { $this->node->role = $role; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function destroyNative(): void { $this->node->destroyed = true; }
    public function simulateClick(): void { $this->clicked(); }
}

class TestLink extends TKLink
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'link', 'text' => $this->text, 'url' => $this->url]; }
    protected function applyText(string $text): void { $this->node->text = $text; }
    protected function applyUrl(string $url): void { $this->node->url = $url; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function destroyNative(): void { $this->node->destroyed = true; }
}

class TestTextInput extends TKTextInput
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'textInput', 'value' => $this->value]; }
    protected function applyValue(string $value): void { $this->node->value = $value; }
    protected function applyPlaceholder(?string $placeholder): void { $this->node->placeholder = $placeholder; }
    protected function applySecret(bool $secret): void { $this->node->secret = $secret; }
    protected function applyBorderless(bool $borderless): void { $this->node->borderless = $borderless; }
    protected function applySearch(bool $search): void { $this->node->search = $search; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function destroyNative(): void { $this->node->destroyed = true; }
    public function simulateChange(string $value): void { $this->changed($value); }
    public function simulateSubmit(string $value): void { $this->submitted($value); }
    public function simulateCancel(): void { $this->cancelled(); }
    public function simulateFocus(bool $focused): void { $this->focusChanged($focused); }
}

class TestTextArea extends TKTextArea
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'textArea', 'value' => $this->value]; }
    protected function applyValue(string $value): void { $this->node->value = $value; }
    protected function applyReadOnly(bool $readOnly): void { $this->node->readOnly = $readOnly; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function destroyNative(): void { $this->node->destroyed = true; }
}

class TestCheckbox extends TKCheckbox
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'checkbox', 'label' => $this->label, 'checked' => $this->checked]; }
    protected function applyLabel(string $label): void { $this->node->label = $label; }
    protected function applyChecked(bool $checked): void { $this->node->checked = $checked; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function destroyNative(): void { $this->node->destroyed = true; }
    public function simulateToggle(bool $checked): void { $this->toggled($checked); }
}

class TestToggle extends TKToggle
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'toggle', 'on' => $this->on]; }
    protected function applyOn(bool $on): void { $this->node->on = $on; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function destroyNative(): void { $this->node->destroyed = true; }
}

class TestToggleButton extends TKToggleButton
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'toggleButton', 'label' => $this->label]; }
    protected function applyLabel(string $label): void { $this->node->label = $label; }
    protected function applyPressed(bool $pressed): void { $this->node->pressed = $pressed; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function destroyNative(): void { $this->node->destroyed = true; }
}

class TestSegmentedControl extends TKSegmentedControl
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'segmentedControl']; }
    protected function applySegments(array $segments): void { $this->node->segments = $segments; }
    protected function applySelected(int $index): void { $this->node->selected = $index; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function destroyNative(): void { $this->node->destroyed = true; }
}

class TestRadioGroup extends TKRadioGroup
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'radioGroup', 'options' => $this->options, 'selected' => $this->selected]; }
    protected function applyOptions(array $options): void { $this->node->options = $options; }
    protected function applySelected(int $index): void { $this->node->selected = $index; }
    protected function applyDisabledOptions(array $indexes): void { $this->node->disabledOptions = $indexes; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function destroyNative(): void { $this->node->destroyed = true; }

    /** The library shows the option as selected, then says so. */
    public function simulateChoose(int $index): void
    {
        $this->node->selected = $index;
        $this->chosen($index);
    }
}

class TestDropdown extends TKDropdown
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'dropdown']; }
    protected function applyOptions(array $options): void { $this->node->options = $options; }
    protected function applySelected(int $index): void { $this->node->selected = $index; }
    protected function applyIcons(array $icons, bool $iconOnly): void { $this->node->icons = $icons; $this->node->iconOnly = $iconOnly; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function destroyNative(): void { $this->node->destroyed = true; }
}

class TestComboBox extends TKComboBox
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'comboBox']; }
    protected function applyValue(string $value): void { $this->node->value = $value; }
    protected function applyOptions(array $options): void { $this->node->options = $options; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function destroyNative(): void { $this->node->destroyed = true; }
}

class TestDatepicker extends TKDatepicker
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'datepicker']; }
    protected function applyDate(DateTimeImmutable $date): void { $this->node->date = $date; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function destroyNative(): void { $this->node->destroyed = true; }
}

class TestSlider extends TKSlider
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'slider']; }
    protected function applyRange(float $min, float $max): void { $this->node->min = $min; $this->node->max = $max; }
    protected function applyValue(float $value): void { $this->node->value = $value; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function destroyNative(): void { $this->node->destroyed = true; }
}

class TestProgressBar extends TKProgressBar
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'progressBar']; }
    protected function applyFraction(?float $fraction): void { $this->node->fraction = $fraction; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function destroyNative(): void { $this->node->destroyed = true; }
}

class TestSpinner extends TKSpinner
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'spinner']; }
    protected function applySpinning(bool $spinning): void { $this->node->spinning = $spinning; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function destroyNative(): void { $this->node->destroyed = true; }
}

class TestSeparator extends TKSeparator
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'separator']; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function destroyNative(): void { $this->node->destroyed = true; }
}

class TestImage extends TKImage
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'image']; }
    protected function applyFile(?string $file): void { $this->node->file = $file; }
    protected function applyScaling(ImageScaling $scaling): void { $this->node->scaling = $scaling; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function destroyNative(): void { $this->node->destroyed = true; }
}

class TestListView extends TKListView
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'listView']; }
    protected function applyRows(array $rows): void { $this->node->rows = $rows; }
    protected function applySelected(?string $id): void { $this->node->selected = $id; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function destroyNative(): void { $this->node->destroyed = true; }
}

class TestCollectionView extends TKCollectionView
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'collectionView']; }
    protected function applyItems(array $items): void { $this->node->items = $items; }
    protected function applySelected(?string $id): void { $this->node->selected = $id; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function destroyNative(): void { $this->node->destroyed = true; }
}

class TestTable extends TKTable
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'table']; }
    protected function applyColumns(array $columns): void { $this->node->columns = $columns; }
    protected function applyRows(array $rows): void { $this->node->rows = $rows; }
    protected function applySelectedRow(?int $index): void { $this->node->selected = $index; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function destroyNative(): void { $this->node->destroyed = true; }
}

class TestTree extends TKTree
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'tree']; }
    protected function applyNodes(array $nodes): void { $this->node->nodes = $nodes; }
    protected function applySelected(?string $id): void { $this->node->selected = $id; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function destroyNative(): void { $this->node->destroyed = true; }
}

class TestWebView extends TKWebView
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'webView']; }
    protected function applyUrl(string $url): void { $this->node->url = $url; }
    protected function applyHtml(string $html, ?string $baseUrl): void { $this->node->html = $html; $this->node->baseUrl = $baseUrl; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function destroyNative(): void { $this->node->destroyed = true; }
}

/**
 * A player whose library is the test. A source that names no file it has cannot be opened, and it tells
 * that it plays and pauses as soon as it is asked to.
 */
trait TestsMedia
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['plays' => 0, 'at' => 0.0]; }
    protected function applySource(?string $source): void
    {
        $this->node->source = $source;
        $this->node->at = 0.0;

        if ($source === 'missing.mp4') {
            $this->failed('there is no such file');
        }
    }
    protected function applyPlay(): void { $this->node->plays++; $this->startedPlaying(); }
    protected function applyPause(): void { $this->paused(); }
    protected function applySeek(float $seconds): void { $this->node->at = $seconds; }
    protected function applyControls(bool $controls): void { $this->node->controls = $controls; }
    protected function applyVolume(float $volume): void { $this->node->volume = $volume; }
    protected function applyMuted(bool $muted): void { $this->node->muted = $muted; }
    protected function applyLoop(bool $loop): void { $this->node->loop = $loop; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function destroyNative(): void { $this->node->destroyed = true; }
    public function position(): float { return $this->node->at; }
    public function duration(): ?float { return is_null($this->source) ? null : 60.0; }
    public function simulateEnd(): void { $this->ended(); }
}

class TestVideo extends TKVideo { use TestsMedia; }

class TestAudio extends TKAudio { use TestsMedia; }

class TestSpacer extends TKSpacer
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'spacer', 'name' => $this->name]; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function destroyNative(): void { $this->node->destroyed = true; }
}

/**
 * A canvas whose library is the test: it is in a window when told, has the size and scale it is
 * given, gives a shader surface a handle and a pixel surface neither, and has no creation switch for a
 * named graphics API but 'test'. It keeps the pixels, the events to listen for and the areas its library
 * is given, and reports a pointer's events when told.
 */
class TestCanvas extends TKCanvas implements OutputsPixels
{
    /** @var list<array{0: PixelMemory, 1: list<Rect>}> the pixels output() was handed, with their rectangles */
    public array $shown = [];

    public object $node;
    public bool $inWindow = false;
    public int $width = 0;
    public int $height = 0;
    public float $scale = 2.0;
    public bool $backs = true;
    public int $backed = 0;

    /** @var list<list<\Surface\Contracts\Toolkits\UI\CanvasEvent>> each list of events its library was told to listen for */
    public array $listened = [];

    /** @var list<list<\Surface\Contracts\Toolkits\UI\CanvasCursor>> each list of cursor areas its library was given */
    public array $appliedCursors = [];

    /** @var list<list<\Surface\Contracts\Toolkits\UI\CanvasTooltip>> each list of tooltip areas its library was given */
    public array $appliedTooltips = [];

    /** @var list<bool> each time its library was told whether the canvas takes the focus */
    public array $appliedFocusable = [];

    /** @var list<bool> each time its library was asked to give the canvas the focus or take it back */
    public array $focusAsked = [];

    /** Whether its library gives the focus when asked. */
    public bool $givesFocus = true;

    /** The format the widget states it shows pixels in; null for one that states none. */
    public ?PixelFormat $format = null;

    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'canvas', 'madeFor' => $this->hosted()]; }
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function destroyNative(): void { $this->node->destroyed = true; }

    protected function unsuited(DrawingSurface $surface): ?string
    {
        return (($surface instanceof ShaderSurface) && !is_null($surface->api) && ($surface->api != 'test'))
            ? "the test toolkit has no creation switch for [{$surface->api}]"
            : null;
    }

    protected function realized(): bool { return $this->inWindow; }

    public function output(PixelMemory $pixels, Rect ...$changed): bool
    {
        $this->shown[] = [$pixels, array_values($changed)];

        return true;
    }

    protected function measure(): SurfaceGeometry { return new SurfaceGeometry($this->width, $this->height, $this->scale, $this->format); }

    protected function back(DrawingSurface $surface): ?SurfaceBacking
    {
        $this->backed++;

        return match (true) {
            !$this->backs => null,
            $surface instanceof ShaderSurface => new SurfaceBacking(new NativeHandle(NativeHandleKind::COCOA_LAYER, 4096)),
            default => new SurfaceBacking(),
        };
    }

    protected function applyListening(array $events): void { $this->listened[] = $events; }
    protected function applyCursors(array $cursors): void { $this->appliedCursors[] = $cursors; }
    protected function applyTooltips(array $tooltips): void { $this->appliedTooltips[] = $tooltips; }

    protected function applyFocusable(bool $focusable): void { $this->appliedFocusable[] = $focusable; }

    protected function applyFocus(bool $focus): bool
    {
        $this->focusAsked[] = $focus;

        if ($this->givesFocus) {
            $this->focusChanged($focus);
        }

        return $this->givesFocus;
    }

    public function simulateFocus(bool $focused): void { $this->focusChanged($focused); }
    public function simulateKeyPress(Key $key, Modifiers $modifiers = new Modifiers(), ?bool $repeat = null): bool { return $this->keyPressed($key, $modifiers, $repeat); }
    public function simulateKeyRelease(Key $key, Modifiers $modifiers = new Modifiers()): bool { return $this->keyReleased($key, $modifiers); }
    public function simulateText(string $text): bool { return $this->textCommitted($text); }
    public function simulateCommand(TextCommand $command, ?TextMotion $motion = null): bool { return $this->textCommanded($command, $motion); }

    public function simulatePress(PointerButton $button, float $x, float $y, int $clicks, Modifiers $modifiers): bool { return $this->pointerPressed($button, $x, $y, $clicks, $modifiers); }
    public function simulateRelease(PointerButton $button, float $x, float $y, Modifiers $modifiers): bool { return $this->pointerReleased($button, $x, $y, $modifiers); }
    public function simulateMove(float $x, float $y, Modifiers $modifiers): bool { return $this->pointerMoved($x, $y, $modifiers); }
    public function simulateEnter(float $x, float $y, Modifiers $modifiers): bool { return $this->pointerEntered($x, $y, $modifiers); }
    public function simulateLeave(float $x, float $y, Modifiers $modifiers): bool { return $this->pointerLeft($x, $y, $modifiers); }
    public function simulateScroll(float $dx, float $dy, bool $precise, float $x, float $y, Modifiers $modifiers): bool { return $this->pointerScrolled($dx, $dy, $precise, $x, $y, $modifiers); }

    /** Puts the widget in a window at a size in pixels, as a layout pass would. */
    public function layOut(int $width, int $height): static
    {
        $this->inWindow = true;
        $this->width = $width;
        $this->height = $height;

        return $this;
    }
}
