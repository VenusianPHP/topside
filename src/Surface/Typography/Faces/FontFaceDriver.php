<?php

namespace Surface\Typography\Faces;

use Surface\Contracts\Typography\FontFace;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FontSource;

/**
 * A font face driver: a name and the faces it opens. A package that reads font files registers one on the faces
 * manager, app('typography.faces')->extend().
 */
abstract class FontFaceDriver
{
    /** The name it is registered under. */
    abstract public function driver(): string;

    /**
     * The source opened, closed when nothing holds the face.
     *
     * @throws TypographyException When the source cannot be opened, with its key.
     */
    abstract public function face(FontSource $source): FontFace;
}
