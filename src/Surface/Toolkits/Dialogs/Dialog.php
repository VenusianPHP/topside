<?php

namespace Surface\Toolkits\Dialogs;

use Closure;
use Throwable;
use Voyager\Contracts\Core\FrameworkCore;
use Surface\Toolkits\Kit;
use Surface\Toolkits\Views\Mount;
use Surface\Toolkits\Views\Component;
use Surface\Toolkits\Views\MountedView;
use Surface\Contracts\Toolkits\UI\TKButton;
use Surface\Contracts\Toolkits\UI\TKColumn;
use Surface\Contracts\Toolkits\UI\ButtonRole;
use Surface\Contracts\Toolkits\UI\TKTabView;
use Surface\Contracts\Toolkits\UI\TKComboBox;
use Surface\Contracts\Toolkits\UI\TKTextArea;
use Surface\Contracts\Toolkits\UI\TKTextInput;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;
use Surface\Contracts\Toolkits\Mail\PrimitiveMail;
use Surface\Contracts\Toolkits\Dialogs\NativeDialog;
use Surface\Contracts\Toolkits\Mail\Views\ButtonClicked;
use Surface\Contracts\Toolkits\Mail\Windows\DialogAnswered;

/**
 * A view shown as a dialog over a window, from when it is asked for until it is answered. The first answer
 * ends it, and later ones say nothing.
 */
final class Dialog
{
    private ?MountedView $view = null;

    private bool $open = true;

    private bool $shown = false;

    /** The view is being mounted: one that answers meanwhile is taken away once it is built. */
    private bool $mounting = false;

    private ?DialogAnswered $result = null;

    /**
     * @param (Closure(DialogAnswered): void)|null $answered
     */
    public function __construct(
        private readonly Kit $kit,
        private readonly TKColumn $content,
        private readonly NativeDialog $native,
        private readonly FrameworkCore $app,
        private readonly ?Closure $answered = null,
    ) {}

    /**
     * Mounts the view and brings the dialog on screen.
     */
    public function present(Component $component, ?object $navigator): void
    {
        $this->view = new MountedView($component, $this->content, new Mount($this->kit, $navigator, $this->refresh(...), $this), $this->app);
        $this->mounting = true;

        try {
            $this->view->render();
        } catch (Throwable $e) {
            $this->mounting = false;
            $this->open = true;
            $this->result = null;
            $this->finish(null);

            throw $e;
        }

        $this->mounting = false;

        if ($this->open) {
            $this->native->show(self::firstField($this->content));
            $this->shown = true;
        } else {
            $this->end();
        }
    }

    public function isOpen(): bool
    {
        return $this->open;
    }

    /**
     * What the dialog's view is mounted in.
     */
    public function content(): TKColumn
    {
        return $this->content;
    }

    /**
     * Hands the mail of one of the dialog's primitives to its view. A cancel button the view does not listen
     * to cancels the dialog.
     *
     * @return bool whether it was heard
     */
    public function dispatch(PrimitiveMail $mail): bool
    {
        if (!$this->open || is_null($this->view)) {
            return false;
        }

        $heard = $this->view->dispatch($mail);

        if ($heard) {
            $this->fit();
        } elseif ($mail instanceof ButtonClicked && $this->cancels($this->content, $mail->uuid())) {
            $heard = true;
            $this->cancel();
        }

        return $heard;
    }

    public function answer(mixed $answer): void
    {
        $this->finish(new DialogAnswered($this->kit->name(), false, $answer));
    }

    public function cancel(): void
    {
        $this->finish(new DialogAnswered($this->kit->name(), true));
    }

    /**
     * Closes the dialog with nobody answered: the view that asked is gone, or its window is.
     */
    public function drop(): void
    {
        $this->finish(null);
    }

    private function refresh(): void
    {
        if ($this->open && $this->view?->isMounted()) {
            $this->view->render();
            $this->fit();
        }
    }

    private function fit(): void
    {
        if ($this->open && $this->shown) {
            $this->native->fit();
        }
    }

    private function finish(?DialogAnswered $result): void
    {
        if (!$this->open) {
            return;
        }

        $this->open = false;
        $this->result = $result;

        if (!$this->mounting) {
            $this->end();
        }
    }

    /**
     * The window has no dialog by the time its answer is heard, so what hears it may present the next.
     */
    private function end(): void
    {
        $this->kit->forgetDialog($this);
        $this->native->close();
        $this->view?->unmount();

        if (!$this->content->isRemoved()) {
            $this->content->remove();
        }

        if (!is_null($this->result)) {
            $this->kit->post($this->result);

            if (!is_null($this->answered)) {
                ($this->answered)($this->result);
            }
        }
    }

    private function cancels(TKPrimitive $primitive, string $uuid): bool
    {
        if ($primitive->uuid() === $uuid) {
            return $primitive instanceof TKButton && $primitive->role() === ButtonRole::CANCEL;
        }

        return $primitive instanceof TKPrimitiveGroup
            && array_any($primitive->children(), fn (TKPrimitive $child): bool => $this->cancels($child, $uuid));
    }

    /**
     * The first primitive a person types in, in the order of the view, that is shown and enabled.
     */
    private static function firstField(TKPrimitive $primitive): ?TKPrimitive
    {
        if (!$primitive->isVisible() || !$primitive->isEnabled()) {
            return null;
        }

        if ($primitive instanceof TKTextInput || $primitive instanceof TKTextArea || $primitive instanceof TKComboBox) {
            return $primitive;
        }

        $children = $primitive instanceof TKPrimitiveGroup ? $primitive->children() : [];

        // Only the page on show can be typed in.
        if ($primitive instanceof TKTabView) {
            $children = array_slice($children, max(0, $primitive->selected()), 1);
        }

        foreach ($children as $child) {
            if (!is_null($field = self::firstField($child))) {
                return $field;
            }
        }

        return null;
    }
}
