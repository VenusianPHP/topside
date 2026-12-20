<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * Implemented by painters that draw with shaders they are handed and hold none of their own. Sets
 * are loaded and unloaded at any time outside a frame; the last set loaded fills a role.
 */
interface TakesShaders
{
    /**
     * Compiles every shader of the set that is not compiled yet.
     *
     * @return bool false, with the reason logged, when one did not compile; the others are kept
     */
    public function load(ShaderSet $set): bool;

    /**
     * Compiles one shader of the set, so a caller can do something between two of them.
     */
    public function loadOne(ShaderSet $set, string $shader): bool;

    /**
     * Takes the set and compiles each of its shaders when a draw first needs it.
     */
    public function lazily(ShaderSet $set): bool;

    /**
     * The names of the set's shaders that are not compiled yet.
     *
     * @return list<string>
     */
    public function unloaded(ShaderSet $set): array;

    /**
     * Frees the set's shaders.
     *
     * @return bool false during a frame, and for a set that was never taken
     */
    public function unload(ShaderSet $set): bool;

    /**
     * The drawing jobs no set the painter holds has a shader for. A drawing command that needs one
     * draws nothing, and is logged once for each role.
     *
     * @return list<ShaderRole>
     */
    public function lacking(): array;
}
