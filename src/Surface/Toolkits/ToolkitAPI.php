<?php

namespace Surface\Toolkits;

use Closure;
use Surface\Toolkits\Menus\Menu;
use Surface\Contracts\Toolkits\Clipboard;
use Surface\Contracts\Toolkits\Dialogs\Alert;
use Surface\Contracts\Toolkits\Dialogs\NativeDialog;
use Surface\Contracts\Toolkits\Dialogs\OpenKind;
use Surface\Contracts\Toolkits\Dialogs\OpenRequest;
use Surface\Contracts\Toolkits\Dialogs\SaveRequest;
use Surface\Contracts\Toolkits\ToolkitLibrary;
use Surface\Contracts\Toolkits\Trash;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Contracts\Toolkits\UI\TKColumn;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;
use Surface\Contracts\Toolkits\UI\Transition;
use Surface\Contracts\Windowing\Appearance;
use Surface\Contracts\Windowing\MixedFunctionWindow;

abstract class ToolkitAPI implements ToolkitLibrary
{
    abstract public function mountRootContent(MixedFunctionWindow $window, TKColumn $content): void;

    abstract public function unmountRootContent(MixedFunctionWindow $window, TKColumn $content): void;

    abstract public function applyStyle(TKPrimitive $primitive, Style $style, Style $before): void;

    abstract public function beginTransition(TKPrimitive $primitive, Transition $transition, bool $appearing): void;

    abstract public function endTransition(TKPrimitive $primitive, bool $appeared): void;

    public function watchClicks(TKPrimitiveGroup $group, bool $watching): void {}

    /**
     * Has the library report files dragged over a primitive and dropped on it, or no longer: called as
     * the primitive starts or stops accepting them, and before one that does is destroyed. A toolkit whose
     * library takes drops overrides it, finds the innermost primitive that takesFiles() under the pointer,
     * and hands it what happens through filesEntered(), filesMoved(), filesLeft() and filesDropped().
     */
    public function watchFileDrops(TKPrimitive $primitive, bool $watching): void {}

    /**
     * Draws a window light, dark or as the system is, whatever the application's other windows are. It
     * covers the window's frame, the widgets in it, and the dialogs shown over it. A toolkit that can give
     * one window an appearance of its own overrides this and answers true.
     *
     * @return bool whether the window has it now
     */
    public function applyAppearance(MixedFunctionWindow $window, Appearance $appearance): bool
    {
        return false;
    }

    /**
     * What a window is drawn as now, LIGHT or DARK. A toolkit whose library says so overrides this, and
     * watchAppearance() with it.
     *
     * @return Appearance|null null when the toolkit cannot tell
     */
    public function shownAppearance(MixedFunctionWindow $window): ?Appearance
    {
        return null;
    }

    /**
     * Calls $changed each time what shownAppearance() answers for a window may have changed, whatever the
     * reason, until it is called with null, which it is before the window closes. The library is to be woken
     * for it if it waits for events, so that the change is heard at once.
     *
     * @param (Closure(): void)|null $changed
     */
    public function watchAppearance(MixedFunctionWindow $window, ?Closure $changed): void {}

    /**
     * Puts a window in front of the application's others, with the keyboard.
     *
     * @return bool whether the toolkit can
     */
    public function bringForward(MixedFunctionWindow $window): bool
    {
        return false;
    }

    public function openLink(string $url): bool
    {
        return false;
    }

    /**
     * The library's clipboard, or null for a toolkit that has none. Handing it over reads nothing from it.
     */
    public function clipboard(): ?Clipboard
    {
        return null;
    }

    /**
     * The system's trash as the library reaches it, or null for a toolkit that has none.
     */
    public function trash(): ?Trash
    {
        return null;
    }

    /**
     * How the system's region settings write some fields of a date, or null for a toolkit that does not say.
     */
    public function datePattern(string $fields): ?string
    {
        return null;
    }

    public function showSaveDialog(MixedFunctionWindow $window, SaveRequest $request, Closure $answered): void
    {
        $answered(null);
    }

    /**
     * Whether the toolkit's open dialog can ask for what the request does. One file is what every toolkit's
     * can. One whose library can also ask for folders, or for several, overrides this.
     */
    public function canOpen(OpenRequest $request): bool
    {
        return $request->choose === OpenKind::FILES && !$request->several;
    }

    /**
     * Shows the open dialog for a request the toolkit canOpen(). A toolkit with no open dialog answers as if
     * it were cancelled.
     *
     * @param Closure(string|list<string>|null): void $answered called once: with the path picked, with all of
     *                                                          them when there can be several, or with null
     */
    public function showOpenDialog(MixedFunctionWindow $window, OpenRequest $request, Closure $answered): void
    {
        $answered(null);
    }

    public function showAlertDialog(MixedFunctionWindow $window, Alert $alert, Closure $answered): void
    {
        $answered($alert->cancel >= 0 ? $alert->cancel : $alert->default);
    }

    /**
     * Makes the library's dialog around a column a view is mounted in next, over a window. It is not on
     * screen until it is told to show(). While it is open, the dialogs above are shown over it.
     *
     * @return NativeDialog|null null for a toolkit that has none that holds a view
     */
    public function makeDialog(MixedFunctionWindow $window, TKColumn $content): ?NativeDialog
    {
        return null;
    }

    /**
     * Opens a menu with its upper-left corner at a point of a primitive, in points from the primitive's own.
     * A toolkit that has context menus overrides this and answers true. It then calls $answered once, when
     * the menu has closed: with the id of the item chosen, and a Choice's option, or with null.
     *
     * One menu is open at a time. This may be called while the one before is still closing, after
     * closeContextMenu(). A shortcut is shown beside its item, and does nothing while the menu is closed.
     *
     * @param Closure(?string, ?string): void $answered
     * @return bool false when the toolkit has no context menu, and then $answered is not called
     */
    public function showContextMenu(TKPrimitive $on, Menu $menu, float $x, float $y, Closure $answered): bool
    {
        return false;
    }

    /**
     * Closes the menu showContextMenu() opened, or keeps it from opening if it has not yet. What it answers
     * from here on is not heard.
     */
    public function closeContextMenu(): void {}

    public function showAboutPanel(MixedFunctionWindow $window, string $name, string $version): void {}
}
