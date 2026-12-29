<?php

return [
    /*
    |----------------------------------------------------------------------
    | Frame Source
    |----------------------------------------------------------------------
    |
    | What says when to draw a frame. There is no default: an application
    | that asks for a frame source with none named here is handed none.
    | `timer` ships with Topside and ticks at the display's refresh rate
    | where the windowing library reports one, sixty times a second where
    | it does not. A windowing package whose library calls for each
    | refresh of the display adds a driver of its own.
    |
    */
    'default' => env('FRAME_SOURCE'),

    /*
    |----------------------------------------------------------------------
    | Frame Limit
    |----------------------------------------------------------------------
    |
    | The most frames a second a source delivers; null for no limit. It is
    | apart from whether a shown frame waits for the display, which is the
    | painter's: see config.painting.sync.
    |
    */
    'limit' => env('FRAME_LIMIT'),
];
