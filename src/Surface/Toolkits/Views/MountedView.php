<?php

namespace Surface\Toolkits\Views;

use Closure;
use Voyager\Contracts\Core\FrameworkCore;
use Surface\Toolkits\Kit;
use Surface\Toolkits\Dialogs\Dialog;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;
use Surface\Contracts\Toolkits\Mail\PrimitiveMail;
use Surface\Contracts\Toolkits\Mail\Views\Toggled;
use Surface\Contracts\Toolkits\Mail\Views\SplitMoved;
use Surface\Contracts\Toolkits\Mail\Views\DateChanged;
use Surface\Contracts\Toolkits\Mail\Views\RowSelected;
use Surface\Contracts\Toolkits\Mail\Views\TabSelected;
use Surface\Contracts\Toolkits\Mail\Views\TabsReordered;
use Surface\Contracts\Toolkits\Mail\Views\TabCloseRequested;
use Surface\Contracts\Toolkits\Mail\Views\TextChanged;
use Surface\Contracts\Toolkits\Mail\Views\VideoEnded;
use Surface\Contracts\Toolkits\Mail\Views\AudioEnded;
use Surface\Contracts\Toolkits\Mail\Views\NodeSelected;
use Surface\Contracts\Toolkits\Mail\Views\ValueChanged;
use Surface\Contracts\Toolkits\Mail\Views\VideoFailed;
use Surface\Contracts\Toolkits\Mail\Views\AudioFailed;
use Surface\Contracts\Toolkits\Mail\Views\VideoPaused;
use Surface\Contracts\Toolkits\Mail\Views\AudioPaused;
use Surface\Contracts\Toolkits\Mail\Views\ButtonClicked;
use Surface\Contracts\Toolkits\Mail\Views\CanvasLeft;
use Surface\Contracts\Toolkits\Mail\Views\CanvasMoved;
use Surface\Contracts\Toolkits\Mail\Views\CanvasEntered;
use Surface\Contracts\Toolkits\Mail\Views\CanvasPressed;
use Surface\Contracts\Toolkits\Mail\Views\CanvasReleased;
use Surface\Contracts\Toolkits\Mail\Views\CanvasScrolled;
use Surface\Contracts\Toolkits\Mail\Views\CanvasResized;
use Surface\Contracts\Toolkits\Mail\Views\CanvasAttached;
use Surface\Contracts\Toolkits\Mail\Views\CanvasBlurred;
use Surface\Contracts\Toolkits\Mail\Views\CanvasFocused;
use Surface\Contracts\Toolkits\Mail\Views\CanvasCommanded;
use Surface\Contracts\Toolkits\Mail\Views\CanvasKeyPressed;
use Surface\Contracts\Toolkits\Mail\Views\CanvasKeyReleased;
use Surface\Contracts\Toolkits\Mail\Views\CanvasTextEntered;
use Surface\Contracts\Toolkits\Mail\Views\FileDragLeft;
use Surface\Contracts\Toolkits\Mail\Views\FilesDropped;
use Surface\Contracts\Toolkits\Mail\Views\FileDragMoved;
use Surface\Contracts\Toolkits\Mail\Views\FileDragEntered;
use Surface\Contracts\Toolkits\Mail\Views\PrimitiveClicked;
use Surface\Contracts\Toolkits\Mail\Views\ScrollBarMoved;
use Surface\Contracts\Toolkits\Mail\Views\ScrollViewMoved;
use Surface\Contracts\Toolkits\Mail\Views\ItemActivated;
use Surface\Contracts\Toolkits\Mail\Views\TextCancelled;
use Surface\Contracts\Toolkits\Mail\Views\TextSubmitted;
use Surface\Contracts\Toolkits\Mail\Views\TextFocused;
use Surface\Contracts\Toolkits\Mail\Views\TextBlurred;
use Surface\Contracts\Toolkits\Mail\Views\VideoPlaying;
use Surface\Contracts\Toolkits\Mail\Views\AudioPlaying;
use Surface\Contracts\Toolkits\Mail\Views\WebViewFailed;
use Surface\Contracts\Toolkits\Mail\Views\WebViewLoaded;
use Surface\Contracts\Toolkits\Mail\Views\SelectionChanged;

