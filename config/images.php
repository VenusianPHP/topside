<?php

return [
    /*
    | Who writes an image's pixels in the format an engine asks for: 'c' over topside's own C, 'php' over ffi for
    | development, or 'auto': 'c' where that C is loaded, else 'php'.
    */
    'converter' => 'auto',

    /*
    | Who reads an image file: 'gd', which comes with PHP, or a name a package registered.
    */
    'decoder' => 'gd',
];
