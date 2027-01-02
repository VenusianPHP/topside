<?php

namespace Surface\Painting\Shading;

use WeakMap;
use Surface\Contracts\Fonts\GlyphPage;
use Surface\Contracts\Fonts\ShapedPart;
use Surface\Contracts\Fonts\SuppliesGlyphShapes;
use Surface\Contracts\Drawing\Commands\Matrix;
use Surface\Contracts\Drawing\Commands\GlyphRun;
use Surface\Contracts\Drawing\Commands\BlendMode;
use Surface\Contracts\Painting\Shading\Data;
use Surface\Contracts\Painting\Shading\BlendFactor;
use Surface\Contracts\Painting\Shading\StencilMode;
use Surface\Contracts\Painting\Shading\VertexStep;
use Surface\Contracts\Painting\Shading\VertexFormat;
use Surface\Contracts\Painting\Shading\VertexLayout;
use Surface\Contracts\Painting\Shading\VertexAttribute;

/**
 * How a shader painter draws text: the graphics card makes every pixel of it. The driver that set a run
 * hands over its glyphs' shapes, which are uploaded once, and the font shader that reads them is drawn
 * with one instance a glyph. A run that moves, turns or grows is drawn from what is there already.
 *
 * The painter asks the driver by the name the run gives. It knows neither the library nor how its shapes
 * are written: the shader that names the same encoding does.
 */
trait DrawsGlyphShapes
{
    /** @var WeakMap<GlyphRun, UploadedGlyphs>|null kept through a prepare(), as meshes are */
    private ?WeakMap $uploaded_glyphs = null;

    /** @var WeakMap<GlyphPage, array{data: Data, filled: int}>|null each page as the card has it, and how much of it was filled then */
    private ?WeakMap $glyph_pages = null;

    /** @var array<string, true> why text was not drawn, each reason logged once */
    private array $logged_glyphs = [];

    /**
     * A shader painter draws a run of any library whose driver supplies shapes, and says itself why it
     * draws none.
     */
    protected function drawsRunsOf(string $library): bool
    {
        return true;
    }

    /**
     * What the card needs to draw a run a library set, uploaded when the run is first drawn; null, with
     * the reason logged once, when it cannot be had.
     */
    private function uploadedGlyphs(GlyphRun $run): ?UploadedGlyphs
    {
        $this->uploaded_glyphs ??= new WeakMap();

        if (isset($this->uploaded_glyphs[$run])) {
            return $this->uploaded_glyphs[$run];
        }

        $library = (string) $run->library();
        $driver = $this->bridge->textSetter($library);
        $shaped = ($driver instanceof SuppliesGlyphShapes) ? $driver->shapes($run) : null;
        $refusal = match (true) {
            !($driver instanceof SuppliesGlyphShapes) => "no package added a text setting driver [{$library}] that supplies the shapes of its glyphs",
            is_null($shaped) => "[{$library}] gave no shapes for a run it set",
            $shaped->units <= 0.0 => "[{$library}] gave shapes with no units in an em",
            default => null,
        };
        $parts = [];

        foreach ($shaped?->parts ?? [] as $part) {
            $mesh = (is_null($refusal) && ($part->count() > 0)) ? $this->mesh($part->records, self::glyphLayout()) : null;

            if (!is_null($mesh)) {
                $parts[] = ['page' => $part->page, 'mesh' => $mesh];
            } elseif ($part->count() > 0) {
                $refusal ??= 'its library could not upload the glyphs of a run';
            }
        }

        if (!is_null($refusal)) {
            $this->refuseGlyphs($refusal);

            return null;
        }

        return $this->uploaded_glyphs[$run] = new UploadedGlyphs($shaped->encoding, $run->size() / $shaped->units, $parts);
    }

    /**
     * Draws a run in a color straight into the target. In any other source the glyphs are drawn into a
     * second target and the source whole into another, which is kept only where the first has ink.
     */
    private function drawUploadedGlyphs(UploadedGlyphs $glyphs, float $x, float $y, mixed $source, BlendMode $blend): void
    {
        $program = $this->glyphProgram($glyphs->encoding);

        if (is_null($program) || empty($glyphs->parts)) {
            return;
        }

        $placed = $this->trackedTransform()->multiply(new Matrix($glyphs->scale, 0.0, 0.0, $glyphs->scale, $x, $y));

        if (is_int($source)) {
            $this->drawGlyphParts($program, $glyphs, $placed, $source, self::factors($blend));

            return;
        }

        if (!is_null($this->into)) {
            $this->refuseGlyphs('a run in a gradient or a picture needs second targets, and draws go into a target of the caller\'s own');

            return;
        }

        $bounds = $this->trackedClipBounds();
        $this->pushLayerTarget($bounds, 1.0, BlendMode::NORMAL);
        $ink = $this->activeSecondTarget();

        if (!is_null($ink)) {
            $this->drawGlyphParts($program, $glyphs, $placed, 0xFF << 24 | 0xFFFFFF, self::factors(BlendMode::NORMAL));
        }

        array_pop($this->second_targets);

        // A target nothing was drawn into is fresh still: there is no ink to keep the source by.
        if (!is_null($ink) && !in_array($ink, $this->fresh, true)) {
            $this->pushLayerTarget($bounds, 1.0, $blend);

            if (is_null($this->activeSecondTarget())) {
                array_pop($this->second_targets);
            } else {
                $this->drawPaint($source, BlendMode::NORMAL);
                $this->layDownTarget($ink, $bounds, 1.0, [BlendFactor::ZERO, BlendFactor::SRC_ALPHA, BlendFactor::ZERO, BlendFactor::SRC_ALPHA], null, null);
                $this->popLayerTarget();
            }
        }

        $this->closeSecondTarget($ink);
    }

