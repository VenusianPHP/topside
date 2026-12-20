<?php

namespace Surface\Contracts\Painting\Shading;

use Closure;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\Commands\Image;
use Surface\Contracts\Drawing\Commands\BlendMode;

/**
 * Implemented by painters that draw with a shader of the caller's own: one with no role, whose inputs
 * the caller states. Every call is made between begin() and end(), on the painter where it runs. The
 * caller's shader does its own transform and clipping.
 */
interface DrawsMeshes
{
    /**
     * Uploads packed data in the caller's layout; null, with the reason logged, when the layout does
     * not fit its stride or the data is not whole records.
     */
    public function mesh(string $data, VertexLayout $layout): ?Mesh;

    /**
     * Draws with a loaded shader that has no role. A mesh that steps by vertex is drawn as $vertices
     * of its records. With a mesh that steps by instance, or none, $vertices corners of a strip are
     * made for each instance and the shader places them by their index.
     *
     * @param string $values the shader's own block of values, packed as the shader lays it out
     * @param array<int, Image|Texture> $textures by the binding the shader reads each at
     * @return bool false, with the reason logged, outside a frame and for a shader that is not loaded
     */
    public function draw(
        string $shader,
        ?Mesh $mesh,
        int $vertices,
        int $instances = 1,
        string $values = '',
        array $textures = [],
        BlendMode $blend = BlendMode::NORMAL,
    ): bool;

    /**
     * The frame drawn so far, as a texture, for a draw that reads what lies behind it. With areas, in
     * pixels, only they are copied and the rest keeps what the frame's earlier captures put there.
     */
    public function capture(Rect ...$areas): ?Texture;

    /**
     * A target of the painter's own, in pixels, kept until the painter's target is released.
     */
    public function offscreen(int $width, int $height): ?Texture;

    /**
     * Runs $draw with every draw going into $target, then returns to the frame.
     *
     * @param Closure(): mixed $draw
     */
    public function into(Texture $target, Closure $draw): bool;
}
