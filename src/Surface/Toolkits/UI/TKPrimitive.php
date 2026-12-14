<?php

namespace Surface\Toolkits\UI;

use Closure;
use Surface\Toolkits\Kit;
use Surface\Toolkits\ToolkitAPI;
use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\Style;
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
        $this->removed = true;

        $this->parent?->disown($this);
        $this->destroyNative();
    }

    public function setVisible(bool $visible): static
    {
        $this->guardLive();

        if ($this->visible !== $visible) {
            $this->visible = $visible;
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
            $this->quietly(fn () => $this->applyEnabled($enabled));
        }

        return $this;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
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

    protected function post(object $mail): void
    {
        if (!$this->removed && $this->quiet === 0) {
            $this->kit->post($mail);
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