    /**
     * @param array{0: BlendFactor, 1: BlendFactor, 2: BlendFactor, 3: BlendFactor} $factors
     */
    private function drawGlyphParts(mixed $program, UploadedGlyphs $glyphs, Matrix $placed, int $color, array $factors): void
    {
        $scissor = $this->scissor();

        foreach ($glyphs->parts as ['page' => $page, 'mesh' => $mesh]) {
            // A page is written between passes, so it is brought up to date before the target is aimed at.
            $data = $this->uploadedPage($page);
            $refusal = null;
            [$textures] = is_null($data) ? [[]] : $this->resolveBindings([1 => $data], $refusal);

            if (is_null($data) || !is_null($refusal)) {
                $this->refuseGlyphs($refusal ?? 'its library could not upload the shapes of its glyphs');

                return;
            }

            if (($scissor === false) || !$this->aim()) {
                return;
            }

            $this->drawMesh(new ShaderDraw(
                $program,
                $mesh->layout(),
                $mesh->native,
                '',
                0,
                4,
                $mesh->count(),
                true,
                GlyphBlock::pack($this->viewport(), $placed, $color),
                $textures,
                $factors[0],
                $factors[1],
                $factors[2],
                $factors[3],
                true,
                StencilMode::NONE,
                $scissor,
            ));
        }
    }

    /**
     * The page on the card with every shape its driver has written. The rows that were written into since
     * are written over, the first of which may hold shapes that were there.
     */
    private function uploadedPage(GlyphPage $page): ?Data
    {
        $this->glyph_pages ??= new WeakMap();
        $kept = $this->glyph_pages[$page] ?? null;
        $filled = $page->filled();

        if (is_null($kept)) {
            $data = $this->data($page->span(0, $page->rows), $page->format, $page->width, $page->rows);

            if (!is_null($data)) {
                $this->glyph_pages[$page] = ['data' => $data, 'filled' => $filled];
            }

            return $data;
        }

        if ($filled > $kept['filled']) {
            $first = intdiv($kept['filled'], $page->width);
            $past = intdiv($filled + $page->width - 1, $page->width);

            if (!$this->update($kept['data'], $page->span($first, $past - $first), $first)) {
                return null;
            }

            $this->glyph_pages[$page] = ['data' => $kept['data'], 'filled' => $filled];
        }

        return $kept['data'];
    }

    /**
     * The compiled shader that reads an encoding, from the last set taken that has one that compiles;
     * null, logged once, when none does.
     */
    private function glyphProgram(string $encoding): mixed
    {
        foreach (array_reverse($this->sets, true) as $name => $set) {
            $shader = $set->reading($encoding);
            $program = is_null($shader) ? null : $this->program($name, $shader->name);

            if (!is_null($program)) {
                return $program;
            }
        }

        $this->refuseGlyphs("no shader set it holds has a shader that reads glyphs written as [{$encoding}] and compiled");

        return null;
    }

    private function refuseGlyphs(string $reason): void
    {
        if (!isset($this->logged_glyphs[$reason])) {
            $this->logged_glyphs[$reason] = true;
            $this->bridge->logFailure("Painter [{$this->name}] drew no text: {$reason}.");
        }
    }

    /**
     * Lets go of every run and page. The meshes and data they held are freed with the painter's own.
     */
    private function forgetGlyphs(): void
    {
        $this->uploaded_glyphs = null;
        $this->glyph_pages = null;
    }

    private static function glyphLayout(): VertexLayout
    {
        return new VertexLayout(
            ShapedPart::stride(),
            VertexStep::INSTANCE,
            new VertexAttribute(0, VertexFormat::FLOAT_2, 0),
            new VertexAttribute(1, VertexFormat::FLOAT_4, 8),
            new VertexAttribute(2, VertexFormat::UINT, 24),
            new VertexAttribute(3, VertexFormat::UINT, 28),
        );
    }
}
