<?php

namespace Surface\Toolkits;

use Closure;
use Voyager\Contracts\Core\FrameworkCore;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\Menus\MenuBar;
use Surface\Toolkits\Menus\ContextMenu;
use Surface\Toolkits\Dialogs\Dialog;
use Surface\Toolkits\Views\ViewFinder;
use Surface\Contracts\Toolkits\Menus\MenuNode;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\Exceptions\MenuException;
use Surface\Contracts\Toolkits\Clipboard;
use Surface\Contracts\Toolkits\Trash;
use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\Dialogs\Alert;
use Surface\Contracts\Toolkits\Dialogs\OpenRequest;
use Surface\Contracts\Toolkits\Dialogs\SaveRequest;
use Surface\Contracts\Toolkits\UI\Insets;
use Surface\Contracts\Toolkits\UI\TKColumn;
use Surface\Contracts\Toolkits\Exceptions\ToolkitException;
use Surface\Contracts\Toolkits\Mail\WindowClosed;
use Surface\Contracts\Toolkits\Mail\Windows\AlertAnswered;
use Surface\Contracts\Toolkits\Mail\Windows\DialogAnswered;
use Surface\Contracts\Toolkits\Mail\Windows\OpenAnswered;
use Surface\Contracts\Toolkits\Mail\Windows\SaveAnswered;
use Surface\Contracts\Toolkits\Mail\Windows\WindowAppearanceChanged;
use Surface\Contracts\Toolkits\Mail\Windows\WindowCloseRequested;
use Surface\Contracts\Toolkits\Mail\Windows\WindowFocused;
use Surface\Contracts\Toolkits\Mail\Windows\WindowFocusLost;
use Surface\Contracts\Toolkits\Mail\Windows\WindowMoved;
use Surface\Contracts\Toolkits\Mail\Windows\WindowModeChanged;
use Surface\Contracts\Windowing\WindowMode;
use Surface\Contracts\Windowing\ChangesWindowMode;
use Surface\Contracts\Toolkits\Mail\Windows\WindowResized;
use Surface\Contracts\Windowing\Appearance;
use Surface\Contracts\Windowing\MixedFunctionWindow;
use Surface\Contracts\Windowing\WindowPlace;
use Surface\Windowing\WindowingLibraryConnectionBridge;
use Surface\Windowing\Window;

/**
 * Per-window host created once per HYBRID MixedFunctionWindow.
 *
 * Owns the window's toolkit lifecycle hooks (beforeClose / afterCommit),
 * menu bar mapping, mail delivery, and root content container slot.
 */
class Kit implements WindowKit
{
    protected mixed $content = null;

    protected ?Dialog $dialog = null;

    protected bool $attached = true;

    protected bool $confirmClose = false;

    /** What the toolkit last gave the window; a window opens as the system is. */
    protected Appearance $appearance = Appearance::SYSTEM;

    /** What the window was last known to be drawn as; null until it is followed. */
    protected ?Appearance $shown = null;

    /** @var list<Closure> */
    protected array $settleCallbacks = [];

    /** @var list<Closure(): void> */
    protected array $focusLostCallbacks = [];

    /** @var array<string, array{primitive: \Surface\Toolkits\UI\TKPrimitive, deadline: int, appeared: bool}> */
    protected array $pendingTransitions = [];

    protected Closure $commitHook;

    public function __construct(
        protected MixedFunctionWindow $window,
        protected ToolkitLibraryConnectionBridge $bridge,
        protected ToolkitMailbox $mailbox,
        protected FrameworkCore $app,
    ) {
        $this->commitHook = fn() => $this->settle();
        $this->window->bridge()->afterCommit($this->commitHook);
        $this->window->beforeClose(fn() => $this->detach());
        $this->window->onFocusChanged(function (bool $focused): void {
            if (!$this->attached) {
                return;
            }
            $focused ? $this->gainedFocus() : $this->lostFocus();
            $this->post($focused ? new WindowFocused($this->name()) : new WindowFocusLost($this->name()));
        });
        $this->window->onResized(function (int $width, int $height): void {
            if ($this->attached) {
                $this->postLatest("window.resized.{$this->name()}", new WindowResized($this->name(), $width, $height));
            }
        });
        $this->window->onMoved(function (WindowPlace $place): void {
            if ($this->attached) {
                $this->postLatest("window.moved.{$this->name()}", new WindowMoved($this->name(), $place->x, $place->y));
            }
        });

        if ($this->window instanceof ChangesWindowMode) {
            $this->window->onModeChanged(function (WindowMode $mode): void {
                if ($this->attached) {
                    $this->post(new WindowModeChanged($this->name(), $mode));
                }
            });
        }
        $this->window->onCloseRequested(function (): void {
            if (!$this->attached) {
                return;
            }
            $this->post(new WindowCloseRequested($this->name()));
            if (!$this->confirmClose) {
                // A window a painter draws on closes once the painter has let its surface go; any other, at once.
                ($this->window instanceof Window) ? $this->window->closeWhenLeft() : $this->window->close();
            }
        });
        $this->bridge->menuCoordinator()->attach($this);
    }

