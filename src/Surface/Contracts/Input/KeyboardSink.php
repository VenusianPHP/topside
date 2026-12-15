<?php

namespace Surface\Contracts\Input;

/**
 * Where a keyboard driver hands what its library reported. A driver calls it as the library tells
 * it, keeps no state, and posts no mail: the sink does both.
 */
interface KeyboardSink
{
    /**
     * @param bool|null $repeat whether the library says the press repeats a key held down; null from a
     *                          library that does not say, and then a press of a key already held is one
     */
    public function key(Key $key, bool $down, Modifiers $modifiers, ?bool $repeat = null): void;

    /**
     * Text a person typed, as the library composed it; an empty string is nothing.
     */
    public function text(string $text): void;
}
