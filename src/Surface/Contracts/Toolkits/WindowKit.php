<?php

namespace Surface\Contracts\Toolkits;

use Closure;
use Surface\Contracts\Toolkits\Dialogs\Alert;
use Surface\Contracts\Toolkits\Dialogs\OpenRequest;
use Surface\Contracts\Toolkits\Dialogs\SaveRequest;
use Surface\Contracts\Toolkits\Menus\MenuDefinition;
use Surface\Contracts\Toolkits\Menus\MenuNode;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Windowing\Appearance;
use Surface\Contracts\Windowing\MixedFunctionWindow;

interface WindowKit
{
    public function name(): string;

    public function window(): MixedFunctionWindow;

    public function bridge(): ToolkitBridge;

    public function api(): ToolkitLibrary;

    public function mailbox(): Mailbox;

    public function attached(): bool;

    public function menu(): ?MenuDefinition;

    public function gainedFocus(): void;

    public function lostFocus(): void;

    public function mountContent(mixed $content): static;

    public function unmountContent(): static;

    public function content(): mixed;

    public function post(object $mail): void;

    public function postLatest(string $key, object $mail): void;

    public function onSettle(Closure $callback): void;

    /**
     * Removes a callback registered with onSettle(), for a primitive that is removed while its window
     * stays open.
     */
    public function forgetSettle(Closure $callback): void;

    /**
     * Registers a callback that runs each time the window loses the keyboard, before the mail that says so.
     *
     * @param Closure(): void $callback
     */
    public function onFocusLost(Closure $callback): void;

    /**
     * Removes a callback registered with onFocusLost(), for a primitive that is removed while its window
     * stays open.
     */
    public function forgetFocusLost(Closure $callback): void;

    public function settle(): void;

    public function setTitle(string $title): static;

    /**
     * The appearance the window has: SYSTEM until it is given another.
     */
    public function appearance(): Appearance;

    /**
     * Draws the window light, dark, or as the system is, at any time while it is open. A toolkit that cannot
     * do it for one window leaves it as it is, and says so in the log once.
     */
    public function setAppearance(Appearance $appearance): static;

    /**
     * What the window is drawn as at this moment, LIGHT or DARK: for a window that is as the system is, what
     * the system is. A toolkit that cannot tell answers with what the window was given, and LIGHT for
     * SYSTEM. WindowAppearanceChanged is posted when it changes.
     */
    public function shownAppearance(): Appearance;

    /**
     * Puts the window in front of the application's others and gives it the keyboard, out of the Dock or the
     * taskbar if it was put away there. A toolkit that cannot leaves it where it is, and says so in the log
     * once.
     */
    public function bringForward(): static;

    public function confirmClose(bool $confirm = true): static;

    public function browse(string $url): bool;

    public function saveFile(SaveRequest $request, Closure $answered): void;

    /**
     * Asks the user to pick a file to open, or the files, folders or either the request asks for. A toolkit
     * whose dialog cannot ask for them opens none, and answers as if it were cancelled.
     *
     * @param Closure(\Surface\Contracts\Toolkits\Mail\Windows\OpenAnswered): void $answered
     */
    public function openFile(OpenRequest $request, Closure $answered): void;

    /**
     * The person's clipboard, the same one for every window. A toolkit with none copies nothing and reads
     * nothing, and says so in the log once.
     */
    public function clipboard(): Clipboard;

    /**
     * The system's trash, the same one from every window. A toolkit with none moves nothing there, and
     * says so in the log once.
     */
    public function trash(): Trash;

    /**
     * How the person has dates and times written: the pattern for some fields, in the order and with the
     * 12- or 24-hour clock of the system's region settings. A toolkit that does not say answers null.
     *
     * @param string $fields in the letters of a Unicode date pattern, in any order, with j for the hour: yMMMdjm
     */
    public function datePattern(string $fields): ?string;

    public function alert(Alert $alert, Closure $answered): void;

    /**
     * Presents a view as a dialog over the window, which takes no input until the dialog is answered. The
     * dialog closes, unanswered, when the window's own view is replaced or the window closes. One is open at
     * a time: a second, and any on a toolkit that has none, is logged and answered as cancelled.
     *
     * @param string|object $view a view's class, its Sharp name, or the view itself
     * @param array<string, mixed> $props
     * @param (Closure(\Surface\Contracts\Toolkits\Mail\Windows\DialogAnswered): void)|null $answered called once, with the dialog closed
     * @param object|null $navigator the navigation the dialog's view is given
     */
    public function presentDialog(string|object $view, array $props = [], ?Closure $answered = null, ?object $navigator = null): void;

    /**
     * Opens a menu at a point of a primitive of this window, in points from its upper-left corner. The item
     * chosen posts the mail it posts in a menu bar. The menu closes, unanswered, when the primitive is
     * removed, and is answered with nothing chosen when another is opened.
     *
     * @param (Closure(\Surface\Contracts\Toolkits\Mail\Menus\ContextMenuClosed): void)|null $answered called once the menu has closed
     */
    public function contextMenu(TKPrimitive $on, MenuNode $menu, float $x, float $y, ?Closure $answered = null): void;
}