    public function name(): string
    {
        return $this->window->name();
    }

    public function window(): MixedFunctionWindow
    {
        return $this->window;
    }

    public function bridge(): ToolkitLibraryConnectionBridge
    {
        return $this->bridge;
    }

    public function api(): ToolkitAPI
    {
        return $this->bridge->api();
    }

    public function mailbox(): ToolkitMailbox
    {
        return $this->mailbox;
    }

    public function attached(): bool
    {
        return $this->attached;
    }

    public function setMenu(string|MenuBar $menu): static
    {
        if (!$this->attached) {
            $this->bridge->logFailure("Kit for window [{$this->name()}] did not set menu: it is detached.");

            return $this;
        }

        $this->bridge->menuCoordinator()->setMenu($this, $menu);

        return $this;
    }

    public function menu(): ?MenuBar
    {
        return $this->bridge->menuCoordinator()->menuFor($this->name());
    }

    public function gainedFocus(): void
    {
        if ($this->attached) {
            $this->bridge->menuCoordinator()->gainedFocus($this);
        }
    }

    public function lostFocus(): void
    {
        if ($this->attached) {
            $this->bridge->menuCoordinator()->lostFocus($this);

            foreach ($this->focusLostCallbacks as $callback) {
                $callback();
            }
        }
    }

    public function setTitle(string $title): static
    {
        if ($this->attached) {
            $this->window->setTitle($title);
        }

        return $this;
    }

    public function appearance(): Appearance
    {
        return $this->appearance;
    }

    public function setAppearance(Appearance $appearance): static
    {
        if ($this->attached && $appearance !== $this->appearance) {
            if ($this->api()->applyAppearance($this->window, $appearance)) {
                $this->appearance = $appearance;
                $this->noticeAppearance();
            } else {
                $this->bridge->logFailureOnce("Toolkit [{$this->bridge->toolkit()}] left a window's appearance as it is: it cannot give one window its own.");
            }
        }

        return $this;
    }

    public function shownAppearance(): Appearance
    {
        $given = $this->appearance === Appearance::SYSTEM ? Appearance::LIGHT : $this->appearance;

        return $this->attached ? $this->api()->shownAppearance($this->window) ?? $given : $this->shown ?? $given;
    }

    /**
     * Has the window's changes between light and dark noticed. The bridge calls it once, as it makes the Kit.
     *
     * @internal
     */
    public function followAppearance(): void
    {
        $this->shown = $this->shownAppearance();
        $this->api()->watchAppearance($this->window, fn() => $this->noticeAppearance());
    }

    /**
     * Says that the window is drawn as something else, if it is.
     */
    protected function noticeAppearance(): void
    {
        if (!$this->attached || is_null($this->shown)) {
            return;
        }

        $shown = $this->shownAppearance();

        if ($shown !== $this->shown) {
            $this->shown = $shown;
            $this->postLatest("window.appearance.{$this->name()}", new WindowAppearanceChanged($this->name(), $shown));
        }
    }

    public function bringForward(): static
    {
        if ($this->attached && !$this->api()->bringForward($this->window)) {
            $this->bridge->logFailureOnce("Toolkit [{$this->bridge->toolkit()}] left a window where it is: it cannot bring one forward.");
        }

        return $this;
    }

    public function confirmClose(bool $confirm = true): static
    {
        $this->confirmClose = $confirm;

        return $this;
    }

