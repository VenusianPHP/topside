<?php

namespace Surface\Contracts\Engines;

/** What a draw list can ask of an ImageEngine for its images. An engine that is not an ImageEngine is never asked. */
enum ImageCapability: string implements EngineCapability
{
    /** Images: the engine draws them. */
    case IMAGES = 'images';

    /** An image under any transform: one that mirrors or shears, as well as one that moves, turns and scales. */
    case TRANSFORMS = 'image-transforms';

    /** An image of any size. */
    case SIZE = 'image-size';

    /** Both ways of sampling an image under a transform. An author asks; a frame never reports it as missed. */
    case SAMPLING = 'image-sampling';
}
