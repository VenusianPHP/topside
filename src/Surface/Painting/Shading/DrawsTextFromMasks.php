<?php

namespace Surface\Painting\Shading;

use Surface\Drawing\CommandBuffer;
use Surface\Contracts\Fonts\SetLine;
use Surface\Contracts\Fonts\SetParagraph;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\Commands\Matrix;
use Surface\Contracts\Drawing\Commands\FillRule;
use Surface\Contracts\Drawing\Commands\GlyphRun;
use Surface\Contracts\Drawing\Commands\BlendMode;
use Surface\Contracts\Drawing\Commands\ImageFilter;
use Surface\Contracts\Painting\PaintsMemory;
use Surface\Contracts\Painting\Shading\ShaderRole;
use Surface\Contracts\Painting\Shading\BlendFactor;
use Surface\Contracts\Painting\Painter as PainterContract;

/**
 * How a shader painter draws text. It opened no font, so a run a library set is drawn from a mask:
 * the library config.painting.text names set the run, and its own painter draws the run in white,
 * through the transform it is drawn with, into memory the size of the run's box on the target. That
 * memory is uploaded once and laid down with the MASK role, a texel to a pixel, so it is sampled
 * NEAREST: a coordinate a device interpolates a little off a texel's centre takes no neighbour in.
 *
 * A run keeps a mask for each way it is drawn. Masks are freed between frames only, since a package
 * may write a pass after its draws are collected and must not read a freed texture.
 */
trait DrawsTextFromMasks
{
    /** @var list<GlyphMask> every mask kept for a run a text library set, so its texture is freed with the run */
    private array $glyph_masks = [];

    /** The text library's painter, and whether this painter brought that library online. */
    private (PainterContract&PaintsMemory)|null $text_painter = null;
    private bool $text_brought_online = false;
    private bool $logged_text = false;

    /** How many frames have begun, which a mask is stamped with when it is drawn. */
    private int $frames_swept = 0;

    /**
     * The library that sets text for this painter: config.painting.text.
     */
    protected function glyphLibrary(): ?string
    {
        return $this->bridge->textLibrary();
    }

    /**
     * What is kept for a run the text library set, by which its masks are found again.
     */
    private function glyphMaskOf(GlyphRun $run): GlyphMask
    {
        return $this->glyph_masks[] = new GlyphMask($run);
    }

    /**
     * Draws a run the text library set. A solid colour is drawn through the mask with the MASK role.
     * Any other source is drawn into a second target over the run's box, which the mask then keeps
     * only where its alpha is.
     */
    private function drawGlyphMask(GlyphMask $mask, float $x, float $y, mixed $source, BlendMode $blend): void
    {
        $run = $mask->run();
        $program = $this->roleProgram(ShaderRole::MASK);
        $transform = $this->trackedTransform()->multiply(new Matrix(1.0, 0.0, 0.0, 1.0, $x, $y));
        $box = is_null($run) ? null : $this->runBox($run, $transform);

        if (is_null($program) || is_null($box)) {
            return;
        }

        $placed = new Matrix($transform->xx, $transform->yx, $transform->xy, $transform->yy, $transform->x0 - $box->x, $transform->y0 - $box->y);
        $made_for = sprintf('%.4F %.4F %.4F %.4F %.4F %.4F %d %d', $placed->xx, $placed->yx, $placed->xy, $placed->yy, $placed->x0, $placed->y0, $box->width, $box->height);

        if (!isset($mask->made[$made_for]) && !$this->makeGlyphMask($mask, $run, $placed, (int) $box->width, (int) $box->height, $made_for)) {
            return;
        }

        $mask->made[$made_for]['frame'] = $this->frames_swept;
        $texture = $mask->made[$made_for];

        if (is_int($source)) {
            $this->maskWith($program, $texture, $box, Matrix::identity(), $source, self::factors($blend), ImageFilter::NEAREST);

            return;
        }

        $inverse = $this->trackedTransform()->inverse();

        if (is_null($inverse)) {
            return;
        }

        // The run's box on the target, as the polygon the tracked transform lands there.
        $corners = [];

        foreach ([[$box->x, $box->y], [$box->x + $box->width, $box->y], [$box->x + $box->width, $box->y + $box->height], [$box->x, $box->y + $box->height]] as [$px, $py]) {
            array_push($corners, ...$inverse->apply($px, $py));
        }

        $this->pushLayerTarget($this->trackedClipBounds(), 1.0, $blend);
        $this->fillPolygons([$corners], $this->trackedTransform(), $source, FillRule::NON_ZERO, BlendMode::NORMAL);
        $this->maskWith($program, $texture, $box, Matrix::identity(), 0xFF << 24 | 0xFFFFFF, [BlendFactor::ZERO, BlendFactor::SRC_ALPHA, BlendFactor::ZERO, BlendFactor::SRC_ALPHA], ImageFilter::NEAREST);
        $this->popLayerTarget();
    }