final class MountedView
{
    private readonly Mounted $host;

    /** @var array<string, array<string, Closure>> */
    private array $handlers = [];

    private bool $mounted = false;

    private Mounter $mounter;

    public function __construct(
        public readonly Component $component,
        TKPrimitiveGroup $host,
        private readonly ?Mount $mount = null,
        ?FrameworkCore $app = null,
        ?Mounter $mounter = null,
    ) {
        $this->host = new Mounted($host);
        $this->mounter = $mounter ?? new Mounter($app, mount: $mount);
        $component->mountedIn($mount);
    }

    public function render(): void
    {
        if (!$this->mounted) {
            $this->component->mounted();
        }

        $root = $this->component->render();
        $this->mounter->reconcile($this->host, [$root]);
        $this->handlers = $this->mounter->handlers($this->host);
        $this->mounted = true;
    }

    /**
     * Takes the view off the screen. A dialog it has open over it closes with it, unanswered.
     */
    public function unmount(): void
    {
        $this->dialogOver()?->drop();
        $this->mounter->reconcile($this->host, []);
        $this->handlers = [];
        $this->mounted = false;
    }

    public function isMounted(): bool
    {
        return $this->mounted;
    }

    public function handlerFor(PrimitiveMail $mail): ?Closure
    {
        if ($mail instanceof ScrollViewMoved) {
            return $this->handlers[$mail->uuid()]['scroll']
                ?? $this->handlers[$mail->uuid()]['resized']
                ?? null;
        }

        $event = self::eventFor($mail);

        return is_null($event) ? null : ($this->handlers[$mail->uuid()][$event] ?? null);
    }

    /**
     * Dispatches a PrimitiveMail to its matching handler and re-renders the view if handled. What this view
     * has no handler for goes to the dialog open over it, whose primitives post in the same window's name.
     */
    public function dispatch(PrimitiveMail $mail): bool
    {
        if ($mail instanceof ScrollViewMoved) {
            $uuid = $mail->uuid();
            $scroll = $this->handlers[$uuid]['scroll'] ?? null;
            $resized = $this->handlers[$uuid]['resized'] ?? null;
            if (is_null($scroll) && is_null($resized)) {
                return $this->dialogOver()?->dispatch($mail) ?? false;
            }
            if (!is_null($scroll)) {
                $scroll($mail->x, $mail->y, $mail->width, $mail->height);
            }
            if (!is_null($resized)) {
                $resized($mail->width, $mail->height);
            }
            if ($this->mounted) {
                $this->render();
            }

            return true;
        }

        $handler = $this->handlerFor($mail);
        if (is_null($handler)) {
            return $this->dialogOver()?->dispatch($mail) ?? false;
        }

        match (true) {
            $mail instanceof Toggled => $handler($mail->on),
            $mail instanceof TextChanged, $mail instanceof TextSubmitted => $handler($mail->value),
            $mail instanceof ValueChanged, $mail instanceof ScrollBarMoved => $handler($mail->value),
            $mail instanceof SelectionChanged, $mail instanceof RowSelected => $handler($mail->index),
            $mail instanceof TabSelected => is_null($mail->key) ? $handler($mail->index) : $handler($mail->index, $mail->key),
            $mail instanceof TabCloseRequested => $handler($mail->key),
            $mail instanceof TabsReordered => $handler($mail->keys),
            $mail instanceof SplitMoved => $handler($mail->position),
            $mail instanceof DateChanged => $handler($mail->date),
            $mail instanceof NodeSelected, $mail instanceof ItemActivated => $handler($mail->id),
            $mail instanceof WebViewLoaded => $handler($mail->url),
            $mail instanceof WebViewFailed, $mail instanceof VideoFailed, $mail instanceof AudioFailed => $handler($mail->error),
            $mail instanceof CanvasAttached, $mail instanceof CanvasResized => $handler($mail->width, $mail->height, $mail->scale),
            $mail instanceof CanvasPressed, $mail instanceof CanvasReleased => $handler($mail->x, $mail->y, $mail->button, $mail->clicks, $mail->modifiers),
            $mail instanceof CanvasMoved => $handler($mail->x, $mail->y, $mail->buttons, $mail->modifiers),
            $mail instanceof CanvasEntered, $mail instanceof CanvasLeft => $handler($mail->x, $mail->y, $mail->modifiers),
            $mail instanceof CanvasScrolled => $handler($mail->dx, $mail->dy, $mail->precise, $mail->x, $mail->y, $mail->modifiers),
            $mail instanceof CanvasKeyPressed => $handler($mail->key, $mail->modifiers, $mail->repeat),
            $mail instanceof CanvasKeyReleased => $handler($mail->key, $mail->modifiers),
            $mail instanceof CanvasTextEntered => $handler($mail->text),
            $mail instanceof CanvasCommanded => $handler($mail->command, $mail->motion),
            $mail instanceof FileDragEntered, $mail instanceof FileDragMoved => $handler($mail->x, $mail->y, $mail->count),
            $mail instanceof FilesDropped => $handler($mail->paths, $mail->x, $mail->y),
            default => $handler(),
        };

        if ($this->mounted) {
            $this->render();
        }

        return true;
    }

