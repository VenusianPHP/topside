<?php

namespace Surface\Toolkits\Views;

use Closure;
use Throwable;
use Voyager\Contracts\Core\FrameworkCore;
use Surface\Toolkits\Views\Elements\Element;
use Surface\Toolkits\Views\Elements\Children;
use Surface\Toolkits\Views\Elements\ComponentElement;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;
use Surface\Contracts\Toolkits\Exceptions\UnregisteredPrimitiveException;
use Surface\Contracts\Toolkits\Exceptions\ViewException;
use Surface\Toolkits\ToolkitLibraryConnectionBridge;

/**
 * Reconciles a list of Elements against the live TKPrimitive children of a container,
 * matching by key or positional slot and patching only what changed.
 */
final class Mounter
{
    private Closure $make;

    /** @var array<string, true> */
    private array $loggedUnregistered = [];

    /**
     * @param (Closure(class-string<Component>): Component)|null $make
     */
    public function __construct(
        ?FrameworkCore $app = null,
        ?Closure $make = null,
        private readonly ?Mount $mount = null,
    ) {
        $this->make = $make ?? static function (string $class) use ($app): Component {
            return is_null($app) ? new $class() : $app->make($class);
        };
    }

    /**
     * @param list<Element|null> $elements
     */
    public function reconcile(Mounted $parent, array $elements): void
    {
        $group = $parent->primitive;
        if (array_filter($elements) !== [] && !$group instanceof TKPrimitiveGroup) {
            throw new ViewException("[{$group->path()}] holds no children.");
        }

        [$keyed, $unkeyed] = $this->index($parent->children);

        /** @var list<array{Element, ?Mounted, ?int}> */
        $wanted = [];
        $leftover = [];
        $slot = 0;
        $seen = [];

        foreach ($elements as $element) {
            if (is_null($element)) {
                $slot++;
                continue;
            }

            $key = $element->keyed();
            if (!is_null($key)) {
                if (isset($seen[$key])) {
                    throw new ViewException("Two children of [{$group->path()}] share key [{$key}].");
                }
                $seen[$key] = true;
                $candidate = $keyed[$key] ?? null;
                unset($keyed[$key]);
                $at = null;
            } else {
                $at = $slot++;
                $candidate = $unkeyed[$at] ?? null;
                unset($unkeyed[$at]);
            }

            if (!is_null($candidate) && !$candidate->element->sameShape($element)) {
                $leftover[] = $candidate;
                $candidate = null;
            }

            $wanted[] = [$element, $candidate, $at];
        }

        foreach ([...$leftover, ...array_values($keyed), ...array_values($unkeyed)] as $gone) {
            if (!$gone->primitive->isRemoved()) {
                $gone->primitive->remove();
            }
        }

        $children = [];
        try {
            foreach ($wanted as [$element, $node, $at]) {
                try {
                    $node = match (true) {
                        is_null($node) => $this->buildNode($parent, $element),
                        $element instanceof ComponentElement => $this->renderAgain($parent, $node, $element),
                        default => $this->patch($node, $element),
                    };
                } catch (UnregisteredPrimitiveException $e) {
                    $this->handleUnregistered($parent, $element, $e);
                    continue;
                }
                $node->slot = $at;

                /** @var TKPrimitiveGroup $group */
                $index = count($children);
                if (array_search($node->primitive, $group->children(), true) !== $index) {
                    $node->primitive->moveTo($index);
                }

                $children[] = $node;
            }
        } finally {
            $unreached = array_filter(
                array_column(array_slice($wanted, count($children)), 1),
                static fn(?Mounted $node): bool => !is_null($node) && !$node->primitive->isRemoved(),
            );
            $parent->children = [...$children, ...array_values($unreached)];
        }
    }

    /**
     * @return array<string, array<string, Closure>>
     */
    public function handlers(Mounted $node): array
    {
        $handlers = [];

        foreach ($node->children as $child) {
            $found = $child->described()->handlers();
            if ($found !== []) {
                $handlers[$child->primitive->uuid()] = $found;
            }
            $handlers += $this->handlers($child);
        }

        return $handlers;
    }

    private function patch(Mounted $node, Element $element): Mounted
    {
        $before = $node->element;
        $element->apply($node->primitive, $before);
        $node->element = $element;
        $this->reconcile($node, $element->children());
        $element->completed($node->primitive, $before);

        return $node;
    }

