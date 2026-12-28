<?php

namespace Surface\Core\Console;

use Surface\Core\Kernels\DisplayApplication;
use Surface\Core\Kernels\WindowedMVCApplication;
use Surface\Core\Kernels\WindowStageApplication;
use Surface\Core\Shells\ActorStageShell;
use Surface\Core\Shells\MappedDisplayShell;
use Surface\Core\Shells\ToolkitShell;
use Surface\Core\Shells\WiredPanelShell;
use Voyager\Core\ApplicationKernel;

/**
 * How an application presents itself: the value of main.presentation.mode, and what topside:install's
 * --mode takes. Each names the kernel the main application extends and the shells it runs on.
 */
enum Presentation: string
{
    case TOOLKIT = 'toolkit';
    case STAGED = 'staged';
    case MAPPED = 'mapped';
    case PANEL = 'panel';

    /**
     * The kernel the main application extends.
     *
     * @return class-string<ApplicationKernel>
     */
    public function kernel(): string
    {
        return match ($this) {
            self::TOOLKIT => WindowedMVCApplication::class,
            self::STAGED => WindowStageApplication::class,
            self::MAPPED, self::PANEL => DisplayApplication::class,
        };
    }

    /**
     * The shells the application's shell provider maps for this kernel, by mode. A display
     * application runs mapped on one machine and on a wired panel on another, so it gets both.
     *
     * @return array<string, class-string>
     */
    public function shells(): array
    {
        return match ($this) {
            self::TOOLKIT => [self::TOOLKIT->value => ToolkitShell::class],
            self::STAGED => [self::STAGED->value => ActorStageShell::class],
            self::MAPPED, self::PANEL => [
                self::MAPPED->value => MappedDisplayShell::class,
                self::PANEL->value => WiredPanelShell::class,
            ],
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::TOOLKIT => 'windows of native widgets, with views, routes and controllers',
            self::STAGED => 'one window whose whole content the application draws',
            self::MAPPED => 'a display with no window system, mapped into memory',
            self::PANEL => 'a panel wired to the board',
        };
    }

    /**
     * The mode of this name, or null.
     */
    public static function named(string $name): ?self
    {
        return self::tryFrom(strtolower($name));
    }

    /**
     * Every mode's name, for a message.
     */
    public static function names(): string
    {
        return implode(', ', array_map(fn (self $mode): string => $mode->value, self::cases()));
    }
}
