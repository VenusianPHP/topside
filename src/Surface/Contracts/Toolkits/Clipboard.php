<?php

namespace Surface\Contracts\Toolkits;

/**
 * The text on the person's clipboard, which every application shares.
 *
 * Read it only as a paste is carried out: a system may ask the person before it lets a program read what
 * another one copied. So there is no question here whether text is available. A command that pastes stays
 * enabled while what has the focus can take text, and does nothing when there is none.
 */
interface Clipboard
{
    /**
     * Puts text on the clipboard in place of all that was on it.
     *
     * @param string $text in UTF-8
     * @return bool false when it could not be put there
     */
    public function writeText(string $text): bool;

    /**
     * The text on the clipboard, or null when it holds none or the system would not let it be read.
     */
    public function readText(): ?string;
}