    private function buildNode(Mounted $parent, Element $element): Mounted
    {
        if (!$element instanceof ComponentElement) {
            $node = new Mounted($this->buildPrimitive($parent, $element, $element), $element);

            return $this->fillOrRemove($node, $element);
        }

        $component = $this->component($element);
        [$root, $inner] = $this->describe($component, $element);

        $node = new Mounted($this->buildPrimitive($parent, $element, $root), $element);
        $node->component = $component;
        $node->inner = $inner;
        $node->rendered = $root;

        return $this->fillOrRemove($node, $root);
    }

    private function fillOrRemove(Mounted $node, Element $described): Mounted
    {
        try {
            $this->reconcile($node, $described->children());
            $described->completed($node->primitive, null);
        } catch (Throwable $e) {
            if (!$node->primitive->isRemoved()) {
                $node->primitive->remove();
            }
            throw $e;
        }

        // The view is new and its content is built: one that is on show plays its appear.
        if ($node->primitive->isVisible()) {
            $node->primitive->playAppear();
        }

        return $node;
    }

    private function renderAgain(Mounted $parent, Mounted $node, ComponentElement $element): Mounted
    {
        $node->component->assign($element->assigned());
        [$root, $inner] = $this->describe($node->component, $element, $node->inner);
        $node->inner = $inner;

        $before = $node->rendered;
        if ($root->sameShape($before)) {
            $root->apply($node->primitive, $before);
        } else {
            $node->primitive->remove();
            $node->children = [];
            $node->serial = 0;
            $node->primitive = $this->buildPrimitive($parent, $element, $root);
            $rebuilt = true;
        }

        $node->element = $element;
        $node->rendered = $root;
        $this->reconcile($node, $root->children());
        $root->completed($node->primitive, ($rebuilt ?? false) ? null : $before);

        if (($rebuilt ?? false) && $node->primitive->isVisible()) {
            $node->primitive->playAppear();
        }

        return $node;
    }

    private function buildPrimitive(Mounted $parent, Element $element, Element $described): TKPrimitive
    {
        /** @var TKPrimitiveGroup $group */
        $group = $parent->primitive;
        $name = $element->named() ?? $described->named() ?? $described->kind().(++$parent->serial);

        $primitive = $described->build($group, $name);
        $described->apply($primitive, null);

        return $primitive;
    }

    /**
     * @param list<Component> $kept
     * @return array{Element, list<Component>}
     */
    private function describe(Component $component, ComponentElement $element, array $kept = []): array
    {
        $root = $this->rendered($component, $element);
        $inner = [];

        while ($root instanceof ComponentElement) {
            $same = $kept[count($inner)] ?? null;
            if (!is_null($same) && $same::class === $root->class) {
                $next = $same->assign($root->assigned());
            } else {
                $next = $this->component($root);
                $kept = [];
            }
            $inner[] = $next;
            $root = $this->rendered($next, $root);
        }

        return [$root, $inner];
    }

    private function rendered(Component $component, ComponentElement $element): Element
    {
        $root = $component->render();
        if ($root instanceof Children) {
            throw new ViewException($component::class.'::render() cannot return Children::slot() directly.');
        }

        $root->inherit($element);
        $slot = $element->slot();
        $filled = $root->fillSlot($slot);

        if (!$filled && array_filter($slot) !== []) {
            throw new ViewException('Component ['.$component::class.'] has no <Children /> slot to receive children.');
        }

        return $root;
    }

    private function component(ComponentElement $element): Component
    {
        return ($this->make)($element->class)->mountedIn($this->mount)->assign($element->assigned());
    }

    private function handleUnregistered(Mounted $parent, Element $element, UnregisteredPrimitiveException $e): void
    {
        $key = $e->toolkit.':'.$e->contract;
        if (!isset($this->loggedUnregistered[$key])) {
            $this->loggedUnregistered[$key] = true;
            $bridge = $parent->primitive->kit()->bridge();
            if ($bridge instanceof ToolkitLibraryConnectionBridge) {
                $bridge->logFailure($e->getMessage());
            }
        }

        $failed = $element->handlers()['failed'] ?? null;
        if (!is_null($failed)) {
            $failed($e->getMessage());
        }
    }

    /**
     * @param list<Mounted> $children
     * @return array{array<string|int, Mounted>, array<int, Mounted>}
     */
    private function index(array $children): array
    {
        $keyed = [];
        $unkeyed = [];

        foreach ($children as $child) {
            $key = $child->element->keyed();
            is_null($key) ? $unkeyed[$child->slot] = $child : $keyed[$key] = $child;
        }

        return [$keyed, $unkeyed];
    }
}
