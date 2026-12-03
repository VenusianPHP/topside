<?php

namespace Venusian\Topside\Tests\Fakes\Gpu;

use Surface\Gpu\PassSpec;
use Surface\Contracts\Gpu\CopyPass;
use Surface\Contracts\Gpu\Commands;
use Surface\Contracts\Gpu\RenderPass;

/** A batch of the fake device's: its passes record into the device. */
class FakeCommands implements Commands
{
    public function __construct(protected readonly FakeDevice $device) {}

    public function render(PassSpec $spec): RenderPass
    {
        $this->device->asked[] = "render {$spec->load->name}";

        return new FakeRenderPass($this->device, $spec);
    }

    public function copy(): CopyPass
    {
        $this->device->asked[] = 'copy';

        return new FakeCopyPass($this->device);
    }

    public function submit(): void
    {
        $this->device->asked[] = 'submit';
    }
}
