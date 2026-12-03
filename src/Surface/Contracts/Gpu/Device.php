<?php

namespace Surface\Contracts\Gpu;

use Surface\Gpu\BufferSpec;
use Surface\Gpu\ShaderCode;
use Surface\Gpu\SamplerSpec;
use Surface\Gpu\TextureSpec;
use Surface\Gpu\PipelineSpec;
use Surface\Engines\PixelMemory;
use Surface\NutsAndBolts\FormatSpec;

/** One graphics card through one API: what it can do, what it makes, and the batches of work it runs. */
interface Device
{
    public function supports(Feature $feature): bool;

    /** Whether a texture of $format can be drawn into. Every device renders to RGBA8. */
    public function renders(TextureFormat $format): bool;

    /** The most samples a multisampled target of $format takes; 1 when it takes none. */
    public function samples(TextureFormat $format): int;

    /** Whether a texture of $format is read back in the byte order of $memory. */
    public function reads(TextureFormat $format, FormatSpec $memory): bool;

    /**
     * The names of the shading languages this device takes, the one it wants first. The names are the driver's.
     *
     * @return list<string>
     */
    public function languages(): array;

    /** @throws GpuException When the texture cannot be made. */
    public function texture(TextureSpec $spec): Texture;

    public function buffer(BufferSpec $spec): Buffer;

    public function sampler(SamplerSpec $spec): Sampler;

    /** @throws GpuException When the code is in none of this device's languages, or the card refuses it. */
    public function shader(ShaderCode $code): Shader;

    /**
     * A pipeline for the shape of pass it states, made now, so code the card refuses is refused here.
     *
     * @throws GpuException When the card refuses the pipeline.
     */
    public function pipeline(PipelineSpec $spec): Pipeline;

    /** A new batch of work. */
    public function commands(): Commands;

    /**
     * The texture's pixels, top row first, in memory the driver's library allocates and keeps mapped while the
     * PixelMemory's owner lives. The PixelMemory states $format, the alpha kind included.
     *
     * @throws GpuException When the texture is of another device, or is not read in $format's byte order.
     */
    public function read(Texture $texture, FormatSpec $format): PixelMemory;
}
