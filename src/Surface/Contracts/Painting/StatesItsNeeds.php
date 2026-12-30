<?php

namespace Surface\Contracts\Painting;

interface StatesItsNeeds
{
    /** @return list<string> */
    public function needs(): array;

    /** A diagnostic suitable for display, or null if the library can start. */
    public function unmet(): ?string;
}
