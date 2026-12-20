<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * A shader compiler whose output may be kept on disk for the next boot. One that does not implement
 * this is asked to compile every time.
 */
interface NamesItsBuild
{
    /**
     * The library's version and every option that decides what it writes. While the answer is the
     * same, the same source compiles to the same code.
     */
    public function build(): string;
}
