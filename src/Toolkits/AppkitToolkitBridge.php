<?php

namespace Jovian\UIToolkits\Appkit\Toolkits;

use Surface\Toolkits\ToolkitLibraryConnectionBridge;
use Surface\Contracts\Toolkits\Menus\NativeMenuBar;
use Surface\Contracts\Toolkits\UI\TKRow;
use Surface\Contracts\Toolkits\UI\TKFlow;
use Surface\Contracts\Toolkits\UI\TKGrid;
use Surface\Contracts\Toolkits\UI\TKLink;
use Surface\Contracts\Toolkits\UI\TKTree;
use Surface\Contracts\Toolkits\UI\TKFixed;
use Surface\Contracts\Toolkits\UI\TKImage;
use Surface\Contracts\Toolkits\UI\TKAudio;
use Surface\Contracts\Toolkits\UI\TKVideo;
use Surface\Contracts\Toolkits\UI\TKLabel;
use Surface\Contracts\Toolkits\UI\TKTable;
use Surface\Contracts\Toolkits\UI\TKSpacer;
use Surface\Contracts\Toolkits\UI\TKButton;
use Surface\Contracts\Toolkits\UI\TKCanvas;
use Surface\Contracts\Toolkits\UI\TKColumn;
use Surface\Contracts\Toolkits\UI\TKSlider;
use Surface\Contracts\Toolkits\UI\TKToggle;
use Surface\Contracts\Toolkits\UI\TKOverlay;
use Surface\Contracts\Toolkits\UI\TKSpinner;
use Surface\Contracts\Toolkits\UI\TKTabView;
use Surface\Contracts\Toolkits\UI\TKWebView;
use Surface\Contracts\Toolkits\UI\TKCheckbox;
use Surface\Contracts\Toolkits\UI\TKComboBox;
use Surface\Contracts\Toolkits\UI\TKDropdown;
use Surface\Contracts\Toolkits\UI\TKListView;
use Surface\Contracts\Toolkits\UI\TKTextArea;
use Surface\Contracts\Toolkits\UI\TKSeparator;
use Surface\Contracts\Toolkits\UI\TKSplitView;
use Surface\Contracts\Toolkits\UI\TKTextInput;
use Surface\Contracts\Toolkits\UI\TKDatepicker;
use Surface\Contracts\Toolkits\UI\TKScrollBar;
use Surface\Contracts\Toolkits\UI\TKRadioGroup;
use Surface\Contracts\Toolkits\UI\TKScrollView;
use Surface\Contracts\Toolkits\UI\TKProgressBar;
use Surface\Contracts\Toolkits\UI\TKToggleButton;
use Surface\Contracts\Toolkits\UI\TKCollectionView;
use Surface\Contracts\Toolkits\UI\TKSegmentedControl;
use Surface\Contracts\Windowing\MixedFunctionWindow;
use Jovian\UIToolkits\Appkit\Menus\AppkitMenuBar;
use Jovian\UIToolkits\Appkit\UI\AppkitRow;
use Jovian\UIToolkits\Appkit\UI\AppkitFlow;
use Jovian\UIToolkits\Appkit\UI\AppkitGrid;
use Jovian\UIToolkits\Appkit\UI\AppkitLink;
use Jovian\UIToolkits\Appkit\UI\AppkitTree;
use Jovian\UIToolkits\Appkit\UI\AppkitFixed;
use Jovian\UIToolkits\Appkit\UI\AppkitImage;
use Jovian\UIToolkits\Appkit\UI\AppkitAudio;
use Jovian\UIToolkits\Appkit\UI\AppkitVideo;
use Jovian\UIToolkits\Appkit\UI\AppkitLabel;
use Jovian\UIToolkits\Appkit\UI\AppkitTable;
use Jovian\UIToolkits\Appkit\UI\AppkitSpacer;
use Jovian\UIToolkits\Appkit\UI\AppkitButton;
use Jovian\UIToolkits\Appkit\UI\AppkitCanvas;
use Jovian\UIToolkits\Appkit\UI\AppkitColumn;
use Jovian\UIToolkits\Appkit\UI\AppkitSlider;
use Jovian\UIToolkits\Appkit\UI\AppkitToggle;
use Jovian\UIToolkits\Appkit\UI\AppkitOverlay;
use Jovian\UIToolkits\Appkit\UI\AppkitSpinner;
use Jovian\UIToolkits\Appkit\UI\AppkitTabView;
use Jovian\UIToolkits\Appkit\UI\AppkitWebView;
use Jovian\UIToolkits\Appkit\UI\AppkitCheckbox;
use Jovian\UIToolkits\Appkit\UI\AppkitComboBox;
use Jovian\UIToolkits\Appkit\UI\AppkitDropdown;
use Jovian\UIToolkits\Appkit\UI\AppkitListView;
use Jovian\UIToolkits\Appkit\UI\AppkitTextArea;
use Jovian\UIToolkits\Appkit\UI\AppkitSeparator;
use Jovian\UIToolkits\Appkit\UI\AppkitSplitView;
use Jovian\UIToolkits\Appkit\UI\AppkitTextInput;
use Jovian\UIToolkits\Appkit\UI\AppkitDatepicker;
use Jovian\UIToolkits\Appkit\UI\AppkitScrollBar;
use Jovian\UIToolkits\Appkit\UI\AppkitRadioGroup;
use Jovian\UIToolkits\Appkit\UI\AppkitScrollView;
use Jovian\UIToolkits\Appkit\UI\AppkitProgressBar;
use Jovian\UIToolkits\Appkit\UI\AppkitToggleButton;
use Jovian\UIToolkits\Appkit\UI\AppkitCollectionView;
use Jovian\UIToolkits\Appkit\UI\AppkitSegmentedControl;

