<?php

namespace Venusian\Topside\Tests\Fakes\Gpu;

use Surface\Gpu\PassSpec;
use InvalidArgumentException;
use Surface\Contracts\Gpu\Buffer;
use Surface\Contracts\Gpu\Sampler;
use Surface\Contracts\Gpu\Texture;
use Surface\Contracts\Gpu\Pipeline;
use Surface\Contracts\Gpu\RenderPass;
use Surface\Contracts\Gpu\IndexFormat;
use Surface\Contracts\Gpu\ShaderStage;
use Surface\Contracts\Gpu\GpuException;

/**
 * A render pass of the fake device's: each call is a line in the device's $asked. It refuses a pipeline for a pass of
 * another shape and a stencil reference outside a byte, and cuts a scissor to the target.
 */
class FakeRenderPass implements RenderPass
{
    public function __construct(
        protected readonly FakeDevice $device,
        protected readonly PassSpec $spec,
    ) {}

    public function pipeline(Pipeline $pipeline): void
    {
        /** @var FakePipeline $pipeline */
        $wanted = $pipeline->spec;
        $color = $this->spec->color;
        if ($wanted->format !== $color->format()) {
            throw GpuException::pipelineNotForPass('color format', $wanted->format->name, $color->format()->name);
        }
        $samples = $color instanceof FakeTexture ? $color->samples : 1;
        if ($wanted->samples !== $samples) {
            throw GpuException::pipelineNotForPass('sample count', (string) $wanted->samples, (string) $samples);
        }
        if (is_null($wanted->stencil) !== is_null($this->spec->stencil)) {
            throw GpuException::pipelineNotForPass('stencil target', is_null($wanted->stencil) ? 'none' : 'one', is_null($this->spec->stencil) ? 'none' : 'one');
        }
        $this->device->asked[] = 'pipeline bound';
    }

    public function viewport(float $x, float $y, float $width, float $height): void
    {
        $this->device->asked[] = "viewport {$x} {$y} {$width} {$height}";
    }

    public function scissor(int $x, int $y, int $width, int $height): void
    {
        [$targetWidth, $targetHeight] = $this->spec->color->size();
        $left = max(0, $x);
        $top = max(0, $y);
        $right = min($targetWidth, $x + $width);
        $bottom = min($targetHeight, $y + $height);
        $this->device->asked[] = 'scissor '.$left.' '.$top.' '.max(0, $right - $left).' '.max(0, $bottom - $top);
    }

    public function stencilReference(int $reference): void
    {
        if ($reference < 0 || $reference > 0xFF) {
            throw new InvalidArgumentException("A stencil reference is 0 to 255, got {$reference}.");
        }
        $this->device->asked[] = "stencil reference {$reference}";
    }

    public function vertices(int $slot, Buffer $buffer, int $offset = 0): void
    {
        $this->device->asked[] = "vertices {$slot} at {$offset}";
    }

    public function indices(Buffer $buffer, IndexFormat $format, int $offset = 0): void
    {
        $this->device->asked[] = "indices {$format->name} at {$offset}";
    }

    public function textures(ShaderStage $stage, int $slot, Texture $texture, Sampler $sampler): void
    {
        $this->device->asked[] = "texture {$stage->name} {$slot}";
    }

    public function uniforms(ShaderStage $stage, int $slot, string $values): void
    {
        $this->device->asked[] = "uniforms {$stage->name} {$slot} of ".strlen($values);
    }

    public function draw(int $vertices, int $instances = 1, int $firstVertex = 0): void
    {
        $this->device->asked[] = "draw {$vertices} x{$instances} from {$firstVertex}";
    }

    public function drawIndexed(int $indices, int $instances = 1, int $firstIndex = 0): void
    {
        $this->device->asked[] = "draw indexed {$indices} x{$instances} from {$firstIndex}";
    }

    public function end(): void
    {
        $this->device->asked[] = 'end';
    }
}
