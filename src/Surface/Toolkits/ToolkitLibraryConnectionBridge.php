<?php

namespace Surface\Toolkits;

use SplObjectStorage;
use Voyager\Contracts\Core\FrameworkCore;
use Surface\Toolkits\Menus\MenuCoordinator;
use Surface\Contracts\Toolkits\ToolkitBridge;
use Surface\Contracts\Toolkits\Menus\NativeMenuBar;
use Surface\Contracts\Windowing\MixedFunctionWindow;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;

abstract class ToolkitLibraryConnectionBridge implements ToolkitBridge
{
    protected ?ToolkitAPI $api = null;

    /** @var array<class-string, class-string> */
    protected array $primitives = [];

    protected ToolkitMailbox $mailbox;

    /** @var SplObjectStorage<MixedFunctionWindow, Kit> */
    protected SplObjectStorage $kits;

    protected MenuCoordinator $menuCoordinator;

    public function __construct(
        protected FrameworkCore $app,
        ?ToolkitMailbox $mailbox = null,
        ?bool $mac = null,
    ) {
        $this->mailbox = $mailbox ?? new ToolkitMailbox();
        $this->kits = new SplObjectStorage();
        $this->menuCoordinator = new MenuCoordinator($app, $this, $this->mailbox, $mac);
        $this->wireAPILibrary();
        $this->registerPrimitives();
    }

    abstract protected function wireAPILibrary(): void;

    protected function registerPrimitives(): void {}

    public function api(): ToolkitAPI
    {
        return $this->api;
    }

    public function mailbox(): ToolkitMailbox
    {
        return $this->mailbox;
    }

    public function menuCoordinator(): MenuCoordinator
    {
        return $this->menuCoordinator;
    }

    /**
     * Builds a native menu bar for a live HYBRID window, or null for the macOS unfocused fallback bar.
     */
    public function makeMenuBar(?MixedFunctionWindow $window = null): ?NativeMenuBar
    {
        return null;
    }

    /**
     * @param class-string $contract
     * @return class-string|null
     */
    public function primitiveFor(string $contract): ?string
    {
        return $this->primitives[$contract] ?? null;
    }

    /**
     * @param class-string $contract
     * @param class-string $class
     */
    public function registerPrimitive(string $contract, string $class): static
    {
        $this->primitives[$contract] = $class;

        return $this;
    }

    /**
     * @return array<class-string, class-string>
     */
    public function primitives(): array
    {
        return $this->primitives;
    }

    public function kit(MixedFunctionWindow $window): ?Kit
    {
        $status = $window->status();

        if ($status !== ProvisioningStatus::HYBRID) {
            $reason = strtolower($status->name);
            $this->logFailure("Toolkit [{$this->toolkit()}] did not attach a Kit to window [{$window->name()}]: it is {$reason}.");

            return null;
        }

        if ($window->toolkit() !== $this->toolkit()) {
            $this->logFailure(
                "Toolkit [{$this->toolkit()}] did not attach a Kit to window [{$window->name()}]: window belongs to [{$window->toolkit()}].",
            );

            return null;
        }

        if ($this->kits->offsetExists($window)) {
            return $this->kits[$window];
        }

        $kit = $this->makeKit($window);
        $this->kits[$window] = $kit;

        return $kit;
    }

    /**
     * Releases the bridge's reference to a window's Kit once it detaches on beforeClose.
     *
     * @internal
     */
    public function forgetKit(MixedFunctionWindow $window): void
    {
        if ($this->kits->offsetExists($window)) {
            $this->kits->offsetUnset($window);
        }
    }

    protected function makeKit(MixedFunctionWindow $window): Kit
    {
        return new Kit($window, $this, $this->mailbox, $this->app);
    }

    /**
     * Logs why the toolkit bridge refused what was asked of it.
     *
     * @param array<string, mixed> $context
     */
    public function logFailure(string $message, array $context = []): void
    {
        if ($this->app->has('log')) {
            $this->app->make('log')->warning($message, $context);
        }
    }
}
