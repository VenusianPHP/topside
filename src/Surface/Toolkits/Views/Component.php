<?php

namespace Surface\Toolkits\Views;

use Closure;
use ReflectionClass;
use ReflectionProperty;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\Menus\MenuBar;
use Surface\Toolkits\Dialogs\Dialog;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;
use Surface\Toolkits\Views\Elements\Element;
use Surface\Toolkits\Views\Elements\ComponentElement;
use Surface\Contracts\Toolkits\Clipboard;
use Surface\Contracts\Toolkits\Dialogs\Alert;
use Surface\Contracts\Toolkits\Dialogs\OpenRequest;
use Surface\Contracts\Toolkits\Dialogs\SaveRequest;
use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\Exceptions\ViewException;

abstract class Component
{
    private ?Mount $mount = null;

    private bool $initialized = false;

    abstract public function render(): Element;

    public function mounted(): void
    {
        $this->initialized = true;
    }

    public function wasMounted(): bool
    {
        return $this->initialized;
    }

    public function kit(): WindowKit
    {
        return $this->mount?->kit ?? throw new ViewException(static::class.' is not mounted in a window.');
    }

    public function window(): WindowKit
    {
        return $this->kit();
    }

    public function saveFile(SaveRequest $request, Closure $answered): void
    {
        $this->kit()->saveFile($request, $answered);
    }

    public function openFile(OpenRequest $request, Closure $answered): void
    {
        $this->kit()->openFile($request, $answered);
    }

    public function alert(Alert $alert, Closure $answered): void
    {
        $this->kit()->alert($alert, $answered);
    }

    /**
     * Presents another view as a dialog over the window. It has its own state and handlers, and ends itself
     * with answerDialog() or cancelDialog().
     *
     * @param string|Component $view a view's class, its Sharp name, or the view itself
     * @param array<string, mixed> $props
     * @param (Closure(\Surface\Contracts\Toolkits\Mail\Windows\DialogAnswered): void)|null $answered called once, with the dialog closed
     */
    public function presentDialog(string|Component $view, array $props = [], ?Closure $answered = null): void
    {
        $this->kit()->presentDialog($view, $props, $answered, $this->mount?->navigator);
    }

    /**
     * Closes the dialog this view is in, and answers who presented it. Once it is closed this does nothing.
     */
    public function answerDialog(mixed $answer = null): void
    {
        $this->dialog()->answer($answer);
    }

    /**
     * Closes the dialog this view is in, with nothing answered.
     */
    public function cancelDialog(): void
    {
        $this->dialog()->cancel();
    }

    private function dialog(): Dialog
    {
        return $this->mount?->dialog ?? throw new ViewException(static::class.' is not in a dialog.');
    }

    /**
     * The person's clipboard. Read it only as a paste is carried out, never to tell whether one could be.
     */
    public function clipboard(): Clipboard
    {
        return $this->kit()->clipboard();
    }

    /**
     * Opens a menu at a point of one of the view's primitives, in points from its upper-left corner.
     *
     * @param string $on the primitive's name, or the end of its path when others share the name: "left.stage"
     * @param (Closure(\Surface\Contracts\Toolkits\Mail\Menus\ContextMenuClosed): void)|null $answered called once the menu has closed
     */
    public function contextMenu(Menu $menu, string $on, float $x, float $y, ?Closure $answered = null): void
    {
        $this->kit()->contextMenu($this->primitive($on), $menu, $x, $y, $answered);
    }

    private function primitive(string $name): TKPrimitive
    {
        $content = $this->mount?->dialog?->content() ?? $this->kit()->content();
        $found = $content instanceof TKPrimitive ? self::ending($content, ".{$name}") : [];

        return match (count($found)) {
            0 => throw new ViewException(static::class." has no primitive [{$name}] in its window."),
            1 => $found[0],
            default => throw new ViewException(
                static::class." has more than one primitive [{$name}]: ".implode(', ', array_map(static fn (TKPrimitive $one): string => $one->path(), $found)).'.',
            ),
        };
    }

    /**
     * @return list<TKPrimitive> the primitive and those inside it whose path ends so
     */
    private static function ending(TKPrimitive $primitive, string $end): array
    {
        $found = str_ends_with(".{$primitive->path()}", $end) ? [$primitive] : [];

        foreach ($primitive instanceof TKPrimitiveGroup ? $primitive->children() : [] as $child) {
            array_push($found, ...self::ending($child, $end));
        }

        return $found;
    }

    public function navigator(): object
    {
        return $this->mount?->navigator ?? throw new ViewException(static::class.' is not mounted with a navigator.');
    }

    public function refresh(): void
    {
        if (!is_null($refresh = $this->mount?->refresh)) {
            $refresh();
        }
    }

    public function mountedIn(?Mount $mount): static
    {
        $this->mount = $mount;

        return $this;
    }

    public function menu(MenuBar $bar): MenuBar
    {
        return $bar;
    }

    public static function make(mixed ...$props): ComponentElement
    {
        return new ComponentElement(static::class, $props);
    }

    /**
     * @param array<string, mixed> $props
     */
    public function assign(array $props): static
    {
        $settable = self::settable(static::class);

        foreach ($props as $name => $value) {
            if (!in_array($name, $settable, true)) {
                $known = $settable === [] ? 'it has none' : 'it has '.implode(', ', $settable);
                throw new ViewException(static::class." has no public property [{$name}] to set: {$known}.");
            }

            $this->{$name} = $value;
        }

        return $this;
    }

    /**
     * @return list<string>
     */
    private static function settable(string $class): array
    {
        $properties = (new ReflectionClass($class))->getProperties(ReflectionProperty::IS_PUBLIC);

        return array_values(array_map(
            static fn(ReflectionProperty $p): string => $p->getName(),
            array_filter($properties, static fn(ReflectionProperty $p): bool => !$p->isStatic()),
        ));
    }
}
