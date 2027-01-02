<?php

namespace Surface\Painting\Testing;

use Closure;
use Surface\Drawing\CommandBuffer;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Spread;
use Surface\Contracts\Drawing\Commands\Matrix;
use Surface\Contracts\Drawing\Commands\ColorStop;
use Surface\Contracts\Drawing\Commands\FontSource;
use Surface\Contracts\Drawing\Commands\LinearGradient;

/**
 * Whether a painter that draws with shaders draws text from the shapes its driver supplies: runs BoxGlyphs
 * set, whose every pixel is known, drawn offscreen and read back with ext-posi. Every package that draws
 * with shaders is held to the same answers, where it paints and on a route alike.
 *
 * The application names "boxes" in config.painting.text, registers BoxGlyphsServiceProvider, and compiles
 * GLSL 450. The painter holds RoleShaders and the driver's own glyphShaders().
 */
final class GlyphCheck
{
    /**
     * The frames that are checked, by what each is about.
     *
     * @return array<string, CommandBuffer>
     */
    public static function frames(): array
    {
        $boxes = new BoxGlyphs();
        $line = fn (string $text, float $size = 16.0) => $boxes->line($text, new FontSource('/boxes'), $size);
        $white = 0xFF << 24 | 0xFFFFFF;
        $frame = function (Closure $draw): CommandBuffer {
            $buffer = new CommandBuffer();
            $buffer->paint(0xFF << 24);
            $draw($buffer);
            $buffer->finish();

            return $buffer;
        };
        $twice = $line('01');

        return [
            'each glyph where the run puts it' => $frame(fn (CommandBuffer $b) => $b->glyphs($line('0 1'), 0.0, 16.0, $white)),
            'a run twice the size' => $frame(fn (CommandBuffer $b) => $b->glyphs($line('1', 32.0), 0.0, 32.0, $white)),
            'a run scaled and moved' => $frame(function (CommandBuffer $b) use ($line, $white): void {
                $b->transform(new Matrix(2.0, 0.0, 0.0, 2.0, 16.0, 0.0));
                $b->glyphs($line('2', 8.0), 0.0, 8.0, $white);
            }),
            'a run turned a quarter' => $frame(function (CommandBuffer $b) use ($line, $white): void {
                $b->transform(new Matrix(0.0, 1.0, -1.0, 0.0, 16.0, 0.0));
                $b->glyphs($line('3'), 0.0, 16.0, $white);
            }),
            'half a color over another' => $frame(fn (CommandBuffer $b) => $b->glyphs($line('0'), 0.0, 16.0, 0x80 << 24 | 0xFF0000)),
            'one run in two places' => $frame(function (CommandBuffer $b) use ($twice, $white): void {
                $b->glyphs($twice, 0.0, 16.0, $white);
                $b->glyphs($twice, 32.0, 32.0, 0xFF << 24 | 0x00FF00);
            }),
            'inside a clip' => $frame(function (CommandBuffer $b) use ($line, $white): void {
                $b->clipRect(0.0, 0.0, 8.0, 32.0);
                $b->glyphs($line('0'), 0.0, 16.0, $white);
            }),
            'in a gradient' => $frame(fn (CommandBuffer $b) => $b->glyphs($line('01'), 0.0, 16.0, new LinearGradient(
                0.0, 0.0, 0.0, 32.0, [new ColorStop(0.0, 0xFF << 24 | 0x0000FF), new ColorStop(1.0, 0xFF << 24 | 0x0000FF)], Spread::PAD,
            ))),
            'a run of spaces' => $frame(fn (CommandBuffer $b) => $b->glyphs($line('   '), 0.0, 16.0, $white)),
        ];
    }

    /**
     * What each frame is: points in pixels with the color there, 0xRRGGBB. Every point is two pixels or
     * more from an edge, so how a library smooths one does not matter.
     *
     * @return array<string, list<array{0: int, 1: int, 2: int}>>
     */
    public static function expected(): array
    {
        return [
            'each glyph where the run puts it' => [[2, 2, 0xFFFFFF], [13, 13, 0xFFFFFF], [24, 8, 0x000000], [40, 8, 0xFFFFFF], [33, 8, 0x000000], [40, 1, 0x000000], [8, 20, 0x000000]],
            'a run twice the size' => [[16, 16, 0xFFFFFF], [11, 11, 0xFFFFFF], [4, 16, 0x000000], [16, 4, 0x000000], [28, 16, 0x000000]],
            'a run scaled and moved' => [[24, 12, 0xFFFFFF], [18, 10, 0xFFFFFF], [24, 4, 0x000000], [8, 12, 0x000000]],
            'a run turned a quarter' => [[8, 12, 0xFFFFFF], [3, 13, 0xFFFFFF], [8, 4, 0x000000], [24, 12, 0x000000]],
            'half a color over another' => [[8, 8, 0x800000], [24, 8, 0x000000]],
            'one run in two places' => [[8, 8, 0xFFFFFF], [24, 8, 0xFFFFFF], [17, 8, 0x000000], [40, 24, 0x00FF00], [56, 24, 0x00FF00], [40, 8, 0x000000]],
            'inside a clip' => [[4, 8, 0xFFFFFF], [12, 8, 0x000000]],
            'in a gradient' => [[8, 8, 0x0000FF], [24, 8, 0x0000FF], [17, 8, 0x000000], [8, 24, 0x000000], [48, 8, 0x000000]],
            'a run of spaces' => [[8, 8, 0x000000], [40, 8, 0x000000]],
        ];
    }

    public static function geometry(): SurfaceGeometry
    {
        return new SurfaceGeometry(64, 32);
    }

    /**
     * Draws every frame and says what was not as it is to be.
     *
     * @param Closure(CommandBuffer): ?PixelMemory $paint draws a frame of geometry()'s size, and answers
     *        where its ARGB8888 pixels are, or null when it did not
     * @return list<string> empty when every pixel looked at is right, to one part in 255
     */
    public static function failures(Closure $paint): array
    {
        $geometry = self::geometry();
        $failures = [];
        $copy = posi_mem_alloc(4);

        foreach (self::frames() as $name => $buffer) {
            $memory = $paint($buffer);

            if (is_null($memory)) {
                $failures[] = "[{$name}] did not render";

                continue;
            }

            foreach (self::expected()[$name] as [$x, $y, $color]) {
                memcpy($copy, $memory->address + ($y * $memory->pitch) + ($x * 4), 4);
                $pixel = unpack('V', posi_mem_read($copy, 4))[1] & 0xFFFFFF;
                $off = max(array_map(fn (int $shift) => abs((($pixel >> $shift) & 0xFF) - (($color >> $shift) & 0xFF)), [0, 8, 16]));

                if ($off > 1) {
                    $failures[] = sprintf('[%s] at (%d, %d) of %d x %d: expected %06X, got %06X', $name, $x, $y, $geometry->width, $geometry->height, $color, $pixel);
                }
            }
        }

        posi_mem_free($copy);

        return $failures;
    }
}
