<?php

namespace Surface\Contracts\Painting\Shading;

use Closure;
use Surface\Contracts\Drawing\MemorySpan;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\Commands\Image;
use Surface\Contracts\Drawing\Commands\BlendMode;

/**
 * Implemented by painters that draw with a shader of the caller's own: one with no role, whose inputs
 * the caller states. Every call is made between begin() and end(), on the painter where it runs. The
 * caller's shader does its own transform and clipping, in the space clipSpace() answers.
 *
 * A draw with no state, no indices and bare textures is drawn as it always was: in the order the
 * draws are made, every triangle, with no depth.
 */
interface DrawsMeshes
{
    /**
     * Uploads packed data in the caller's layout; null, with the reason logged, when the layout does
     * not fit its stride or the data is not whole records. A span is uploaded from its address by the
     * painter's library, and is the caller's again once this returns.
     */
    public function mesh(string|MemorySpan $data, VertexLayout $layout): ?Mesh;

    /**
     * Uploads index data; null, with the reason logged, when it is not whole indices, and for a
     * painter whose library draws no indexed meshes.
     */
    public function indices(string|MemorySpan $data, IndexFormat $format): ?Indices;

    /**
     * Uploads whole numbers for a shader to read by element: $height rows of $width elements, filled
     * row by row. A span is uploaded from its address by the painter's library, and is the caller's
     * again once this returns. It is kept as a mesh is, until the painter is released. Null, with
     * each reason logged once, for a size below one or past the side the library reports, for bytes
     * that do not fill every row exactly, and for a painter whose library reads no data.
     */
    public function data(string|MemorySpan $bytes, DataFormat $format, int $width, int $height): ?Data;

    /**
     * Replaces a mesh's records, an index set's indices, or whole rows of data, from $first on. Nothing grows. It may be
     * called in a frame: the pass that is open is ended, and the next draw opens it again as it was.
     *
     * @return bool false, with the reason logged, for something this painter did not make, data that is
     *              not whole records or rows or runs past the end, and a painter whose library cannot
     */
    public function update(Mesh|Indices|Data $held, string|MemorySpan $data, int $first = 0): bool;

    /**
     * Draws with a loaded shader that has no role. A mesh that steps by vertex is drawn as $vertices
     * of its records. With a mesh that steps by instance, or none, $vertices corners of a strip are
     * made for each instance and the shader places them by their index.
     *
     * @param string $values the shader's own block of values, packed as the shader lays it out
     * With $indices, $vertices of them are drawn from $first, each naming a record of the mesh, which
     * steps by vertex.
     *
     * @param array<int, Image|Texture|TextureBinding|Buffer> $textures by the binding the shader reads each at;
     *        one given bare is read smooth and held at its edge. Data is read by element, whatever
     *        filter and spread it is given with. Both stages can read every texture. A buffer of a
     *        painter that Computes is read as the shader declares it, and is written by no draw
     * @param DrawState|null $state what the draw does with depth and facing; null is a draw as it always was
     * @return bool false, with the reason logged, outside a frame; for a shader that is not loaded; for
     *              a state that uses depth on a target with none, or that the painter's library does
     *              not read; and for indices with no mesh, a mesh that steps by instance, or a range
     *              past their end
     */
    public function draw(
        string $shader,
        ?Mesh $mesh,
        int $vertices,
        int $instances = 1,
        string $values = '',
        array $textures = [],
        BlendMode $blend = BlendMode::NORMAL,
        ?DrawState $state = null,
        ?Indices $indices = null,
        int $first = 0,
    ): bool;

    /**
     * The space the painter's library clips in.
     */
    public function clipSpace(): ClipSpace;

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
     * A target of the caller's own shape: its size, a format for each colour, depth, and samples.
     * Null, logged with the reason, for a shape the painter's library cannot make: a size it cannot
     * hold, no colour or more than it writes in one pass, more than one colour or depth that is read
     * with four samples, depth that is read without depth, or samples other than 1 or 4. Its shape is
     * the caller's and owes nothing to the frame's, so it is kept, as a mesh is, for as long as the
     * caller holds it or a texture of it, and until the painter is released: preparing the painter again, for a window that was resized or moved to another
     * display, leaves it as it is.
     */
    public function target(TargetShape $shape): ?Target;

    /**
     * Runs $draw with every draw going into $target, then returns to where draws went before. The
     * target is cleared first; with $keeps, what it holds is kept and drawn over. A draw inside that
     * tests or writes depth is refused when the target has none.
     *
     * @param Closure(): mixed $draw
     */
    public function into(Texture|Target $target, Closure $draw, bool $keeps = false): bool;
}
