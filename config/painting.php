<?php

return [
    'fallback' => env('FALLBACK_PAINTING_ENGINE'),
    'default' => env('DEFAULT_PAINTING_ENGINE'),

    /*
    |----------------------------------------------------------------------
    | Text Library
    |----------------------------------------------------------------------
    |
    | What sets text when the default painting library has no font engine of
    | its own, as a graphics language has none: the name a package added its
    | text setting driver under. A painter that draws with shaders needs one
    | that supplies the shapes of its glyphs, and draws them on the graphics
    | card. A library that sets its own text never reads this.
    |
    */
    'text' => env('PAINTING_TEXT_LIBRARY'),
    'libraries' => [],

    /*
    |----------------------------------------------------------------------
    | Shader Compilers
    |----------------------------------------------------------------------
    |
    | The drivers that compile a shader's portable source for the shading
    | language a painter reads, by the names their packages register, in
    | the order you prefer them. An installed package does nothing until it
    | is named here. Separate them with commas in the environment.
    |
    */
    'compilers' => array_values(array_filter(array_map('trim', explode(',', (string) env('SHADER_COMPILERS', ''))))),

    /*
    |----------------------------------------------------------------------
    | Shader Cache
    |----------------------------------------------------------------------
    |
    | The folder what shaders compiled to is kept in, so the next boot
    | compiles none it has compiled before. A changed source, compiler or
    | option is compiled and kept anew. The folder may be deleted at any
    | time. Leave it empty to compile on every boot.
    |
    */
    'shader-cache' => env('SHADER_CACHE', storage_path('framework/shaders')),

    /*
    |----------------------------------------------------------------------
    | Shader Sets
    |----------------------------------------------------------------------
    |
    | The shader sets a painter that takes shaders is handed as it is made,
    | by the names their packages register, each 'whole' to compile them
    | all before the first frame or 'lazily' to compile each shader when a
    | draw first needs it. A painter that takes no shaders is handed none.
    | A set named here that no package registered stops the application
    | as it boots.
    |
    */
    'shaders' => [],

    /*
    |----------------------------------------------------------------------
    | Depth
    |----------------------------------------------------------------------
    |
    | Whether the targets of a painter that draws with shaders carry depth,
    | for an application whose own shaders draw surfaces that hide one
    | another. Off, a painter's targets are as they always were, and a
    | draw that asks for a depth test is refused.
    |
    */
    'depth' => (bool) env('PAINTING_DEPTH', false),

    /*
    |----------------------------------------------------------------------
    | Sync
    |----------------------------------------------------------------------
    |
    | Whether a frame a painter shows on a surface waits for the display:
    | synced, as every painter shows its frames unasked; immediate, shown
    | at once, which may tear; or latest, which does not tear and lets the
    | newest frame take the place of one still waiting. It is asked of a
    | painter the first time it is prepared on a surface. A library or a
    | surface that has not the way keeps synced and says so in the log.
    |
    */
    'sync' => env('PAINTING_SYNC', 'synced'),

    /*
    |----------------------------------------------------------------------
    | Drawers
    |----------------------------------------------------------------------
    |
    | A package's own drawing, made where a painter runs: each drawer's
    | name, and the service provider that registers it. The provider is
    | registered here and again on a painting thread or worker process, so
    | a recording's drawWith() finds the drawer wherever its painter is.
    |
    */
    'drawers' => [],
];
