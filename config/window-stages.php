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
    | Libraries
    |----------------------------------------------------------------------
    |
    | Each package merges its own settings here, under its name.
    |
    */
    'libraries' => [],
];
