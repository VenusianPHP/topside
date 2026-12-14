<?php

namespace Surface\Toolkits;

use Closure;
use Voyager\Contracts\Core\FrameworkCore;
use Surface\Toolkits\Menus\MenuBar;
use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\Dialogs\Alert;
use Surface\Contracts\Toolkits\Dialogs\SaveRequest;
use Surface\Contracts\Toolkits\UI\Insets;
use Surface\Contracts\Toolkits\UI\TKColumn;
use Surface\Contracts\Toolkits\Exceptions\ToolkitException;
use Surface\Contracts\Toolkits\Mail\WindowClosed;
use Surface\Contracts\Toolkits\Mail\Windows\AlertAnswered;
use Surface\Contracts\Toolkits\Mail\Windows\SaveAnswered;
use Surface\Contracts\Toolkits\Mail\Windows\WindowCloseRequested;
use Surface\Contracts\Toolkits\Mail\Windows\WindowFocused;
use Surface\Contracts\Toolkits\Mail\Windows\WindowFocusLost;
use Surface\Contracts\Toolkits\Mail\Windows\WindowResized;
use Surface\Contracts\Windowing\MixedFunctionWindow;
use Surface\Windowing\WindowingLibraryConnectionBridge;

/**
 * Per-window host created once per HYBRID MixedFunctionWindow.
 *
 * Owns the window's toolkit lifecycle hooks (beforeClose / afterCommit),
 * menu bar mapping, mail delivery, and root content container slot.
 */
class Kit implements WindowKit
{
    protected mixed $content = null;

    protected bool $attached = true;

    protected bool $confirmClose = false;

    /** @var list<Closure> */
    protected array $settleCallbacks = [];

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
                $this->postLatest('window.resized', new WindowResized($this->name(), $width, $height));
            }
        });
        $this->window->onCloseRequested(function (): void {
            if (!$this->attached) {
                return;
            }
            $this->post(new WindowCloseRequested($this->name()));
            if (!$this->confirmClose) {
                $this->window->close();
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
        }
    }

    public function setTitle(string $title): static
    {
        if ($this->attached) {
            $this->window->setTitle($title);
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

        $class = $this->bridge->primitiveFor(TKColumn::class);
        if (is_null($class)) {
            throw new ToolkitException("Toolkit [{$this->bridge->toolkit()}] has no TKColumn primitive registered.");
        }

        /** @var TKColumn $column */
        $column = new $class($name, $this, null, $spacing, Insets::from($padding));
        $this->mountContent($column);

        return $column;
    }

    public function unmountContent(): static
    {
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

        $this->attached = false;
        $this->settleCallbacks = [];

        $windowBridge = $this->window->bridge();
        if ($windowBridge instanceof WindowingLibraryConnectionBridge) {
            $windowBridge->forgetAfterCommit($this->commitHook);
        }

        $this->mailbox->post(new WindowClosed($this->window->name()));
        $this->mailbox->flush();

        $this->bridge->forgetKit($this->window);
    }
}
