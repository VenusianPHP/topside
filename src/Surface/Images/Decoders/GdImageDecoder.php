<?php

namespace Surface\Images\Decoders;

use DrawListException;
use GdImage;
use MuxFormat;
use Surface\Contracts\Images\ImageDecoder;
use Surface\Contracts\Images\ImageException;
use Surface\Engines\PixelMemory;
use Surface\NutsAndBolts\FormatSpec;

/** Decoding by PHP's gd: the kinds of file it was built to read, as premultiplied BGRA in the drawlist extension's memory. */
class GdImageDecoder implements ImageDecoder
{
    private readonly MuxFormat $format;

    public function __construct()
    {
        $this->format = new MuxFormat(MUX_LAYOUT_RGBA8888, channelOrder: MUX_CHANNELS_BGRA, alpha: MUX_ALPHA_PREMULTIPLIED);
    }

    public function decode(string $path): PixelMemory
    {
        $gd = $this->clear($this->read($path), $path);
        [$width, $height] = [imagesx($gd), imagesy($gd)];
        if ($width > 65535 || $height > 65535) {
            throw ImageException::sizeOutside($width, $height);
        }

        try {
            $image = mux_gd($gd, $this->format);
        } catch (DrawListException $refusal) {
            throw $refusal->getCode() === DRAW_LIST_NO_MEMORY ? ImageException::noMemory($width, $height) : $refusal;
        }

        return new PixelMemory($image->address(), $width, $height, $image->stride(), FormatSpec::bgra8Premultiplied(), $image);
    }

    /** The file as gd reads it, truecolor. gd says why it refuses a file in warnings; the refusal takes their place. */
    private function read(string $path): GdImage
    {
        set_error_handler(static fn (): bool => true);
        try {
            $size = getimagesize($path);
            $read = match ($size === false ? null : $size[2]) {
                IMAGETYPE_PNG => 'imagecreatefrompng',
                IMAGETYPE_JPEG => 'imagecreatefromjpeg',
                IMAGETYPE_GIF => 'imagecreatefromgif',
                IMAGETYPE_WEBP => 'imagecreatefromwebp',
                IMAGETYPE_BMP => 'imagecreatefrombmp',
                IMAGETYPE_AVIF => 'imagecreatefromavif',
                default => null,
            };
            // gd has no function for a kind it was not built to read.
            $gd = $read !== null && function_exists($read) ? $read($path) : false;
            if ($gd === false || ! imagepalettetotruecolor($gd)) {
                throw ImageException::notDecoded('gd', $path);
            }

            return $gd;
        } finally {
            restore_error_handler();
        }
    }

    /**
     * The image with its see-through color clear. gd keeps such a color beside a truecolor image's pixels, which are
     * opaque in it, and leaves it out when it copies them.
     */
    private function clear(GdImage $gd, string $path): GdImage
    {
        if (imagecolortransparent($gd) < 0) {
            return $gd;
        }
        [$width, $height] = [imagesx($gd), imagesy($gd)];
        $clear = imagecreatetruecolor($width, $height) ?: throw ImageException::notDecoded('gd', $path);
        imagealphablending($clear, false);
        imagefilledrectangle($clear, 0, 0, $width - 1, $height - 1, imagecolorallocatealpha($clear, 0, 0, 0, 127));
        imagecopy($clear, $gd, 0, 0, 0, 0, $width, $height);

        return $clear;
    }
}
