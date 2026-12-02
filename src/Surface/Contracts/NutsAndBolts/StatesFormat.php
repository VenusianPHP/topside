<?php

namespace Surface\Contracts\NutsAndBolts;

use Surface\NutsAndBolts\FormatSpec;

/** Something that takes its pixel bytes in one format and says which. */
interface StatesFormat
{
    /** The pixel format this takes its bytes in. */
    public function formatSpec(): FormatSpec;
}
