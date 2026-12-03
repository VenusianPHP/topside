<?php

namespace Venusian\Topside\Tests\Fakes\Gpu;

use Surface\Gpu\BufferSpec;
use Surface\Gpu\ShaderCode;
use Surface\Gpu\SamplerSpec;
use Surface\Gpu\TextureSpec;
use Surface\Gpu\PipelineSpec;
use Surface\Engines\PixelMemory;
use Surface\Contracts\Gpu\Buffer;
use Surface\Contracts\Gpu\Device;
use Surface\Contracts\Gpu\Shader;
use Surface\Contracts\Gpu\Feature;
use Surface\Contracts\Gpu\Sampler;
use Surface\Contracts\Gpu\Texture;
use Surface\Contracts\Gpu\Commands;
use Surface\Contracts\Gpu\Pipeline;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Contracts\Gpu\GpuException;
use Surface\Contracts\Gpu\TextureFormat;

/**
 * A device of the suite's own: it takes the language 'fake', refuses a source whose code is 'refuse', makes pipelines
 * of one sample, renders RGBA8 and DEPTH_STENCIL, reads nothing back, and records each thing it is asked as a line in
 * $asked.
 */
class FakeDevice implements Device
{
    /** @var list<string> */
    public array $asked = [];

    public function supports(Feature $feature): bool
    {
        return false;
    }

    public function renders(TextureFormat $format): bool
    {
        return $format !== TextureFormat::BGRA8;
    }

    public function samples(TextureFormat $format): int
    {
        return 1;
    }

    public function reads(TextureFormat $format, FormatSpec $memory): bool
    {
        return false;
    }

    public function languages(): array
    {
        return ['fake'];
    }

    public function texture(TextureSpec $spec): Texture
    {
        if (! $this->renders($spec->format)) {
            throw GpuException::textureNotMade($spec, 'the fake device renders RGBA8 and DEPTH_STENCIL only.');
        }
        $this->asked[] = "texture {$spec->width}x{$spec->height}";

        return new FakeTexture($this, $spec->width, $spec->height, $spec->format, $spec->samples);
    }

    public function buffer(BufferSpec $spec): Buffer
    {
        $this->asked[] = "buffer {$spec->length}";

        return new FakeBuffer($spec->length);
    }

    public function sampler(SamplerSpec $spec): Sampler
    {
        $this->asked[] = 'sampler';

        return new FakeHandle();
    }

    public function shader(ShaderCode $code): Shader
    {
        if (! array_intersect($code->languages(), $this->languages())) {
            throw GpuException::noLanguage($code->languages(), $this->languages());
        }
        $source = $code->sources['fake'];
        if ($source->code === 'refuse') {
            throw GpuException::shaderRefused("the fake device refuses '{$source->entryPoint}'.");
        }
        $this->asked[] = "shader {$source->entryPoint}";

        return new FakeHandle();
    }

    public function pipeline(PipelineSpec $spec): Pipeline
    {
        if ($spec->samples > $this->samples($spec->format)) {
            throw GpuException::pipelineRefused("the fake device draws {$this->samples($spec->format)} sample, not {$spec->samples}.");
        }
        $this->asked[] = 'pipeline';

        return new FakePipeline($spec);
    }

    public function commands(): Commands
    {
        return new FakeCommands($this);
    }

    public function read(Texture $texture, FormatSpec $format): PixelMemory
    {
        throw GpuException::formatNotRead($texture->format(), $format);
    }
}
