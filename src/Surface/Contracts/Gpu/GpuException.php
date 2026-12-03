<?php

namespace Surface\Contracts\Gpu;

use RuntimeException;
use Surface\Gpu\TextureSpec;
use Surface\NutsAndBolts\FormatSpec;

/** What the GPU component and its drivers refuse. */
class GpuException extends RuntimeException
{
    /** @param list<string> $registered */
    public static function noDriverNamed(array $registered): self
    {
        return new self('No GPU driver is named in gpu.default. Registered: '.(implode(', ', $registered) ?: 'none').'.');
    }

    /**
     * @param list<string> $given
     * @param list<string> $languages
     */
    public static function noLanguage(array $given, array $languages): self
    {
        return new self('The shader is given in '.(implode(', ', $given) ?: 'no language').' and the device takes: '.(implode(', ', $languages) ?: 'none').'.');
    }

    public static function shaderRefused(string $text): self
    {
        return new self("The card refused the shader: {$text}");
    }

    public static function pipelineRefused(string $text): self
    {
        return new self("The card refused the pipeline: {$text}");
    }

    /** $what names the part of the pass's shape that differs, with the pipeline's and the pass's values of it. */
    public static function pipelineNotForPass(string $what, string $pipeline, string $pass): self
    {
        return new self("The pipeline is for a pass whose {$what} is {$pipeline}, and this pass's is {$pass}.");
    }

    public static function strideNotInPixels(int $stride): self
    {
        return new self("A stride of {$stride} bytes is not a whole number of pixels.");
    }

    public static function textureNotMade(TextureSpec $spec, string $reason): self
    {
        return new self("The {$spec->width} by {$spec->height} {$spec->format->name} texture cannot be made: {$reason}");
    }

    public static function anotherDevice(): self
    {
        return new self('A texture, buffer, sampler, shader or pipeline made by another device was given to this one.');
    }

    public static function formatNotPresented(TextureFormat $given, TextureFormat $presented): self
    {
        return new self("The texture is {$given->name} and the place is presented in {$presented->name}.");
    }

    public static function uploadNotInFours(int $length, int $offset): self
    {
        return new self("An upload's length and offset are multiples of four bytes, got a length of {$length} at an offset of {$offset}.");
    }

    public static function pixelsNotInOrder(FormatSpec $memory, TextureFormat $texture): self
    {
        return new self("Pixels in '{$memory->describe()}' are not in the byte order of a {$texture->name} texture.");
    }

    public static function pixelsDoNotFit(int $width, int $height, int $x, int $y, int $textureWidth, int $textureHeight): self
    {
        return new self("{$width} by {$height} pixels at {$x}, {$y} do not fit in a {$textureWidth} by {$textureHeight} texture.");
    }

    public static function formatNotRead(TextureFormat $texture, FormatSpec $memory): self
    {
        return new self("The {$texture->name} texture is not read back as '{$memory->describe()}'.");
    }
}
