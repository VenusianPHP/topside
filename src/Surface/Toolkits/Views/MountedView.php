<?php

namespace Surface\Toolkits\Views;

use Closure;
use Voyager\Contracts\Core\FrameworkCore;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;
use Surface\Contracts\Toolkits\Mail\PrimitiveMail;
use Surface\Contracts\Toolkits\Mail\Views\Toggled;
use Surface\Contracts\Toolkits\Mail\Views\SplitMoved;
use Surface\Contracts\Toolkits\Mail\Views\DateChanged;
use Surface\Contracts\Toolkits\Mail\Views\RowSelected;
use Surface\Contracts\Toolkits\Mail\Views\TabSelected;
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
use Surface\Contracts\Toolkits\Mail\Views\CanvasResized;
use Surface\Contracts\Toolkits\Mail\Views\CanvasAttached;
use Surface\Contracts\Toolkits\Mail\Views\PrimitiveClicked;
use Surface\Contracts\Toolkits\Mail\Views\ScrollViewMoved;
use Surface\Contracts\Toolkits\Mail\Views\ItemActivated;
use Surface\Contracts\Toolkits\Mail\Views\TextSubmitted;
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
        ?Mount $mount = null,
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

    public function unmount(): void
    {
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
     * Dispatches a PrimitiveMail to its matching handler and re-renders the view if handled.
     */
    public function dispatch(PrimitiveMail $mail): bool
    {
        if ($mail instanceof ScrollViewMoved) {
            $uuid = $mail->uuid();
            $scroll = $this->handlers[$uuid]['scroll'] ?? null;
            $resized = $this->handlers[$uuid]['resized'] ?? null;
            if (is_null($scroll) && is_null($resized)) {
                return false;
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
            return false;
        }

        match (true) {
            $mail instanceof Toggled => $handler($mail->on),
            $mail instanceof TextChanged, $mail instanceof TextSubmitted => $handler($mail->value),
            $mail instanceof ValueChanged => $handler($mail->value),
            $mail instanceof SelectionChanged, $mail instanceof TabSelected, $mail instanceof RowSelected => $handler($mail->index),
            $mail instanceof SplitMoved => $handler($mail->position),
            $mail instanceof DateChanged => $handler($mail->date),
            $mail instanceof NodeSelected, $mail instanceof ItemActivated => $handler($mail->id),
            $mail instanceof WebViewLoaded => $handler($mail->url),
            $mail instanceof WebViewFailed, $mail instanceof VideoFailed, $mail instanceof AudioFailed => $handler($mail->error),
            $mail instanceof CanvasAttached, $mail instanceof CanvasResized => $handler($mail->width, $mail->height, $mail->scale),
            default => $handler(),
        };

        if ($this->mounted) {
            $this->render();
        }

        return true;
    }

    private static function eventFor(PrimitiveMail $mail): ?string
    {
        return match (true) {
            $mail instanceof ButtonClicked, $mail instanceof PrimitiveClicked => 'click',
            $mail instanceof Toggled, $mail instanceof TextChanged => 'change',
            $mail instanceof TextSubmitted => 'submit',
            $mail instanceof ValueChanged, $mail instanceof SelectionChanged, $mail instanceof DateChanged,
            $mail instanceof SplitMoved, $mail instanceof TabSelected => 'change',
            $mail instanceof RowSelected, $mail instanceof NodeSelected => 'select',
            $mail instanceof ItemActivated => 'activate',
            $mail instanceof WebViewLoaded => 'loaded',
            $mail instanceof WebViewFailed, $mail instanceof VideoFailed, $mail instanceof AudioFailed => 'failed',
            $mail instanceof VideoPlaying, $mail instanceof AudioPlaying => 'playing',
            $mail instanceof VideoPaused, $mail instanceof AudioPaused => 'paused',
            $mail instanceof VideoEnded, $mail instanceof AudioEnded => 'ended',
            $mail instanceof CanvasAttached => 'attached',
            $mail instanceof CanvasResized => 'resized',
            default => null,
        };
    }
}
