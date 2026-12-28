<?php

namespace Surface\Contracts\Toolkits;

/**
 * The system's trash, from which the person can bring back what was put there.
 */
interface Trash
{
    /**
     * Whether the toolkit can put anything in the trash. A disk may still have none of its own, which put()
     * then says for what is on it.
     */
    public function available(): bool;

    /**
     * Moves a file, a link, or a folder with all that is in it to the trash. A link is moved itself, not
     * what it leads to.
     *
     * @param string $path an absolute path
     * @return string|null null when it is in the trash now; otherwise why it is not, in the system's words
     *                     where it gave any, and it is where it was
     */
    public function put(string $path): ?string;
}