    public function browse(string $url): bool
    {
        return $this->api()->openLink($url);
    }

    public function saveFile(SaveRequest $request, Closure $answered): void
    {
        if (!$this->attached) {
            return;
        }

        $this->api()->showSaveDialog($this->window, $request, function (?string $path) use ($answered): void {
            $mail = new SaveAnswered($this->name(), $path);
            $this->post($mail);
            $answered($mail);
        });
    }

    public function openFile(OpenRequest $request, Closure $answered): void
    {
        if (!$this->attached) {
            return;
        }

        $answer = function (string|array|null $chosen) use ($answered): void {
            $paths = array_values((array) $chosen);
            $mail = new OpenAnswered($this->name(), $paths[0] ?? null, $paths);
            $this->post($mail);
            $answered($mail);
        };

        if (!$this->api()->canOpen($request)) {
            $many = $request->several ? 'several' : 'one';
            $this->bridge->logFailureOnce("Toolkit [{$this->bridge->toolkit()}] opened no dialog: it cannot ask for {$many} of [{$request->choose->value}].");
            $answer(null);

            return;
        }

        $this->api()->showOpenDialog($this->window, $request, $answer);
    }

    public function clipboard(): Clipboard
    {
        return $this->bridge->clipboard();
    }

    public function trash(): Trash
    {
        return $this->bridge->trash();
    }

    public function datePattern(string $fields): ?string
    {
        return $this->api()->datePattern($fields);
    }

    public function alert(Alert $alert, Closure $answered): void
    {
        if (!$this->attached) {
            return;
        }

        $this->api()->showAlertDialog($this->window, $alert, function (int $button) use ($answered): void {
            $mail = new AlertAnswered($this->name(), $button);
            $this->post($mail);
            $answered($mail);
        });
    }

    public function presentDialog(string|object $view, array $props = [], ?Closure $answered = null, ?object $navigator = null): void
    {
        if (!$this->attached) {
            return;
        }

        $component = new ViewFinder($this->app)->component($view, $props);
        $content = null;
        $native = null;

        if (is_null($this->dialog)) {
            $content = $this->makeColumn('dialog');
            $native = $this->api()->makeDialog($this->window, $content);
        } else {
            $this->bridge->logFailure("Window [{$this->name()}] opened no dialog: it has one open.");
        }

        if (!is_null($native)) {
            $this->dialog = new Dialog($this, $content, $native, $this->app, $answered);
            $this->dialog->present($component, $navigator);

            return;
        }

        if (!is_null($content)) {
            $content->remove();
            $this->bridge->logFailureOnce("Toolkit [{$this->bridge->toolkit()}] opened no dialog: it has none that holds a view.");
        }

        $mail = new DialogAnswered($this->name(), true);
        $this->post($mail);

        if (!is_null($answered)) {
            $answered($mail);
        }
    }

    /**
     * The dialog open over the window; null while there is none.
     */
    public function dialog(): ?Dialog
    {
        return $this->dialog;
    }

    /**
     * Called by a dialog as it ends.
     *
     * @internal
     */
    public function forgetDialog(Dialog $dialog): void
    {
        if ($this->dialog === $dialog) {
            $this->dialog = null;
        }
    }

    public function contextMenu(TKPrimitive $on,MenuNode $menu, float $x, float $y, ?Closure $answered = null): void
    {
        if (!$menu instanceof Menu) {
            throw new MenuException('A context menu is a Menu; got '.get_debug_type($menu).'.');
        }

        if ($on->kit() !== $this) {
            throw new MenuException("Primitive [{$on->path()}] is not in window [{$this->name()}].");
        }

        if ($this->attached) {
            $this->bridge->menuCoordinator()->openContextMenu(new ContextMenu($this, $on, $menu, $x, $y, $answered));
        }
    }

    public function mountContent(mixed $content): static
    {
        if (!$this->attached) {
            $this->bridge->logFailure("Kit for window [{$this->name()}] did not mount content: it is detached.");

            return $this;
        }

        if ($this->content !== $content) {
            $this->unmountContent();
            $this->content = $content;

            if ($content instanceof TKColumn) {
                $this->api()->mountRootContent($this->window, $content);
            }
        }

        return $this;
    }

