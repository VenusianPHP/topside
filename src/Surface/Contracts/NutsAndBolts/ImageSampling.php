<?php

namespace Surface\Contracts\NutsAndBolts;

/** How an image's pixels are read under a transform. It is a hint: an engine whose library has one way draws that way. */
enum ImageSampling: string
{
    /** A smooth transform of the image, such as bilinear. */
    case SMOOTH = 'smooth';

    /** The nearest pixel, which keeps the hard squares of pixel art. */
    case NEAREST = 'nearest';
}
