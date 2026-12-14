<?php

namespace Surface\Toolkits\Views;

use Closure;
use ReflectionClass;
use ReflectionProperty;
use Surface\Toolkits\Menus\MenuBar;
use Surface\Toolkits\Views\Elements\Element;
use Surface\Toolkits\Views\Elements\ComponentElement;
use Surface\Contracts\Toolkits\Dialogs\Alert;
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

    public function alert(Alert $alert, Closure $answered): void
    {
        $this->kit()->alert($alert, $answered);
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