    public function column(string $name = 'root', int $spacing = 0, Insets|int $padding = 0): TKColumn
    {
        if (!$this->attached) {
            throw new ToolkitException("Kit for window [{$this->name()}] is detached.");
        }

        $column = $this->makeColumn($name, $spacing, $padding);
        $this->mountContent($column);

        return $column;
    }

    /**
     * A column with no parent, for the content of the window or of a dialog over it.
     */
    protected function makeColumn(string $name, int $spacing = 0, Insets|int $padding = 0): TKColumn
    {
        $class = $this->bridge->primitiveFor(TKColumn::class);
        if (is_null($class)) {
            throw new ToolkitException("Toolkit [{$this->bridge->toolkit()}] has no TKColumn primitive registered.");
        }

        return new $class($name, $this, null, $spacing, Insets::from($padding));
    }

    public function unmountContent(): static
    {
        $this->dialog?->drop();

        if (!is_null($this->content)) {
            $content = $this->content;
            $this->content = null;

            if ($content instanceof TKColumn) {
                $this->api()->unmountRootContent($this->window, $content);
            }

            if (is_object($content)) {
                if (method_exists($content, 'unmount')) {
                    $content->unmount();
                } elseif (method_exists($content, 'remove') && (!method_exists($content, 'isRemoved') || !$content->isRemoved())) {
                    $content->remove();
                }
            }
        }

        return $this;
    }

    public function content(): mixed
    {
        return $this->content;
    }

    public function post(object $mail): void
    {
        $this->mailbox->post($mail);
    }

    public function postLatest(string $key, object $mail): void
    {
        $this->mailbox->postLatest($key, $mail);
    }

    public function onSettle(Closure $callback): void
    {
        $this->settleCallbacks[] = $callback;
    }

    public function forgetSettle(Closure $callback): void
    {
        $this->settleCallbacks = array_values(array_filter(
            $this->settleCallbacks,
            static fn (Closure $registered): bool => $registered !== $callback,
        ));
    }

    public function onFocusLost(Closure $callback): void
    {
        $this->focusLostCallbacks[] = $callback;
    }

    public function forgetFocusLost(Closure $callback): void
    {
        $this->focusLostCallbacks = array_values(array_filter(
            $this->focusLostCallbacks,
            static fn (Closure $registered): bool => $registered !== $callback,
        ));
    }

    public function scheduleTransition(\Surface\Toolkits\UI\TKPrimitive $primitive, float $seconds, bool $appeared): void
    {
        $deadline = hrtime(true) + (int) round($seconds * 1_000_000_000);
        $this->pendingTransitions[$primitive->uuid()] = [
            'primitive' => $primitive,
            'deadline' => $deadline,
            'appeared' => $appeared,
        ];
    }

    public function cancelTransition(\Surface\Toolkits\UI\TKPrimitive $primitive): void
    {
        unset($this->pendingTransitions[$primitive->uuid()]);
    }

    public function settle(): void
    {
        if (!$this->attached) {
            return;
        }

        if ($this->pendingTransitions !== []) {
            $now = hrtime(true);
            foreach ($this->pendingTransitions as $uuid => $entry) {
                if ($now >= $entry['deadline']) {
                    unset($this->pendingTransitions[$uuid]);
                    if (!$entry['primitive']->isRemoved()) {
                        $this->api()->endTransition($entry['primitive'], $entry['appeared']);
                        if (!$entry['appeared']) {
                            $entry['primitive']->finishDisappear();
                        }
                    }
                }
            }
        }

        foreach (array_values($this->settleCallbacks) as $callback) {
            $callback();
        }

        $this->mailbox->flush();
    }

    protected function detach(): void
    {
        if (!$this->attached) {
            return;
        }

        $this->unmountContent();
        $this->bridge->menuCoordinator()->detach($this);

        if (!is_null($this->shown)) {
            $this->api()->watchAppearance($this->window, null);
        }

        $this->attached = false;
        $this->settleCallbacks = [];
        $this->focusLostCallbacks = [];

        $windowBridge = $this->window->bridge();
        if ($windowBridge instanceof WindowingLibraryConnectionBridge) {
            $windowBridge->forgetAfterCommit($this->commitHook);
        }

        $this->mailbox->post(new WindowClosed($this->window->name()));
        $this->mailbox->flush();

        $this->bridge->forgetKit($this->window);
    }
}
