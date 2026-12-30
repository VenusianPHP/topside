<?php

namespace Surface\Painting\Testing;

use Surface\Painting\Shading\ShaderPainter;
use Surface\Contracts\Drawing\MemorySpan;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Painting\Shading\Shader;
use Surface\Contracts\Painting\Shading\ShaderSet;
use Surface\Contracts\Painting\Shading\DataFormat;
use Surface\Contracts\Painting\Shading\ShaderStage;
use Surface\Contracts\Painting\Shading\ShaderSource;

/**
 * Whether a shader painter's package reads data as it was stored. It draws with tables of known
 * numbers, offscreen, and reads the pixels back with ext-posi: every package that draws with shaders
 * is held to the same answers. The application compiles GLSL 450.
 */
final class DataCheck
{
    /**
     * @return array<string, list<string>> each picture's pixels by its name, as eight hex digits of ARGB
     */
    public static function pictures(ShaderPainter $painter): array
    {
        $sources = __DIR__.'/Shaders';
        $painter->load(RoleShaders::set('glsl'));
        $painter->load(new ShaderSet('data-check', new Shader('data', null, [
            new ShaderSource('glsl', ShaderStage::VERTEX, file_get_contents("{$sources}/data.vert")),
            new ShaderSource('glsl', ShaderStage::FRAGMENT, file_get_contents("{$sources}/data.frag")),
        ])));

        $memory = posi_mem_alloc(16 * 4);
        $held = posi_mem_alloc(4);
        posi_mem_write($held, "\x0A\x50\xA0\xFA");
        // It paints into memory of its own: not every library writes to an address it is given.
        $painter->prepare(new SurfaceGeometry(16, 1));

        $bytes = $painter->data("\x0A\x50\xA0\xFA", DataFormat::UBYTE, 4, 1);
        $spanned = $painter->data(new MemorySpan($held, 4), DataFormat::UBYTE, 4, 1);
        $fours = $painter->data("\xFF\0\0\1\0\xFF\0\2\0\0\xFF\3\1\2\3\4", DataFormat::UBYTE_4, 4, 1);
        $shorts = $painter->data(pack('v4', -2 & 0xFFFF, 3, 0, -200 & 0xFFFF), DataFormat::SHORT, 4, 1);

        // Two rows, of which the first is written over between frames and in one.
        $rows = $painter->data("\1\1\1\1\2\2\2\2", DataFormat::UBYTE, 4, 2);
        $pictures = [];

        $values = fn (float $left, float $right, int $reads, int $places = 0): string => pack('g4V4', $left, $right, -1.0, 1.0, $reads, $places, 16, 0);
        $frame = function (string $name, callable $draw) use ($painter, $memory, &$pictures): void {
            $painter->begin();
            $painter->paint(0xFF000000);
            $draw();
            $painter->end();
            memcpy($memory, $painter->memory()->address, 64);
            $pictures[$name] = array_map(fn (int $pixel) => sprintf('%08X', $pixel), array_values(unpack('V16', posi_mem_read($memory, 64))));
        };
        $draws = fn (int $reads, $table = null, float $left = -1.0, float $right = -0.5) => $painter->draw(
            'data', null, 4, 1, $values($left, $right, $reads), [1 => $table ?? $bytes, 2 => $fours, 3 => $shorts],
        );

        $frame('one byte an element', fn () => $draws(0));
        $frame('the same bytes by address', fn () => $draws(0, $spanned));
        $frame('four bytes an element', fn () => $draws(1));
        $frame('signed numbers', fn () => $draws(2));

        // The vertex stage reads four places from its table, and one pixel is drawn at each.
        $places = $painter->data("\1\4\x0B\x0F", DataFormat::UBYTE, 4, 1);
        $frame('places read in the vertex stage', fn () => $painter->draw(
            'data', null, 4, 4, $values(0.0, 0.0, 3, 1), [1 => $places, 2 => $fours, 3 => $shorts],
        ));

        $painter->update($rows, "\x40\x50\x60\x70");
        $frame('written over between frames', fn () => $draws(0, $rows));
        $frame('written over in a frame', function () use ($painter, $rows, $draws): void {
            $draws(0, $rows);
            $painter->update($rows, "\x80\x90\xA0\xB0");
            $draws(0, $rows, -0.5, 0.0);
        });

        posi_mem_free($held);
        $painter->release();
        posi_mem_free($memory);

        return $pictures;
    }

    /**
     * What pictures() answers of a package that reads data as it was stored.
     *
     * @return array<string, list<string>>
     */
    public static function expected(): array
    {
        $on = fn (string ...$pixels): array => [...$pixels, ...array_fill(0, 16 - count($pixels), 'FF000000')];
        $grays = $on('FF0A0A0A', 'FF505050', 'FFA0A0A0', 'FFFAFAFA');
        $placed = array_fill(0, 16, 'FF000000');

        foreach ([1, 4, 11, 15] as $place) {
            $placed[$place] = 'FFFFFFFF';
        }

        return [
            'one byte an element' => $grays,
            'the same bytes by address' => $grays,
            'four bytes an element' => $on('FFFF0000', 'FF00FF00', 'FF0000FF', 'FF010203'),
            'signed numbers' => $on('FF020000', 'FF000300', 'FF000000', 'FFC80000'),
            'places read in the vertex stage' => $placed,
            'written over between frames' => $on('FF404040', 'FF505050', 'FF606060', 'FF707070'),
            'written over in a frame' => $on(
                'FF404040', 'FF505050', 'FF606060', 'FF707070',
                'FF808080', 'FF909090', 'FFA0A0A0', 'FFB0B0B0',
            ),
        ];
    }
}