    /**
     * The dialog open over the window this view fills; null for a view that is in a dialog itself.
     */
    private function dialogOver(): ?Dialog
    {
        $kit = $this->mount?->kit;

        return $kit instanceof Kit && is_null($this->mount->dialog) ? $kit->dialog() : null;
    }

    private static function eventFor(PrimitiveMail $mail): ?string
    {
        return match (true) {
            $mail instanceof ButtonClicked, $mail instanceof PrimitiveClicked => 'click',
            $mail instanceof Toggled, $mail instanceof TextChanged => 'change',
            $mail instanceof TextSubmitted => 'submit',
            $mail instanceof TextCancelled => 'cancel',
            $mail instanceof TextFocused, $mail instanceof CanvasFocused => 'focus',
            $mail instanceof TextBlurred, $mail instanceof CanvasBlurred => 'blur',
            $mail instanceof ValueChanged, $mail instanceof SelectionChanged, $mail instanceof DateChanged,
            $mail instanceof SplitMoved, $mail instanceof TabSelected, $mail instanceof ScrollBarMoved => 'change',
            $mail instanceof TabCloseRequested => 'close',
            $mail instanceof TabsReordered => 'reorder',
            $mail instanceof RowSelected, $mail instanceof NodeSelected => 'select',
            $mail instanceof ItemActivated => 'activate',
            $mail instanceof WebViewLoaded => 'loaded',
            $mail instanceof WebViewFailed, $mail instanceof VideoFailed, $mail instanceof AudioFailed => 'failed',
            $mail instanceof VideoPlaying, $mail instanceof AudioPlaying => 'playing',
            $mail instanceof VideoPaused, $mail instanceof AudioPaused => 'paused',
            $mail instanceof VideoEnded, $mail instanceof AudioEnded => 'ended',
            $mail instanceof CanvasAttached => 'attached',
            $mail instanceof CanvasResized => 'resized',
            $mail instanceof CanvasPressed => 'press',
            $mail instanceof CanvasReleased => 'release',
            $mail instanceof CanvasMoved => 'move',
            $mail instanceof CanvasEntered => 'enter',
            $mail instanceof CanvasLeft => 'leave',
            $mail instanceof CanvasScrolled => 'scroll',
            $mail instanceof CanvasKeyPressed => 'keyPress',
            $mail instanceof CanvasKeyReleased => 'keyRelease',
            $mail instanceof CanvasTextEntered => 'text',
            $mail instanceof CanvasCommanded => 'command',
            $mail instanceof FileDragEntered => 'dragEnter',
            $mail instanceof FileDragMoved => 'dragMove',
            $mail instanceof FileDragLeft => 'dragLeave',
            $mail instanceof FilesDropped => 'drop',
            default => null,
        };
    }
}
