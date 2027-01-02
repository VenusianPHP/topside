<?php

return [
    /*
    |----------------------------------------------------------------------
    | System Font Finders
    |----------------------------------------------------------------------
    |
    | The driver asked, by name, for a font the application does not ship.
    | Each driver comes from the package of the library it asks. With no
    | default, only fonts with a file in the folders below are loaded.
    |
    */
    'finders' => [
        'default' => env('FONT_FINDER'),
        'drivers' => [],
    ],

    /*
    |----------------------------------------------------------------------
    | Font Folders
    |----------------------------------------------------------------------
    |
    | The folders the application's own font files are in, tried in order.
    | With none listed, the fonts folder in the storage folder is used.
    |
    */
    'paths' => [
        storage_path('fonts'),
    ],

    /*
    |----------------------------------------------------------------------
    | Fonts
    |----------------------------------------------------------------------
    |
    | The fonts the application draws with, each under a name of your own.
    | It can use no others. 'file' is a file in the folders above, and
    | 'face' picks one of a collection, counted from 0:
    |
    |     'body' => ['file' => 'Inter-Regular.ttf'],
    |     'menu' => ['file' => 'Menlo.ttc', 'face' => 1],
    |
    | A font with no file there is asked of the system, through the font
    | finder, by its 'family', or by its name here when it has none:
    |
    |     'heading' => ['family' => 'Helvetica:bold'],
    |     'Helvetica' => [],
    |
    */
    'fonts' => [
        'Helvetica' => [],
    ],
];
