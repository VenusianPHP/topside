<?php

namespace Venusian\Topside\Tests\Fixtures\Toolkits;

use Surface\Toolkits\ToolkitAPI;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Contracts\Toolkits\UI\TKColumn;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;
use Surface\Contracts\Toolkits\UI\Transition;
use Surface\Contracts\Windowing\MixedFunctionWindow;

class TestToolkitAPI extends ToolkitAPI
{
    /** @var array<string, TKColumn> */
    public array $mounted = [];

    /** @var list<array{primitive: TKPrimitive, style: Style, before: Style}> */
    public array $appliedStyles = [];

    /** @var list<array{primitive: TKPrimitive, transition: Transition, appearing: bool}> */
    public array $begunTransitions = [];

    /** @var list<array{primitive: TKPrimitive, appeared: bool}> */
    public array $endedTransitions = [];

    /** @var array<string, bool> */
    public array $watchedClicks = [];

    /** @var list<string> */
    public array $openedLinks = [];

    /** @var list<array{window: string, request: \Surface\Contracts\Toolkits\Dialogs\SaveRequest}> */
    public array $saveRequests = [];

    /** @var list<array{window: string, alert: \Surface\Contracts\Toolkits\Dialogs\Alert}> */
    public array $alertRequests = [];

    /** @var list<array{window: string, name: string, version: string}> */
    public array $aboutPanels = [];

    public ?string $nextSaveAnswer = '/tmp/saved.txt';

    public int $nextAlertAnswer = 0;

    public function mountRootContent(MixedFunctionWindow $window, TKColumn $content): void
    {
        $this->mounted[$window->name()] = $content;
    }

    public function unmountRootContent(MixedFunctionWindow $window, TKColumn $content): void
    {
        unset($this->mounted[$window->name()]);
    }

    public function applyStyle(TKPrimitive $primitive, Style $style, Style $before): void
    {
        $this->appliedStyles[] = [
            'primitive' => $primitive,
            'style' => $style,
            'before' => $before,
        ];
    }

    public function beginTransition(TKPrimitive $primitive, Transition $transition, bool $appearing): void
    {
        $this->begunTransitions[] = [
            'primitive' => $primitive,
            'transition' => $transition,
            'appearing' => $appearing,
        ];
    }

    public function endTransition(TKPrimitive $primitive, bool $appeared): void
    {
        $this->endedTransitions[] = [
            'primitive' => $primitive,
            'appeared' => $appeared,
        ];
    }

    public function watchClicks(TKPrimitiveGroup $group, bool $watching): void
    {
        $this->watchedClicks[$group->path()] = $watching;
    }

    public function openLink(string $url): bool
    {
        $this->openedLinks[] = $url;

        return true;
    }

    public function showSaveDialog(MixedFunctionWindow $window, \Surface\Contracts\Toolkits\Dialogs\SaveRequest $request, \Closure $answered): void
    {
        $this->saveRequests[] = ['window' => $window->name(), 'request' => $request];
        $answered($this->nextSaveAnswer);
    }

    public function showAlertDialog(MixedFunctionWindow $window, \Surface\Contracts\Toolkits\Dialogs\Alert $alert, \Closure $answered): void
    {
        $this->alertRequests[] = ['window' => $window->name(), 'alert' => $alert];
        $answered($this->nextAlertAnswer);
    }

    public function showAboutPanel(MixedFunctionWindow $window, string $name, string $version): void
    {
        $this->aboutPanels[] = ['window' => $window->name(), 'name' => $name, 'version' => $version];
    }
}
