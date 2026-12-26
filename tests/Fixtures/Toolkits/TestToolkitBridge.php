<?php

namespace Venusian\Topside\Tests\Fixtures\Toolkits;

use Surface\Toolkits\ToolkitLibraryConnectionBridge;
use Surface\Contracts\Toolkits\Menus\NativeMenuBar;
use Surface\Contracts\Toolkits\UI\TKColumn;
use Surface\Contracts\Toolkits\UI\TKRow;
use Surface\Contracts\Toolkits\UI\TKFlow;
use Surface\Contracts\Toolkits\UI\TKGrid;
use Surface\Contracts\Toolkits\UI\TKFixed;
use Surface\Contracts\Toolkits\UI\TKOverlay;
use Surface\Contracts\Toolkits\UI\TKScrollBar;
use Surface\Contracts\Toolkits\UI\TKScrollView;
use Surface\Contracts\Toolkits\UI\TKSplitView;
use Surface\Contracts\Toolkits\UI\TKTabView;
use Surface\Contracts\Toolkits\UI\TKLabel;
use Surface\Contracts\Toolkits\UI\TKButton;
use Surface\Contracts\Toolkits\UI\TKLink;
use Surface\Contracts\Toolkits\UI\TKTextInput;
use Surface\Contracts\Toolkits\UI\TKTextArea;
use Surface\Contracts\Toolkits\UI\TKCheckbox;
use Surface\Contracts\Toolkits\UI\TKToggle;
use Surface\Contracts\Toolkits\UI\TKToggleButton;
use Surface\Contracts\Toolkits\UI\TKSegmentedControl;
use Surface\Contracts\Toolkits\UI\TKRadioGroup;
use Surface\Contracts\Toolkits\UI\TKDropdown;
use Surface\Contracts\Toolkits\UI\TKComboBox;
use Surface\Contracts\Toolkits\UI\TKDatepicker;
use Surface\Contracts\Toolkits\UI\TKSlider;
use Surface\Contracts\Toolkits\UI\TKProgressBar;
use Surface\Contracts\Toolkits\UI\TKSpinner;
use Surface\Contracts\Toolkits\UI\TKSeparator;
use Surface\Contracts\Toolkits\UI\TKImage;
use Surface\Contracts\Toolkits\UI\TKListView;
use Surface\Contracts\Toolkits\UI\TKCollectionView;
use Surface\Contracts\Toolkits\UI\TKTable;
use Surface\Contracts\Toolkits\UI\TKTree;
use Surface\Contracts\Toolkits\UI\TKWebView;
use Surface\Contracts\Toolkits\UI\TKSpacer;
use Surface\Contracts\Toolkits\UI\TKCanvas;
use Surface\Contracts\Windowing\MixedFunctionWindow;

class TestToolkitBridge extends ToolkitLibraryConnectionBridge
{
    public string $toolkitName = 'test';

    /** @var array<string, TestNativeMenuBar> */
    public array $menuBars = [];

    public ?TestNativeMenuBar $unfocusedMenuBar = null;

    public function toolkit(): string
    {
        return $this->toolkitName;
    }

    public function makeMenuBar(?MixedFunctionWindow $window = null): ?NativeMenuBar
    {
        if (is_null($window)) {
            return $this->unfocusedMenuBar = new TestNativeMenuBar(null);
        }

        return $this->menuBars[$window->name()] = new TestNativeMenuBar($window->name());
    }

    protected function wireAPILibrary(): void
    {
        $this->api = new TestToolkitAPI();
    }

    protected function registerPrimitives(): void
    {
        require_once __DIR__.'/TestPrimitives.php';

        $this->registerPrimitive(TKColumn::class, TestColumn::class)
            ->registerPrimitive(TKRow::class, TestRow::class)
            ->registerPrimitive(TKFlow::class, TestFlow::class)
            ->registerPrimitive(TKGrid::class, TestGrid::class)
            ->registerPrimitive(TKFixed::class, TestFixed::class)
            ->registerPrimitive(TKOverlay::class, TestOverlay::class)
            ->registerPrimitive(TKScrollView::class, TestScrollView::class)
            ->registerPrimitive(TKScrollBar::class, TestScrollBar::class)
            ->registerPrimitive(TKSplitView::class, TestSplitView::class)
            ->registerPrimitive(TKTabView::class, TestTabView::class)
            ->registerPrimitive(TKLabel::class, TestLabel::class)
            ->registerPrimitive(TKButton::class, TestButton::class)
            ->registerPrimitive(TKLink::class, TestLink::class)
            ->registerPrimitive(TKTextInput::class, TestTextInput::class)
            ->registerPrimitive(TKTextArea::class, TestTextArea::class)
            ->registerPrimitive(TKCheckbox::class, TestCheckbox::class)
            ->registerPrimitive(TKToggle::class, TestToggle::class)
            ->registerPrimitive(TKToggleButton::class, TestToggleButton::class)
            ->registerPrimitive(TKSegmentedControl::class, TestSegmentedControl::class)
            ->registerPrimitive(TKRadioGroup::class, TestRadioGroup::class)
            ->registerPrimitive(TKDropdown::class, TestDropdown::class)
            ->registerPrimitive(TKComboBox::class, TestComboBox::class)
            ->registerPrimitive(TKDatepicker::class, TestDatepicker::class)
            ->registerPrimitive(TKSlider::class, TestSlider::class)
            ->registerPrimitive(TKProgressBar::class, TestProgressBar::class)
            ->registerPrimitive(TKSpinner::class, TestSpinner::class)
            ->registerPrimitive(TKSeparator::class, TestSeparator::class)
            ->registerPrimitive(TKImage::class, TestImage::class)
            ->registerPrimitive(TKListView::class, TestListView::class)
            ->registerPrimitive(TKCollectionView::class, TestCollectionView::class)
            ->registerPrimitive(TKTable::class, TestTable::class)
            ->registerPrimitive(TKTree::class, TestTree::class)
            ->registerPrimitive(TKWebView::class, TestWebView::class)
            ->registerPrimitive(TKSpacer::class, TestSpacer::class)
            ->registerPrimitive(TKCanvas::class, TestCanvas::class);
    }
}