class AppkitToolkitBridge extends ToolkitLibraryConnectionBridge
{
    public function toolkit(): string
    {
        return 'appkit';
    }

    public function makeMenuBar(?MixedFunctionWindow $window = null): ?NativeMenuBar
    {
        return new AppkitMenuBar();
    }

    protected function wireAPILibrary(): void
    {
        $this->api = new AppkitToolkitAPI();
    }

    protected function registerPrimitives(): void
    {
        $this->registerPrimitive(TKColumn::class, AppkitColumn::class)
            ->registerPrimitive(TKRow::class, AppkitRow::class)
            ->registerPrimitive(TKLabel::class, AppkitLabel::class)
            ->registerPrimitive(TKButton::class, AppkitButton::class)
            ->registerPrimitive(TKTextInput::class, AppkitTextInput::class)
            ->registerPrimitive(TKTextArea::class, AppkitTextArea::class)
            ->registerPrimitive(TKCheckbox::class, AppkitCheckbox::class)
            ->registerPrimitive(TKToggle::class, AppkitToggle::class)
            ->registerPrimitive(TKToggleButton::class, AppkitToggleButton::class)
            ->registerPrimitive(TKSegmentedControl::class, AppkitSegmentedControl::class)
            ->registerPrimitive(TKRadioGroup::class, AppkitRadioGroup::class)
            ->registerPrimitive(TKDropdown::class, AppkitDropdown::class)
            ->registerPrimitive(TKComboBox::class, AppkitComboBox::class)
            ->registerPrimitive(TKDatepicker::class, AppkitDatepicker::class)
            ->registerPrimitive(TKSlider::class, AppkitSlider::class)
            ->registerPrimitive(TKProgressBar::class, AppkitProgressBar::class)
            ->registerPrimitive(TKSpinner::class, AppkitSpinner::class)
            ->registerPrimitive(TKSeparator::class, AppkitSeparator::class)
            ->registerPrimitive(TKLink::class, AppkitLink::class)
            ->registerPrimitive(TKImage::class, AppkitImage::class)
            ->registerPrimitive(TKScrollView::class, AppkitScrollView::class)
            ->registerPrimitive(TKScrollBar::class, AppkitScrollBar::class)
            ->registerPrimitive(TKSplitView::class, AppkitSplitView::class)
            ->registerPrimitive(TKTabView::class, AppkitTabView::class)
            ->registerPrimitive(TKGrid::class, AppkitGrid::class)
            ->registerPrimitive(TKFlow::class, AppkitFlow::class)
            ->registerPrimitive(TKFixed::class, AppkitFixed::class)
            ->registerPrimitive(TKOverlay::class, AppkitOverlay::class)
            ->registerPrimitive(TKListView::class, AppkitListView::class)
            ->registerPrimitive(TKCollectionView::class, AppkitCollectionView::class)
            ->registerPrimitive(TKTable::class, AppkitTable::class)
            ->registerPrimitive(TKTree::class, AppkitTree::class)
            ->registerPrimitive(TKWebView::class, AppkitWebView::class)
            ->registerPrimitive(TKVideo::class, AppkitVideo::class)
            ->registerPrimitive(TKAudio::class, AppkitAudio::class)
            ->registerPrimitive(TKSpacer::class, AppkitSpacer::class)
            ->registerPrimitive(TKCanvas::class, AppkitCanvas::class);
    }
}
