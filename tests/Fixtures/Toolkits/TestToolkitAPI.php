<?php

namespace Venusian\Topside\Tests\Fixtures\Toolkits;

use Surface\Toolkits\ToolkitAPI;
use Surface\Toolkits\Menus\Menu;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Contracts\Toolkits\UI\TKColumn;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;
use Surface\Contracts\Toolkits\UI\Transition;
use Surface\Contracts\Windowing\Appearance;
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

    /** @var list<array{0: string, 1: bool}> each primitive's path, and whether files dropped on it are watched for */
    public array $watchedFileDrops = [];

    /** @var (\Closure(TKPrimitive): mixed)|null asked at each change of what is watched, while it is being made */
    public ?\Closure $onWatchFileDrops = null;

    /** @var list<mixed> what it answered */
    public array $heardFileDrops = [];

    /** @var list<string> */
    public array $openedLinks = [];

    /** @var list<array{window: string, request: \Surface\Contracts\Toolkits\Dialogs\SaveRequest}> */
    public array $saveRequests = [];

    /** @var list<array{window: string, alert: \Surface\Contracts\Toolkits\Dialogs\Alert}> */
    public array $alertRequests = [];

    /** @var list<array{window: string, name: string, version: string}> */
    public array $aboutPanels = [];

    public ?string $nextSaveAnswer = '/tmp/saved.txt';

    /** @var list<array{window: string, request: \Surface\Contracts\Toolkits\Dialogs\OpenRequest}> */
    public array $openRequests = [];

    /** @var string|list<string>|null */
    public string|array|null $nextOpenAnswer = '/tmp/opened.txt';

    /** Whether its open dialog asks for folders and for several, or for one file as every toolkit's does. */
    public bool $opensFolders = true;

    /** What it hands over as the library's clipboard; null for a toolkit that has none. */
    public ?TestClipboard $clipboard = null;

    /** What it hands over as the system's trash; null for a toolkit that has none. */
    public ?TestTrash $trash = null;

    /** @var array<string, string> How the system is said to write some fields of a date. */
    public array $datePatterns = [];

    public int $nextAlertAnswer = 0;

    public bool $hasContextMenus = true;

    /** @var list<array{on: TKPrimitive, menu: Menu, x: float, y: float, answered: \Closure}> each menu it was told to open */
    public array $contextMenus = [];

    public int $closedContextMenus = 0;

    public bool $hasDialogs = true;

    /** @var list<TestNativeDialog> each dialog it made */
    public array $dialogs = [];

    /** Whether it gives one window an appearance of its own. */
    public bool $hasAppearances = true;

    /** @var list<array{0: string, 1: Appearance}> each window it was told to draw so, by name */
    public array $appearances = [];

    public function applyAppearance(MixedFunctionWindow $window, Appearance $appearance): bool
    {
        $this->appearances[] = [$window->name(), $appearance];

        return $this->hasAppearances;
    }

    /** What the system is, for a window that follows it; null for a toolkit that cannot tell what is shown. */
    public ?Appearance $system = null;

    /** @var array<string, \Closure(): void> what is called when a window may be drawn as something else, by its name */
    public array $appearanceWatches = [];

    /** Whether it can put a window in front. */
    public bool $bringsForward = true;

    /** @var list<string> each window it was told to put in front */
    public array $broughtForward = [];

    public function shownAppearance(MixedFunctionWindow $window): ?Appearance
    {
        $given = array_find(array_reverse($this->appearances), fn (array $asked): bool => $asked[0] === $window->name())[1] ?? Appearance::SYSTEM;

        return is_null($this->system) || $given === Appearance::SYSTEM ? $this->system : $given;
    }

    public function watchAppearance(MixedFunctionWindow $window, ?\Closure $changed): void
    {
        unset($this->appearanceWatches[$window->name()]);

        if (!is_null($changed)) {
            $this->appearanceWatches[$window->name()] = $changed;
        }
    }

    /** The person sets the system light or dark. */
    public function setSystem(Appearance $system): void
    {
        $this->system = $system;

        foreach ($this->appearanceWatches as $changed) {
            $changed();
        }
    }

    public function bringForward(MixedFunctionWindow $window): bool
    {
        $this->broughtForward[] = $window->name();

        return $this->bringsForward;
    }

    public function makeDialog(MixedFunctionWindow $window, TKColumn $content): ?TestNativeDialog
    {
        return $this->hasDialogs ? $this->dialogs[] = new TestNativeDialog($window->name(), $content) : null;
    }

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

    public function watchFileDrops(TKPrimitive $primitive, bool $watching): void
    {
        $this->watchedFileDrops[] = [$primitive->path(), $watching];

        if ($this->onWatchFileDrops) {
            $this->heardFileDrops[] = ($this->onWatchFileDrops)($primitive);
        }
    }

    public function openLink(string $url): bool
    {
        $this->openedLinks[] = $url;

        return true;
    }

    public function clipboard(): ?TestClipboard
    {
        return $this->clipboard;
    }

    public function datePattern(string $fields): ?string
    {
        return $this->datePatterns[$fields] ?? null;
    }

    public function trash(): ?TestTrash
    {
        return $this->trash;
    }

    public function canOpen(\Surface\Contracts\Toolkits\Dialogs\OpenRequest $request): bool
    {
        return $this->opensFolders || parent::canOpen($request);
    }

    public function showOpenDialog(MixedFunctionWindow $window, \Surface\Contracts\Toolkits\Dialogs\OpenRequest $request, \Closure $answered): void
    {
        $this->openRequests[] = ['window' => $window->name(), 'request' => $request];
        $answered($this->nextOpenAnswer);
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

    public function showContextMenu(TKPrimitive $on, Menu $menu, float $x, float $y, \Closure $answered): bool
    {
        if ($this->hasContextMenus) {
            $this->contextMenus[] = ['on' => $on, 'menu' => $menu, 'x' => $x, 'y' => $y, 'answered' => $answered];
        }

        return $this->hasContextMenus;
    }

    public function closeContextMenu(): void
    {
        $this->closedContextMenus++;
    }

    /** The last menu closes, as a library says it did: with the item chosen, or nothing. */
    public function answerContextMenu(?string $id, ?string $option = null): void
    {
        ($this->contextMenus[array_key_last($this->contextMenus)]['answered'])($id, $option);
    }

    public function showAboutPanel(MixedFunctionWindow $window, string $name, string $version): void
    {
        $this->aboutPanels[] = ['window' => $window->name(), 'name' => $name, 'version' => $version];
    }
}
