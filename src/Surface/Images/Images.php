<?php

namespace Surface\Images;

use Surface\Contracts\Images\ImageException;
use Surface\Contracts\Images\PixelConverter;
use Surface\Contracts\NutsAndBolts\Image;
use Surface\Engines\PixelMemory;

/** The images component's face: Images::open($path), Images::of($pixels), Images::copy($pixels). */
class Images
{
    /**
     * The image in a file, decoded now by the configured decoder. The file is not read again.
     *
     * @throws ImageException When there is no such file, or the decoder refuses it: see ImageDecoder.
     */
    public static function open(string $path): Image
    {
        // Resolved here: a library opens a relative path from the process's directory, which is not always PHP's.
        $file = is_file($path) && is_readable($path) ? realpath($path) : false;
        if ($file === false) {
            throw ImageException::notOpened($path);
        }

        return self::held(app('images.decoders')->driver()->decode($file));
    }

    /**
     * An image over the pixels where they lie. Nothing is copied: the memory is not written again.
     *
     * @throws ImageException When the pixels cannot be held: see HeldImage.
     */
    public static function of(PixelMemory $pixels): Image
    {
        return self::held($pixels);
    }

    /**
     * An image over a copy of the pixels, in the same format. The memory given is its owner's to write again.
     *
     * @throws ImageException As of(), and when the memory for the copy cannot be had.
     */
    public static function copy(PixelMemory $pixels): Image
    {
        return self::held($pixels)->copy();
    }

    private static function held(PixelMemory $pixels): HeldImage
    {
        return new HeldImage($pixels, static fn (): PixelConverter => app('images.converters')->driver());
    }
}
