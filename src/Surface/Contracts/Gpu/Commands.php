<?php

namespace Surface\Contracts\Gpu;

use Surface\Gpu\PassSpec;

/** One batch of work: its passes, in order, run when it is submitted. */
interface Commands
{
    public function render(PassSpec $spec): RenderPass;

    public function copy(): CopyPass;

    /** Hands the batch to the card. */
    public function submit(): void;
}
