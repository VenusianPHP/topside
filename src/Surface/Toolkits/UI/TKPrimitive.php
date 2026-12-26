<?php

namespace Surface\Toolkits\UI;

use Closure;
use Surface\Toolkits\Kit;
use Surface\Toolkits\ToolkitAPI;
use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Toolkits\ToolkitLibraryConnectionBridge;
use Surface\Contracts\Toolkits\Mail\Views\FileDragLeft;
use Surface\Contracts\Toolkits\Mail\Views\FilesDropped;
use Surface\Contracts\Toolkits\Mail\Views\FileDragMoved;
use Surface\Contracts\Toolkits\Mail\Views\FileDragEntered;
use Surface\Contracts\Toolkits\Exceptions\ToolkitException;
use Surface\Contracts\Toolkits\UI\TKPrimitive as PrimitiveContract;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup as GroupContract;

/**
 * Base class for every toolkit UI primitive.
 *
 * PHP holds the authoritative state (name, path, uuid, visibility, enabled, style);
 * toolkit subclasses implement bootstrapNative(), applyVisible(), applyEnabled(),
 * destroyNative(), native(), and size().
 */
abstract class TKPrimitive implements PrimitiveContract
{
    private readonly string $uuid;

    private int $quiet = 0;

    private bool $removed = false;

    private bool $visible = true;

    private bool $enabled = true;

    private Style $style;

    private bool $acceptsFiles = false;

    /** @var array{x: float, y: float, count: ?int}|null the drag over the primitive, as its last mail told of it */
    private ?array $fileDrag = null;

    /** The runs of a drag's moves so far: a move replaces only a waiting move of its own run. */
    private int $fileDragRun = 0;

    public function __construct(
        protected readonly string $name,
        protected readonly WindowKit $kit,
        protected readonly ?TKPrimitiveGroup $parent = null,
    ) {
        is_null($parent) ? self::guardName($name) : $parent->admit($name);

        $this->uuid = self::uuid4();
        $this->style = Style::empty();

        $this->quietly(fn () => $this->bootstrapNative());
        $parent?->adopt($this);
    }

    abstract protected function bootstrapNative(): void;

    abstract protected function applyVisible(bool $visible): void;

    abstract protected function applyEnabled(bool $enabled): void;

    abstract protected function destroyNative(): void;

    public function name(): string
    {
        return $this->name;
    }

    public function path(): string
    {
        return is_null($this->parent) ? $this->name : "{$this->parent->path()}.{$this->name}";
    }

    public function uuid(): string
    {
        return $this->uuid;
    }

    public function kit(): WindowKit
    {
        return $this->kit;
    }

    public function parent(): ?GroupContract
    {
        return $this->parent;
    }

    public function isRemoved(): bool
    {
        return $this->removed;
    }

    public function remove(): void
    {
        $this->guardLive();
        $this->acceptFiles(false);
        $this->removed = true;

        $bridge = $this->kit->bridge();
        if ($bridge instanceof ToolkitLibraryConnectionBridge) {
            $bridge->menuCoordinator()->dropContextMenu($this);
        }

        $this->parent?->disown($this);
        $this->destroyNative();
    }

    /**
     * A context menu opened at this point of the primitive has closed. The library followed the pointer
     * while it was open, so a primitive that keeps the buttons held on it did not see them come up.
     */
    public function contextMenuEnded(float $x, float $y): void {}

    public function setVisible(bool $visible): static
    {
        $this->guardLive();

        if ($this->visible !== $visible) {
            $this->visible = $visible;
            $this->fileDrag = null;
            $transition = $visible ? $this->style->appear : $this->style->disappear;
            $api = $this->kit->api();

            if (!is_null($transition) && $api instanceof ToolkitAPI && $this->kit instanceof Kit) {
                if ($visible) {
                    $this->kit->cancelTransition($this);
                    $this->quietly(fn () => $this->applyVisible(true));
                    $api->beginTransition($this, $transition, true);
                    $this->kit->scheduleTransition($this, $transition->seconds, true);
                } else {
                    $api->beginTransition($this, $transition, false);
                    $this->kit->scheduleTransition($this, $transition->seconds, false);
                }
            } else {
                if ($this->kit instanceof Kit) {
                    $this->kit->cancelTransition($this);
                }
                $this->quietly(fn () => $this->applyVisible($visible));
            }
        }

        return $this;
    }

    public function playAppear(): static
    {
        $this->guardLive();

        $transition = $this->style->appear;
        $api = $this->kit->api();
        if ($this->visible && !is_null($transition) && $api instanceof ToolkitAPI && $this->kit instanceof Kit) {
            $this->kit->cancelTransition($this);
            $api->beginTransition($this, $transition, true);
            $this->kit->scheduleTransition($this, $transition->seconds, true);
        }

        return $this;
    }

    public function hideAtOnce(): static
    {
        $this->guardLive();

        if ($this->kit instanceof Kit) {
            $this->kit->cancelTransition($this);
        }
        $this->visible = false;
        $this->fileDrag = null;
        $this->quietly(fn () => $this->applyVisible(false));

        return $this;
    }

    /**
     * Called by Kit::settle() when a disappear transition finishes.
     */
    public function finishDisappear(): void
    {
        if (!$this->removed && !$this->visible) {
            $this->quietly(fn () => $this->applyVisible(false));
        }
    }

    public function style(): Style
    {
        return $this->style;
    }

    public function setStyle(Style $style): static
    {
        $this->guardLive();

        if ($style->equals($this->style)) {
            return $this;
        }

        $before = $this->style;
        $this->style = $style;

        $api = $this->kit->api();
        if ($api instanceof ToolkitAPI) {
            $api->applyStyle($this, $style, $before);
        }

        return $this;
    }

