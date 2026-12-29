<?php

namespace Surface\Core\Shells;

use Surface\Input\Input;
use Surface\Contracts\Windowing\Exceptions\WindowingException;
use Surface\Contracts\Windowing\WindowBridge;
use Surface\Contracts\Windowing\MixedFunctionWindow;
use Surface\Contracts\Windowing\NativeWindow;
use Surface\Contracts\Toolkits\ToolkitWindowFactory;
use Surface\Contracts\Toolkits\Exceptions\ToolkitException;
use Surface\Contracts\Windowing\Appearance;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Windowing\WindowPlace;
use Surface\Toolkits\Navigation\Navigator;
use Surface\Toolkits\ToolkitBridgeRepository;
use Surface\Toolkits\ToolkitLibraryConnectionBridge;

class ToolkitShell extends WindowedShell
{
    protected function getEngine(): ?string
    {
        return $this->app['config']['ui-toolkits.default'];
    }

    protected function bridgeOnline(WindowBridge $bridge): void
    {
        if(!($bridge instanceof ToolkitWindowFactory))
        {
            $bridge_class = $bridge::class;
            throw new ToolkitException("{$bridge_class} cannot factory a window that supports UI toolkit engines.");
        }

    }

    protected function primaryWindowProvisioned(NativeWindow $window): void
    {
        if(!($window instanceof MixedFunctionWindow))
        {
            $window_class = $window::class;
            throw new ToolkitException("{$window_class} cannot hold UI toolkit widgets.");
        }

        $configured = $this->app['config']['ui-toolkits.window'] ?? [];
        $options = new WindowOptions(
            title: (string) ($configured['title'] ?? ''),
            width: (int) ($configured['width'] ?? 1024),
            height: (int) ($configured['height'] ?? 768),
            bordered: (bool) ($configured['bordered'] ?? true),
            resizable: (bool) ($configured['resizable'] ?? true),
            place: isset($configured['x'], $configured['y']) ? new WindowPlace((int) $configured['x'], (int) $configured['y']) : null,
        );
        $appearance = $this->appearance($configured['appearance'] ?? Appearance::SYSTEM);

        if($window->open($options))
        {
            /** @var ToolkitBridgeRepository $bridge_repo */
            if($bridge_repo = $this->app->make(ToolkitBridgeRepository::class))
            {
                /** @var ToolkitLibraryConnectionBridge $tk_bridge */
                $tk_bridge = $bridge_repo->forWindow($window);

                // What a person does in the window is posted as mail: on the loop it is delivered as signals.
                $tk_bridge->mailbox()->attachLoop($this->app['event-loop']);

                // inject the $window into thr $bridge->kit($method) to enable routing in the window
                $kit = $tk_bridge->kit($window);
                $kit->setAppearance($appearance);
                // The Kit takes the default menu bar at config.ui-toolkits.menus.default as it is made.
                $this->app->make(Navigator::class)->attach($kit);
                // Keys and the pointer are seen beside the widgets, which still get every one.
                Input::watch($window);
                $this->askConfiguredMode($window, $configured);
            }
            else
            {
                throw new WindowingException("ToolkitLibraryConnectionBridge could not be acquired.");
            }

        }
        else
        {
            throw new WindowingException("Window could not be opened.");
        }
    }

    /**
     * An appearance as config gives it: by its name, or the case itself.
     */
    private function appearance(Appearance|string $configured): Appearance
    {
        $results = ($configured instanceof Appearance) ? $configured : Appearance::tryFrom($configured);

        if(is_null($results))
        {
            $names = implode(', ', array_column(Appearance::cases(), 'value'));
            throw new ToolkitException("config.ui-toolkits.window.appearance is [{$configured}]; it is one of {$names}.");
        }

        return $results;
    }

    protected function primaryWindowReleased(NativeWindow $window): void
    {
        if($window instanceof MixedFunctionWindow)
        {
            $this->app->make(ToolkitBridgeRepository::class)->forWindow($window)?->mailbox()->detachLoop();
        }
    }
}
