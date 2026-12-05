<?php

return [
    /*
    | The driver each manager gives: topside's own 'c', 'php' or 'auto', 'c' where its C is loaded, else 'php'. The
    | 'c' and 'php' catalogs know the fonts of 'files' and no others, so an application draws with the fonts it ships
    | and answers alike on every machine. A library's package adds its own name to a manager when it is installed.
    */
    'catalog' => 'auto',
    'shaper' => 'auto',
    'face' => 'auto',
    'breaker' => 'auto',
    'orderer' => 'auto',

    /* 'c' over topside's own C, 'php' over ffi for development, or 'auto': 'c' where that C is loaded, else 'php'. */
    'typesetter' => 'auto',

    /* Who turns a glyph into coverage: 'c', 'php' or 'auto', as the typesetter. */
    'rasterizer' => 'auto',

    /* The fonts an application names: name => [families, weight, slant, size] or name => [file, index, size]. */
    'fonts' => [],

    /* The name Typography::font() gives with no name. */
    'default' => null,

    /* Font files and directories the application ships, added to the catalog. */
    'files' => [],

    /* How many shaped paragraphs the typesetter keeps, the least recently used out first. */
    'kept' => 512,

    /* Bytes of glyph and run masks the typesetter keeps, the least recently used out first. */
    'masks' => 8 * 1024 * 1024,
];