    /**
     * Where a run's glyphs can land on the target, in whole pixels: the box its library measured,
     * its advance wide from its ascent above the baseline to its descent below, or a paragraph's
     * width and height, with one em around it for glyphs that reach outside their box, through the
     * transform and cut to the target. Null when nothing of it is on the target.
     */
    private function runBox(GlyphRun $run, Matrix $transform): ?Rect
    {
        $geometry = $this->geometry();
        $em = $run->size();
        [$left, $top, $right, $bottom] = match (true) {
            $run instanceof SetParagraph => [0.0, -$run->ascent(), $run->width(), $run->height() - $run->ascent()],
            $run instanceof SetLine => [0.0, -$run->ascent(), $run->advance(), $run->descent()],
            default => [0.0, -$em, $em * max(1, $run->count()), $em],
        };
        $xs = [];
        $ys = [];

        foreach ([[$left - $em, $top - $em], [$right + $em, $top - $em], [$right + $em, $bottom + $em], [$left - $em, $bottom + $em]] as [$px, $py]) {
            [$xs[], $ys[]] = $transform->apply($px, $py);
        }

        $x0 = max(0, (int) floor(min($xs)));
        $y0 = max(0, (int) floor(min($ys)));
        $x1 = min($geometry->width, (int) ceil(max($xs)));
        $y1 = min($geometry->height, (int) ceil(max($ys)));

        return (($x1 > $x0) && ($y1 > $y0)) ? new Rect((float) $x0, (float) $y0, (float) ($x1 - $x0), (float) ($y1 - $y0)) : null;
    }

    /**
     * Has the text library's painter draw the run in white into memory of the box's size, and uploads
     * it as the run's mask; false, logged once, when that library is not there or draws nothing.
     */
    private function makeGlyphMask(GlyphMask $mask, GlyphRun $run, Matrix $placed, int $width, int $height, string $made_for): bool
    {
        $painter = $this->textPainter();
        $texture = null;

        if (!is_null($painter) && $painter->prepare(new SurfaceGeometry($width, $height))) {
            $drawn = new CommandBuffer();
            $drawn->transform($placed);
            $drawn->glyphs($run, 0.0, 0.0, 0xFF << 24 | 0xFFFFFF);
            $drawn->finish();
            $memory = $painter->render($drawn) ? $painter->memory() : null;
            $texture = is_null($memory) ? null : $this->makeTexture(new MaskImage($width, $height, $memory));
        }

        if (is_null($texture)) {
            if (!is_null($painter) && !$this->logged_text) {
                $this->logged_text = true;
                $this->bridge->logFailure("Painter [{$this->name}] drew no text: its text library [{$this->glyphLibrary()}] made no mask of a run.");
            }

            return false;
        }

        $mask->made[$made_for] = ['texture' => $texture, 'width' => $width, 'height' => $height, 'frame' => $this->frames_swept];

        return true;
    }

    /**
     * A painter of the text library, which is brought online when this is the first to ask; null,
     * logged once, when config names no text library, no package registered it, or its painter
     * paints no memory.
     */
    private function textPainter(): (PainterContract&PaintsMemory)|null
    {
        if (is_null($this->text_painter) && !$this->logged_text) {
            $name = $this->glyphLibrary();
            $library = is_null($name) ? null : $this->bridge->library($name);
            $was_online = $library?->online() ?? false;
            $painter = (!is_null($library) && ($was_online || $library->bringOnline())) ? $library->painter("text of {$this->name}") : null;

            if (($painter instanceof PainterContract) && ($painter instanceof PaintsMemory)) {
                $this->text_painter = $painter;
                $this->text_brought_online = !$was_online;
            } else {
                $this->logged_text = true;
                $this->bridge->logFailure(
                    "Painter [{$this->name}] drew no text: config.painting.text names [".($name ?? 'no library').'], and no package registered a painting library of that name that paints memory.',
                );
            }
        }

        return $this->text_painter;
    }

    /**
     * Lets go, between frames, each mask the frame before did not draw and every mask of a run that
     * is gone.
     */
    private function sweepGlyphMasks(): void
    {
        foreach ($this->glyph_masks as $index => $mask) {
            $gone = is_null($mask->run());

            foreach ($mask->made as $made_for => $made) {
                if ($gone || ($made['frame'] < $this->frames_swept)) {
                    $this->freeTexture($made['texture']);
                    unset($mask->made[$made_for]);
                }
            }

            if ($gone) {
                unset($this->glyph_masks[$index]);
            }
        }

        $this->frames_swept++;
    }

    /**
     * Frees every mask, releases the text library's painter, and takes that library offline when
     * this painter brought it online.
     */
    private function releaseGlyphMasks(): void
    {
        foreach ($this->glyph_masks as $mask) {
            foreach ($mask->made as $made) {
                $this->freeTexture($made['texture']);
            }

            $mask->made = [];
        }

        $this->glyph_masks = [];
        $text_painter = $this->text_painter;
        $this->text_painter = null;

        if (!is_null($text_painter)) {
            $text_painter->release();

            if ($this->text_brought_online) {
                $this->bridge->library((string) $this->glyphLibrary())?->takeOffline();
            }
        }

        $this->text_brought_online = false;
    }
}
