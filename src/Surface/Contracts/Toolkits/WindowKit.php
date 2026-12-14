<?php

namespace Surface\Contracts\Toolkits;

use Closure;
use Surface\Contracts\Toolkits\Dialogs\Alert;
use Surface\Contracts\Toolkits\Dialogs\SaveRequest;
use Surface\Contracts\Toolkits\Menus\MenuDefinition;
use Surface\Contracts\Windowing\MixedFunctionWindow;

interface WindowKit
{
    public function name(): string;

    public function window(): MixedFunctionWindow;

    public function bridge(): ToolkitBridge;

    public function api(): ToolkitLibrary;

    public function mailbox(): Mailbox;

    public function attached(): bool;

    public function menu(): ?MenuDefinition;

    public function gainedFocus(): void;

    public function lostFocus(): void;

    public function mountContent(mixed $content): static;

    public function unmountContent(): static;

    public function content(): mixed;

    public function post(object $mail): void;

    public function postLatest(string $key, object $mail): void;

    public function onSettle(Closure $callback): void;

    /**
     * Removes a callback registered with onSettle(), for a primitive that is removed while its window
     * stays open.
     */
    public function forgetSettle(Closure $callback): void;

    public function settle(): void;

    public function setTitle(string $title): static;

    public function confirmClose(bool $confirm = true): static;

    public function browse(string $url): bool;

    public function saveFile(SaveRequest $request, Closure $answered): void;

    public function alert(Alert $alert, Closure $answered): void;
}
