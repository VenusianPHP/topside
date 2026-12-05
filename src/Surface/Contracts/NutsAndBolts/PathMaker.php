<?php

namespace Surface\Contracts\NutsAndBolts;

/**
 * What makes a path that belongs to no recording: a run's outline outlives every recording it is drawn in. The
 * component whose drivers hold path memory implements it and binds it under this contract's name.
 */
interface PathMaker
{
    /** An empty path that owns its memory. */
    public function path(): PathBuilder;
}
