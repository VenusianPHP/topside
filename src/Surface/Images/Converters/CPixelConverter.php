<?php

namespace Surface\Images\Converters;

use DrawListException;
use MuxFormat;
use Surface\Contracts\Images\ImageException;
use Surface\Contracts\Images\PixelConverter;
use Surface\Contracts\NutsAndBolts\AlphaKind;
use Surface\Contracts\NutsAndBolts\ChannelOrder;
use Surface\Engines\PixelMemory;
use Surface\Images\HeldImage;
use Surface\NutsAndBolts\FormatSpec;

/** Converting by the drawlist extension: every pair of the four formats an image holds. */
class CPixelConverter implements PixelConverter
{
    use ChecksConversions;

    /** @var array<string, MuxFormat> By FormatSpec::key(). */
    private array $formats = [];

    public function converts(FormatSpec $from, FormatSpec $to): bool
    {
        return HeldImage::holds($from) && HeldImage::holds($to);
    }

    public function convert(PixelMemory $from, FormatSpec $to, int $x, int $y, int $width, int $height): PixelMemory
    {
        $this->checkConversion($from, $to, $x, $y, $width, $height);

        try {
            $image = mux_convert($this->format($from->format), $from->address, $from->stride, $from->width, $from->height, [$x, $y, $width, $height], $this->format($to));
        } catch (DrawListException $refusal) {
            throw $refusal->getCode() === DRAW_LIST_NO_MEMORY ? ImageException::noMemory($width, $height) : $refusal;
        }

        return new PixelMemory($image->address(), $width, $height, $image->stride(), $to, $image);
    }

    private function format(FormatSpec $format): MuxFormat
    {
        return $this->formats[$format->key()] ??= new MuxFormat(
            MUX_LAYOUT_RGBA8888,
            channelOrder: $format->channel_order === ChannelOrder::BGRA ? MUX_CHANNELS_BGRA : MUX_CHANNELS_RGBA,
            alpha: $format->alpha === AlphaKind::PREMULTIPLIED ? MUX_ALPHA_PREMULTIPLIED : MUX_ALPHA_STRAIGHT,
        );
    }
}
