<?php

namespace Venusian\Topside\Tests\Fixtures\Windowing;

use Surface\Windowing\Window;
use Surface\Drawing\ShaderSurface;
use Surface\Contracts\Drawing\NativeHandle;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Drawing\SurfaceBacking;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\NativeHandleKind;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Windowing\MixedFunctionWindow;
use Surface\Contracts\Windowing\StateMachines\HybridWindowState;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Surface\Contracts\Windowing\StateMachines\StagedWindowState;

/**
 * A window whose library answers from fixed values: the geometry it measures, the backing it gives, and
 * the graphics API names it has a creation switch for. It counts the native windows it makes and closes.
 */
class TestWindow extends Window implements MixedFunctionWindow
{
    public SurfaceGeometry $measured;

    public ?SurfaceBacking $backing;

    /** @var array<int, string> */
    public array $apis = ['vulkan'];

    public string $toolkit = 'test';

    public mixed $native = null;

    public int $made = 0;

    public int $closed = 0;

    public function __construct(string $name, TestWindowBridge $bridge)
    {
        parent::__construct($name, $bridge);

        $this->measured = new SurfaceGeometry(1280, 960, 2.0);
        $this->backing = new SurfaceBacking(new NativeHandle(NativeHandleKind::COCOA_LAYER, 0x1000), new PixelMemory(0x2000, 5120));
    }

    public function toolkit(): string
    {
        return $this->toolkit;
    }

    public function nativeWindow(): mixed
    {
        return $this->status() === ProvisioningStatus::HYBRID ? $this->native : null;
    }

    public function stage(WindowOptions $options = new WindowOptions()): static
    {
        $refusal = $this->refusal($options);
        $surface = $this->drawingSurface();

        if($refusal)
        {
            $this->bridge->logFailure("Test window did not stage window [{$this->name}]: {$refusal}.");
        }
        elseif(($surface instanceof ShaderSurface) && !is_null($surface->api) && !in_array($surface->api, $this->apis, true))
        {
            $this->bridge->logFailure("Test window did not stage window [{$this->name}]: it has no creation switch for [{$surface->api}].");
        }
        else
        {
            $this->made++;

            if(!$this->provisioned(new StagedWindowState($surface)))
            {
                $this->closed++;
            }
        }

        return $this;
    }

    public function open(WindowOptions $options = new WindowOptions()): bool
    {
        $refusal = $this->refusal($options, true);

        if($refusal)
        {
            $this->bridge->logFailure("Test window did not open window [{$this->name}]: {$refusal}.");
        }
        else
        {
            $this->made++;
            $this->native = (object) ['id' => $this->made, 'name' => $this->name];
            $this->provisioned(new HybridWindowState());
        }

        return is_null($refusal);
    }

    public function close(): static
    {
        if($this->made > $this->closed)
        {
            $this->runBeforeClose();
            $this->closed++;
            $this->native = null;
            $this->unprovisioned();
        }

        return $this;
    }

    protected function measure(): SurfaceGeometry
    {
        return $this->measured;
    }

    protected function back(DrawingSurface $surface): ?SurfaceBacking
    {
        return $this->backing;
    }
}
