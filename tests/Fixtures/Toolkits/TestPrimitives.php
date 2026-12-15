<?php

namespace Venusian\Topside\Tests\Fixtures\Toolkits;

use DateTimeImmutable;
use Surface\Toolkits\UI\TKColumn;
use Surface\Toolkits\UI\TKRow;
use Surface\Toolkits\UI\TKFlow;
use Surface\Toolkits\UI\TKGrid;
use Surface\Toolkits\UI\TKFixed;
use Surface\Toolkits\UI\TKOverlay;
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
    public function simulateScroll(int $x, int $y, int $width, int $height): void { $this->scrolled($x, $y, $width, $height); }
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
    protected function applyVisible(bool $visible): void { $this->node->visible = $visible; }
    protected function applyEnabled(bool $enabled): void { $this->node->enabled = $enabled; }
    protected function destroyNative(): void { $this->node->destroyed = true; }
    public function simulateChange(string $value): void { $this->changed($value); }
    public function simulateSubmit(string $value): void { $this->submitted($value); }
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

class TestDropdown extends TKDropdown
{
    public object $node;
    public function native(): object { return $this->node; }
    protected function bootstrapNative(): void { $this->node = (object) ['kind' => 'dropdown']; }
    protected function applyOptions(array $options): void { $this->node->options = $options; }
    protected function applySelected(int $index): void { $this->node->selected = $index; }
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
 * named graphics API but 'test'. It keeps the pixels its library is asked to show.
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

    /** Puts the widget in a window at a size in pixels, as a layout pass would. */
    public function layOut(int $width, int $height): static
    {
        $this->inWindow = true;
        $this->width = $width;
        $this->height = $height;

        return $this;
    }
}
