<?php

namespace Surface\Contracts\Targets;

/** A target that says when a frame is due. One that is not paced is drawn when it is asked. */
interface Paced
{
    /** Asks for a frame. The target answers with one due() on its listener, when it can take a frame. Asking again before that asks nothing more. */
    public function await(): void;
}
