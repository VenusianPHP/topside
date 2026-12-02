<?php

namespace Surface\Targets\Muxers;

use DrawListException;
use MuxFormat;
use MuxImage;
use Surface\Contracts\NutsAndBolts\AlphaKind;
use Surface\Contracts\NutsAndBolts\BitDepth;
use Surface\Contracts\NutsAndBolts\BitOrder;
use Surface\Contracts\NutsAndBolts\ChannelOrder;
use Surface\Contracts\NutsAndBolts\EInkColor;
use Surface\Contracts\NutsAndBolts\Endianness;
use Surface\Contracts\NutsAndBolts\PixelFormat;
use Surface\Contracts\NutsAndBolts\ScanDirection;
use Surface\Contracts\Targets\Dither;
use Surface\Contracts\Targets\MuxException;
use Surface\Contracts\Targets\PixelMuxer;
use Surface\Engines\PixelMemory;
use Surface\NutsAndBolts\ChannelPalette;
use Surface\NutsAndBolts\FormatSpec;

/**
 * Muxing by the drawlist extension. A FormatSpec's parts make a MuxFormat once, kept by key(); a format the
 * extension cannot keep is one this driver does not hold.
 */
class CPixelMuxer implements PixelMuxer
{
    use ChecksMuxCalls;

    /** @var array<string, MuxFormat|false> By FormatSpec::key(); false for a format that cannot be held. */
    private array $formats = [];

    public function muxes(FormatSpec $from, FormatSpec $to): bool
    {
        return ! is_null($this->held($from)) && ! is_null($this->held($to));
    }

    public function memory(FormatSpec $format, int $width, int $height): PixelMemory
    {
        $held = $this->held($format) ?? throw MuxException::formatNotHeld($format);
        $this->checkSize($width, $height);
        $image = new MuxImage($held, $width, $height);

        return new PixelMemory($image->address(), $width, $height, $image->stride(), $format, $image);
    }

    public function mux(PixelMemory $source, PixelMemory $target, array $rects, Dither $dither): array
    {
        $from = $this->held($source->format);
        $to = $this->held($target->format);
        if (is_null($from) || is_null($to)) {
            throw MuxException::pairNotMuxed($source->format, $target->format);
        }
        if ($source->width !== $target->width || $source->height !== $target->height) {
            throw MuxException::sizesDiffer($source, $target);
        }
        $this->checkRects($rects, $source);

        return mux_rects($from, $source->address, $source->stride, $to, $target->address, $target->stride, $source->width, $source->height, $rects, match ($dither) {
            Dither::NONE => MUX_DITHER_NONE,
            Dither::ORDERED => MUX_DITHER_ORDERED,
            Dither::DIFFUSED => MUX_DITHER_DIFFUSED,
        });
    }

    public function pixel(PixelMemory $memory, int $x, int $y): int
    {
        $held = $this->held($memory->format) ?? throw MuxException::formatNotHeld($memory->format);
        $this->checkPoint($memory, $x, $y);

        return mux_pixel($held, $memory->address, $memory->stride, $memory->width, $memory->height, $x, $y);
    }

    private function held(FormatSpec $format): ?MuxFormat
    {
        return ($this->formats[$format->key()] ??= $this->make($format)) ?: null;
    }

    /** The extension's format for these parts; false when it cannot keep them. */
    private function make(FormatSpec $format): MuxFormat|false
    {
        $palette = is_null($format->palette) ? [] : $this->inks($format->palette, $format->pixel_format === PixelFormat::PLANAR);
        if (is_null($palette)) {
            return false;
        }

        try {
            return new MuxFormat(
                match ($format->pixel_format) {
                    PixelFormat::MONO_HORIZONTAL => MUX_LAYOUT_MONO_ROWS,
                    PixelFormat::MONO_VERTICAL_PAGE => MUX_LAYOUT_MONO_PAGES,
                    PixelFormat::PLANAR => MUX_LAYOUT_PLANAR,
                    PixelFormat::ROW_MAJOR => match ($format->bit_depth) {
                        BitDepth::B2 => MUX_LAYOUT_INDEX2,
                        BitDepth::B4 => MUX_LAYOUT_INDEX4,
                        BitDepth::B8 => MUX_LAYOUT_INDEX8,
                        BitDepth::B12 => MUX_LAYOUT_RGB444,
                        BitDepth::B16 => MUX_LAYOUT_RGB565,
                        BitDepth::B18 => MUX_LAYOUT_RGB666,
                        BitDepth::B24 => MUX_LAYOUT_RGB888,
                        BitDepth::B32 => MUX_LAYOUT_RGBA8888,
                    },
                },
                $format->bit_order === BitOrder::LSB_FIRST ? MUX_BIT_ORDER_LSB : MUX_BIT_ORDER_MSB,
                $format->endianness === Endianness::LSB ? MUX_BYTE_ORDER_LSB : MUX_BYTE_ORDER_MSB,
                match ($format->channel_order) {
                    null, ChannelOrder::RGB => MUX_CHANNELS_RGB,
                    ChannelOrder::BGR => MUX_CHANNELS_BGR,
                    ChannelOrder::RGBA => MUX_CHANNELS_RGBA,
                    ChannelOrder::BGRA => MUX_CHANNELS_BGRA,
                    ChannelOrder::ARGB => MUX_CHANNELS_ARGB,
                    ChannelOrder::ABGR => MUX_CHANNELS_ABGR,
                },
                $format->scan_direction === ScanDirection::BOTTOM_TO_TOP ? MUX_SCAN_BOTTOM_UP : MUX_SCAN_TOP_DOWN,
                match ($format->alpha) {
                    null => MUX_ALPHA_NONE,
                    AlphaKind::STRAIGHT => MUX_ALPHA_STRAIGHT,
                    AlphaKind::PREMULTIPLIED => MUX_ALPHA_PREMULTIPLIED,
                },
                $palette,
            );
        } catch (DrawListException) {
            return false;
        }
    }

    /**
     * Each ink as the extension takes it, [0xRRGGBB, inverted, code]: the color of the EInkColor it names, and in
     * rows of index codes its code, its own or its position. A plane is found by its position, so its code is 0.
     * Null when an ink names no EInkColor: such an ink has no color to mux to.
     *
     * @return list<array{int, bool, int}>|null
     */
    private function inks(ChannelPalette $palette, bool $planar): ?array
    {
        $inks = [];
        foreach ($palette->channels as $position => $channel) {
            $ink = EInkColor::tryFrom($channel->color);
            if (is_null($ink)) {
                return null;
            }
            [$red, $green, $blue] = $ink->rgb();
            $inks[] = [($red << 16) | ($green << 8) | $blue, $channel->inverted, $planar ? 0 : $channel->code ?? $position];
        }

        return $inks;
    }
}
