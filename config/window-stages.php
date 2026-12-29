<?php

return [
    /*
    |----------------------------------------------------------------------
    | Default Stager
    |----------------------------------------------------------------------
    |
    | The stager the 'staged' shell boots on, by the name its package
    | registers. None is chosen for you: an installed package does nothing
    | until it is named here.
    |
    */
    'default' => env('WINDOW_STAGES_DEFAULT_LIBRARY'),

    /*
    |----------------------------------------------------------------------
    | Primary Window
    |----------------------------------------------------------------------
    |
    | The stage the 'staged' shell opens. Its title is main.title and its
    | size is main.presentation.starting_resolution. With 'quit_on_close'
    | on, closing it ends the application.
    |
    */
    'window' => [
        'bordered' => true,
        'resizable' => true,
        'quit_on_close' => true,

        // windowed, borderless (no border, covering one display) or full-screen (the library's own).
        // The window is opened windowed and then asked for the mode; a library that cannot take a
        // window there leaves it windowed and says so in the log.
        'mode' => env('WINDOW_STAGES_MODE', 'windowed'),

        // The display to be on: a display's id or its name. Null is the display the window opens on.
        'display' => env('WINDOW_STAGES_DISPLAY'),
    ],

    /*
    |----------------------------------------------------------------------
    | Libraries
    |----------------------------------------------------------------------
    |
    | Each package merges its own settings here, under its name.
    |
    */
    'libraries' => [],
];