    public function isVisible(): bool
    {
        return $this->visible;
    }

    public function show(): static
    {
        return $this->setVisible(true);
    }

    public function hide(): static
    {
        return $this->setVisible(false);
    }

    public function setEnabled(bool $enabled): static
    {
        $this->guardLive();

        if ($this->enabled !== $enabled) {
            $this->enabled = $enabled;
            $this->fileDrag = null;
            $this->quietly(fn () => $this->applyEnabled($enabled));
        }

        return $this;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function acceptFiles(bool $accept = true): static
    {
        $this->guardLive();

        if ($this->acceptsFiles !== $accept) {
            $this->acceptsFiles = $accept;
            $this->fileDrag = null;

            $api = $this->kit->api();
            if ($api instanceof ToolkitAPI) {
                $api->watchFileDrops($this, $accept);
            }
        }

        return $this;
    }

    public function acceptsFiles(): bool
    {
        return $this->acceptsFiles;
    }

    /**
     * Whether files dropped on the primitive now are taken. One that takes none is passed over for what is
     * around it. It, and the calls below, are for a toolkit's package, whose library reports the drag.
     */
    public function takesFiles(): bool
    {
        return $this->acceptsFiles && $this->enabled && $this->visible && !$this->removed;
    }

    /**
     * The library reports a drag that carries files come over the primitive. Positions here and in the
     * calls below are in points from its upper-left corner. Each answers whether a drop there is taken.
     *
     * A drag the program ended, by disabling the primitive, hiding it, removing it or having it accept no
     * more, is forgotten and nothing is posted: a person did not do it.
     *
     * @param int|null $count how many files and folders it carries; null when the library cannot tell yet
     */
    public function filesEntered(float $x, float $y, ?int $count): bool
    {
        $taken = $this->takesFiles();

        if ($taken) {
            $this->fileDrag = ['x' => $x, 'y' => $y, 'count' => $count];
            $this->fileDragRun++;
            $this->post(new FileDragEntered($this->kit->name(), $this->path(), $this->uuid, $x, $y, $count));
        }

        return $taken;
    }

    /**
     * The library reports the drag moved. A library may repeat it while the drag rests: only a new position
     * is posted.
     */
    public function filesMoved(float $x, float $y): bool
    {
        if (is_null($this->fileDrag)) {
            return $this->filesEntered($x, $y, null);
        }

        if (($this->fileDrag['x'] !== $x) || ($this->fileDrag['y'] !== $y)) {
            $this->fileDrag['x'] = $x;
            $this->fileDrag['y'] = $y;
            $this->postLatest("{$this->uuid}:drag:{$this->fileDragRun}", new FileDragMoved(
                $this->kit->name(), $this->path(), $this->uuid, $x, $y, $this->fileDrag['count'],
            ));
        }

        return true;
    }

    /**
     * The library reports the drag gone off the primitive, or ended with nothing dropped. It may say so twice.
     */
    public function filesLeft(): void
    {
        if (!is_null($this->fileDrag)) {
            $this->fileDrag = null;
            $this->fileDragRun++;
            $this->post(new FileDragLeft($this->kit->name(), $this->path(), $this->uuid));
        }
    }

    /**
     * The library reports the files let go over the primitive, which ends the drag. A drop that is not taken
     * ends it as one that left.
     *
     * @param list<string> $paths in the order the system gives them
     */
    public function filesDropped(array $paths, float $x, float $y): bool
    {
        $taken = $this->takesFiles() && ($paths !== []);

        if ($taken) {
            $this->fileDrag = null;
            $this->fileDragRun++;
            $this->post(new FilesDropped($this->kit->name(), $this->path(), $this->uuid, $paths, $x, $y));
        } else {
            $this->filesLeft();
        }

        $bridge = $this->kit->bridge();
        if (($paths === []) && ($bridge instanceof ToolkitLibraryConnectionBridge)) {
            $bridge->logFailure("Primitive [{$this->path()}] took no drop: it carried no files.");
        }

        return $taken;
    }

    public function moveTo(int $index): static
    {
        $this->guardLive();

        if (!is_null($this->parent)) {
            $this->parent->reorderChild($this, $index);
        }

        return $this;
    }

    /**
     * @return array{0: int, 1: int}
     */
    public function size(): array
    {
        return [0, 0];
    }

    /**
     * Runs a change PHP is making to the native widget. A toolkit often answers such a change
     * with the same signal a person's action raises; mail posted meanwhile is dropped, so only
     * what a person does is reported.
     */
    protected function quietly(Closure $change): void
    {
        $this->quiet++;

        try {
            $change();
        } finally {
            $this->quiet--;
        }
    }

    /**
     * Whether PHP is changing the native widget now, so what the library reports is not a person's doing.
     */
    protected function isQuiet(): bool
    {
        return $this->quiet > 0;
    }

    protected function post(object $mail): void
    {
        if (!$this->removed && $this->quiet === 0) {
            $this->kit->post($mail);
        }
    }

    /**
     * Posts mail in place of the piece waiting under the same key, dropped when post() would drop it.
     */
    protected function postLatest(string $key, object $mail): void
    {
        if (!$this->removed && $this->quiet === 0) {
            $this->kit->postLatest($key, $mail);
        }
    }

    protected function guardLive(): void
    {
        if ($this->removed) {
            throw new ToolkitException("Primitive [{$this->path()}] has been removed.");
        }
    }

    public static function guardName(string $name): void
    {
        if ($name === '') {
            throw new ToolkitException('Primitive name cannot be empty.');
        }

        if (str_contains($name, '.')) {
            throw new ToolkitException("Primitive name [{$name}] cannot contain a dot.");
        }
    }

    private static function uuid4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
