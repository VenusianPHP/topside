<?php

namespace Surface\Contracts\Targets;

/** The news a target tells. */
interface TargetListener
{
    /** A frame can be taken now. $time is the frame's own time: the tick of the target's clock it is drawn for, in seconds, on a clock that only runs forward. */
    public function due(float $time): void;

    /** Its size, its scale or what it lends changed. */
    public function resized(): void;

    /** It went away. Nothing is asked of it again. */
    public function gone(): void;
}
