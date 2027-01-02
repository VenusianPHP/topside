<?php

namespace Surface\Painting\Testing;

use Surface\Contracts\Fonts\SetLine;
use Surface\Contracts\Fonts\GlyphPage;
use Surface\Contracts\Fonts\ShapedPart;
use Surface\Contracts\Fonts\ShapedGlyphs;
use Surface\Contracts\Fonts\SuppliesGlyphShapes;
use Surface\Contracts\Drawing\Commands\GlyphRun;
use Surface\Contracts\Drawing\Commands\FontSource;
use Surface\Contracts\Painting\Shading\Shader;
use Surface\Contracts\Painting\Shading\ShaderSet;
use Surface\Contracts\Painting\Shading\ShaderStage;
use Surface\Contracts\Painting\Shading\DataFormat;
use Surface\Contracts\Painting\Shading\ShaderSource;

/**
 * A text setting driver with no font and no library, for checking painters that draw with shaders: each
 * character is a rectangle one em wide. Its encoding is the rectangle itself, four bytes in sixteenths of
 * an em, which the fragment stage reads from the page, so what a painter draws is known to the pixel.
 *
 * The digits are rectangles of their own, each written to the page when a run first has it. Any other
 * character is a space.
 */
class BoxGlyphs implements SuppliesGlyphShapes
{
    /** @var array<string, int> where on the page each character's rectangle is */
    private array $written = [];

    private ?GlyphPage $page = null;

    public function __construct(
        private readonly string $language = 'glsl',
    ) {}

    public static function paintingSideProviders(): array
    {
        return [BoxGlyphsServiceProvider::class];
    }

    public function line(string $text, FontSource $font, float $size): SetLine
    {
        return new BoxRun($text, $font, $size);
    }

    /**
     * A character's rectangle from its origin, in sixteenths of an em, y down from a baseline at its foot:
     * left, top, right, bottom, with the top and bottom measured up. Null for a space.
     *
     * @return array{0: int, 1: int, 2: int, 3: int}|null
     */
    public static function rectangle(string $character): ?array
    {
        return match ($character) {
            '0' => [0, 16, 16, 0],
            '1' => [4, 12, 12, 4],
            '2' => [0, 8, 16, 0],
            '3' => [8, 16, 16, 0],
            default => null,
        };
    }

    public function glyphShaders(): ShaderSet
    {
        $source = fn (ShaderStage $stage, string $file) => new ShaderSource($this->language, $stage, (string) file_get_contents(__DIR__."/Shaders/{$file}"));

        return new ShaderSet('testing-box-glyphs', new Shader('box-glyph', null, [
            $source(ShaderStage::VERTEX, 'box-glyph.vert'),
            $source(ShaderStage::FRAGMENT, 'box-glyph.frag'),
        ], [], 'boxes'));
    }

    public function shapes(GlyphRun $run): ?ShapedGlyphs
    {
        $page = $this->page ??= new GlyphPage(posi_mem_alloc(4 * 4 * 2), DataFormat::UBYTE_4, 4, 2);
        $records = '';

        foreach (str_split((string) $run->text()) as $at => $character) {
            $box = self::rectangle($character);

            if (is_null($box)) {
                continue;
            }

            if (!isset($this->written[$character])) {
                $place = $this->written[$character] = count($this->written);
                posi_mem_write($page->address, pack('C4', ...$box), $place * 4);
                $page->fill($place + 1);
            }

            // The box handed over is the whole em, so only what the page says can give the rectangle.
            $records .= pack('g6V2', $at * 16.0, 0.0, 0.0, -16.0, 16.0, 0.0, $this->written[$character], 0);
        }

        return new ShapedGlyphs('boxes', 16.0, ($records === '') ? [] : [new ShapedPart($page, $records)]);
    }

    public function __destruct()
    {
        if (!is_null($this->page)) {
            posi_mem_free($this->page->address);
        }
    }
}
