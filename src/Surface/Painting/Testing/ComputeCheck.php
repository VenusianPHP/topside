<?php

namespace Surface\Painting\Testing;

use Surface\Painting\Shading\ComputingPainter;
use Surface\Contracts\Drawing\MemorySpan;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Painting\Shading\Buffer;
use Surface\Contracts\Painting\Shading\Shader;
use Surface\Contracts\Painting\Shading\ShaderSet;
use Surface\Contracts\Painting\Shading\DataFormat;
use Surface\Contracts\Painting\Shading\ShaderStage;
use Surface\Contracts\Painting\Shading\ShaderSource;

/**
 * Whether a painter's package computes, and draws from what it computed, in the order it is asked. It
 * runs known numbers through a shader, offscreen, and reads both the numbers and the pixels back with
 * ext-posi: every package that computes is held to the same answers. The application compiles GLSL 450.
 */
final class ComputeCheck
{
    /**
     * @return array<string, list<int>> each case's sixteen numbers, or the gray of each of its sixteen pixels
     */
    public static function answers(ComputingPainter $painter): array
    {
        $sources = __DIR__.'/Shaders';
        $painter->load(RoleShaders::set('glsl'));
        $painter->load(new ShaderSet(
            'compute-check',
            new Shader('double', null, [new ShaderSource('glsl', ShaderStage::COMPUTE, file_get_contents("{$sources}/compute-double.comp"))]),
            new Shader('gray', null, [
                new ShaderSource('glsl', ShaderStage::VERTEX, file_get_contents("{$sources}/compute-gray.vert")),
                new ShaderSource('glsl', ShaderStage::FRAGMENT, file_get_contents("{$sources}/compute-gray.frag")),
            ]),
        ));

        $pixels = posi_mem_alloc(64);
        $numbers = posi_mem_alloc(64);
        // It paints into memory of its own: not every library writes to an address it is given.
        $painter->prepare(new SurfaceGeometry(16, 1));

        $counted = pack('V16', ...range(1, 16));
        $table = $painter->data(implode('', array_map(chr(...), range(10, 25))), DataFormat::UBYTE, 16, 1);
        $answers = [];

        $double = fn (?Buffer $held, int $by = 2, int $adds = 0): bool => !is_null($held)
            && $painter->compute('double', 4, values: pack('V4', $by, $adds, 0, 0), buffers: [1 => $held], textures: [2 => $table]);
        $read = function (string $name, ?Buffer $held) use ($painter, $numbers, &$answers): void {
            $lent = is_null($held) ? null : $painter->reading($held)->wait();

            if (!is_null($lent)) {
                memcpy($numbers, $lent->address, $lent->length);
            }

            $answers[$name] = is_null($lent) ? [] : array_values(unpack('V16', posi_mem_read($numbers, 64)));
        };
        $gray = fn (Buffer $held, float $left = -1.0, float $right = 1.0): bool => $painter->draw(
            'gray', null, 4, values: pack('g4', $left, $right, -1.0, 1.0), textures: [1 => $held],
        );
        $frame = function (string $name, callable $draw) use ($painter, $pixels, &$answers): void {
            $painter->begin();
            $painter->paint(0xFF000000);
            $draw();
            $painter->end();
            memcpy($pixels, $painter->memory()->address, 64);
            $answers[$name] = array_map(fn (int $pixel) => $pixel & 0xFF, array_values(unpack('V16', posi_mem_read($pixels, 64))));
        };

        $held = $painter->buffer(64, $counted);
        $read('as they were given', $held);
        $double($held);
        $read('doubled', $held);
        $double($held);
        $double($held, 3);
        $read('doubled again and tripled', $held);

        posi_mem_write($numbers, $counted);
        $spanned = $painter->buffer(64, new MemorySpan($numbers, 64));
        $double($spanned, 1, 1);
        $read('by address, with a table added', $spanned);

        $painter->write($spanned, pack('V2', 7, 8), 8);
        $double($spanned);
        $read('two written over, then doubled', $spanned);

        $drawn = $painter->buffer(64, $counted);
        $double($drawn);
        $frame('drawn as grays', fn () => $gray($drawn));
        $double($drawn);
        $frame('doubled between two frames', fn () => $gray($drawn));
        $frame('doubled between two draws', function () use ($gray, $double, $drawn): void {
            $gray($drawn, -1.0, 0.0);
            $double($drawn);
            $gray($drawn, 0.0, 1.0);
        });
        $read('read after the frames', $drawn);

        $painter->release();
        posi_mem_free($numbers);
        posi_mem_free($pixels);

        return $answers;
    }

    /**
     * What answers() is of a package that computes as it is asked.
     *
     * @return array<string, list<int>>
     */
    public static function expected(): array
    {
        $of = fn (callable $number): array => array_map($number, range(1, 16));
        $added = $of(fn (int $n) => $n + $n + 9);
        $over = $added;
        [$over[2], $over[3]] = [7, 8];

        return [
            'as they were given' => range(1, 16),
            'doubled' => $of(fn (int $n) => $n * 2),
            'doubled again and tripled' => $of(fn (int $n) => $n * 12),
            'by address, with a table added' => $added,
            'two written over, then doubled' => array_map(fn (int $n) => $n * 2, $over),
            'drawn as grays' => $of(fn (int $n) => $n * 2),
            'doubled between two frames' => $of(fn (int $n) => $n * 4),
            'doubled between two draws' => $of(fn (int $n) => $n * (($n <= 8) ? 4 : 8)),
            'read after the frames' => $of(fn (int $n) => $n * 8),
        ];
    }
}
