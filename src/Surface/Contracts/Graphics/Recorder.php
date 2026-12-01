<?php

namespace Surface\Contracts\Graphics;

use Closure;
use Surface\Contracts\NutsAndBolts\PathBuilder;
use Surface\Graphics\DrawList;

interface Recorder
{
    /** Record what $draw paints into a picture. @param Closure(Painter): void $draw */
    public function record(Closure $draw): Picture;

    public function group(): Group;

    /** An empty path kept the way this recorder keeps paths. */
    public function path(): PathBuilder;

    /** The draw list of the tree under $root: what an engine is handed. */
    public function list(Group $root): DrawList;
}