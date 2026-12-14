<?php

namespace Surface\Toolkits;

use Closure;
use Surface\Contracts\Toolkits\Dialogs\Alert;
use Surface\Contracts\Toolkits\Dialogs\SaveRequest;
use Surface\Contracts\Toolkits\ToolkitLibrary;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Contracts\Toolkits\UI\TKColumn;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;
use Surface\Contracts\Toolkits\UI\Transition;
use Surface\Contracts\Windowing\MixedFunctionWindow;

abstract class ToolkitAPI implements ToolkitLibrary
{
    abstract public function mountRootContent(MixedFunctionWindow $window, TKColumn $content): void;

    abstract public function unmountRootContent(MixedFunctionWindow $window, TKColumn $content): void;

    abstract public function applyStyle(TKPrimitive $primitive, Style $style, Style $before): void;

    abstract public function beginTransition(TKPrimitive $primitive, Transition $transition, bool $appearing): void;

    abstract public function endTransition(TKPrimitive $primitive, bool $appeared): void;

    public function watchClicks(TKPrimitiveGroup $group, bool $watching): void {}

    public function openLink(string $url): bool
    {
        return false;
    }

    public function showSaveDialog(MixedFunctionWindow $window, SaveRequest $request, Closure $answered): void
    {
        $answered(null);
    }

    public function showAlertDialog(MixedFunctionWindow $window, Alert $alert, Closure $answered): void
    {
        $answered($alert->cancel >= 0 ? $alert->cancel : $alert->default);
    }

    public function showAboutPanel(MixedFunctionWindow $window, string $name, string $version): void {}
}
