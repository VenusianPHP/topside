<?php

namespace Surface\Contracts\Gpu;

/** A lent place a texture is presented into. */
interface SwapTarget
{
    /** The device whose textures this place can show. */
    public function device(): Device;

    /** The format a texture is presented in. */
    public function format(): TextureFormat;

    /**
     * Acquires the place's next image, copies the texture in on the card from its first texel of its first row, and
     * shows it. It never scales: the image keeps the size the place has, and the copy takes what fits. False, and
     * nothing shown or acquired, when the place has no image to give.
     *
     * @throws GpuException When the texture is of another device or another format, or an acquired image cannot be shown.
     */
    public function present(Texture $texture): bool;

    public function release(): void;
}
