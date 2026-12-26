<?php

namespace Surface\Painting\Testing;

use Surface\Drawing\PathBuilder;
use Surface\Drawing\CommandBuffer;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\Commands\Image;
use Surface\Contracts\Drawing\Commands\Matrix;
use Surface\Contracts\Drawing\Commands\Stroke;
use Surface\Contracts\Drawing\Commands\FillRule;
use Surface\Contracts\Drawing\Commands\BlendMode;
use Surface\Contracts\Drawing\Commands\ColorStop;
use Surface\Contracts\Drawing\Commands\ImageFilter;
use Surface\Contracts\Drawing\Commands\Spread;
use Surface\Contracts\Drawing\Commands\ImagePattern;
use Surface\Contracts\Drawing\Commands\LinearGradient;
use Surface\Contracts\Drawing\Commands\RadialGradient;

/**
 * Shared scenes covering all fifteen DrawingCommands and the cases a painter is most likely to get
 * wrong: clips under transforms, gradient and pattern spreads, dashes, masks, nested buffers and
 * layers. They ship in the Painting component so every library package tests against the exact same
 * recordings and expected pixels.
 */
class PaintingScenes
{
    /**
     * Returns every shared scene. Callers painting with a native painter pass images in real pixel
     * memory (SceneImages::build()); without them, placeholder addresses are used, so the recordings
     * can still be inspected or played onto a painter that reads no pixels.
     *
     * @return list<PaintingScene>
     */
    public static function all(?SceneImages $images = null): array
    {
        $images ??= SceneImages::placeholders();

        return [
            self::paintSolid(),
            self::fillRectAndTransform(),
            self::fillPaths(),
            self::strokePath(),
            self::nestedClips(),
            self::layerOverContent(),
            self::linearGradient(),
            self::radialGradient(),
            self::drawImageAndPattern($images->image),
            self::maskOverBackground($images->mask),
            self::nestedBuffer(),
            self::blendModes(),
            self::glyphRunOutline(),
            self::partialRepaint(),
            self::blendInsideClip(),
            self::clipRectTranslated(),
            self::rotatedClipRect(),
            self::disjointClipRects(),
            self::twoClipPaths(),
            self::clipPathUnderTransform(),
            self::clipPathAroundNestedBuffer(),
            self::paintUnderTransform(),
            self::paintInNestedBuffer(),
            self::nestedLayers(),
            self::dashes(),
            self::dashOffset(),
            self::linearGradientRepeat(),
            self::linearGradientReflect(),
            self::radialGradientRepeat(),
            self::radialGradientFocal(),
            self::strokeGradient(),
            self::strokePattern($images->tile),
            self::patternUnderScale($images->tile),
            self::patternMatrix($images->tile),
            self::patternPad($images->tile),
            self::patternReflect($images->tile),
            self::patternInReusedBuffer($images->tile),
            self::patternOrientation($images->tall_tile),
            self::imageOrientation($images->tall_tile),
            self::nonSquareMask($images->wide_mask),
            self::maskInClip($images->mask),
            self::maskUnderTransform($images->mask),
            self::maskGradientSource($images->mask),
        ];
    }

    public static function paintSolid(): PaintingScene
    {
        $buffer = new CommandBuffer();
        $buffer->paint(0xFF << 24 | 0x112233);
        $buffer->finish();

        return new PaintingScene(
            name: 'paint_solid',
            width: 64,
            height: 64,
            buffer: $buffer,
            points: [
                new SamplePoint(16, 16, 0xFF << 24 | 0x112233),
                new SamplePoint(48, 48, 0xFF << 24 | 0x112233),
            ],
        );
    }

    public static function fillRectAndTransform(): PaintingScene
    {
        $buffer = new CommandBuffer();
        $buffer->paint(0xFF << 24);
        $buffer->save();
        $buffer->transform(new Matrix(1.0, 0.0, 0.0, 1.0, 20.0, 10.0));
        $buffer->fillRect(0.0, 0.0, 20.0, 20.0, 0xFF << 24 | 0xFF0000);
        $buffer->restore();
        $buffer->fillRect(0.0, 40.0, 20.0, 20.0, 0xFF << 24 | 0x0000FF);
        $buffer->finish();

        return new PaintingScene(
            name: 'fill_rect_and_transform',
            width: 64,
            height: 64,
            buffer: $buffer,
            points: [
                new SamplePoint(30, 20, 0xFF << 24 | 0xFF0000),
                new SamplePoint(10, 50, 0xFF << 24 | 0x0000FF),
                new SamplePoint(10, 10, 0xFF << 24),
            ],
        );
    }

    public static function fillPaths(): PaintingScene
    {
        // Two concentric squares with the same winding order: NON_ZERO fills the center, EVEN_ODD leaves a hole.
        $concentric = (new PathBuilder())
            ->rect(10.0, 10.0, 40.0, 40.0)
            ->rect(20.0, 20.0, 20.0, 20.0)
            ->path();

        $buffer = new CommandBuffer();
        $buffer->paint(0xFF << 24);
        $buffer->fill($concentric, 0xFF << 24 | 0x00FF00, FillRule::NON_ZERO);
        $buffer->save();
        $buffer->transform(new Matrix(1.0, 0.0, 0.0, 1.0, 60.0, 0.0));
        $buffer->fill($concentric, 0xFF << 24 | 0x0000FF, FillRule::EVEN_ODD);
        $buffer->restore();
        $buffer->finish();

        return new PaintingScene(
            name: 'fill_paths',
            width: 120,
            height: 60,
            buffer: $buffer,
            points: [
                new SamplePoint(15, 30, 0xFF << 24 | 0x00FF00),
                new SamplePoint(30, 30, 0xFF << 24 | 0x00FF00),
                new SamplePoint(75, 30, 0xFF << 24 | 0x0000FF),
                new SamplePoint(90, 30, 0xFF << 24),
            ],
        );
    }

    public static function strokePath(): PaintingScene
    {
        $line = (new PathBuilder())
            ->moveTo(10.0, 32.0)
            ->lineTo(54.0, 32.0)
            ->path();

        $buffer = new CommandBuffer();
        $buffer->paint(0xFF << 24);
        $buffer->stroke($line, new Stroke(width: 12.0), 0xFF << 24 | 0xFFFF00);
        $buffer->finish();

        return new PaintingScene(
            name: 'stroke_path',
            width: 64,
            height: 64,
            buffer: $buffer,
            points: [
                new SamplePoint(32, 32, 0xFF << 24 | 0xFFFF00),
                new SamplePoint(32, 10, 0xFF << 24),
            ],
        );
    }

    public static function nestedClips(): PaintingScene
    {
        $clip_path = (new PathBuilder())
            ->rect(20.0, 20.0, 40.0, 40.0)
            ->path();

        $buffer = new CommandBuffer();
        $buffer->paint(0xFF << 24);
        $buffer->save();
        $buffer->clipRect(10.0, 10.0, 40.0, 40.0);
        $buffer->save();
        $buffer->clipPath($clip_path, FillRule::NON_ZERO);
        // Intersection of [10,50]x[10,50] and [20,60]x[20,60] is [20,50]x[20,50].
        $buffer->fillRect(0.0, 0.0, 64.0, 64.0, 0xFF << 24 | 0xFF00FF);
        $buffer->restore();
        $buffer->restore();
        $buffer->finish();

        return new PaintingScene(
            name: 'nested_clips',
            width: 64,
            height: 64,
            buffer: $buffer,
            points: [
                new SamplePoint(35, 35, 0xFF << 24 | 0xFF00FF),
                new SamplePoint(15, 15, 0xFF << 24),
                new SamplePoint(55, 55, 0xFF << 24),
            ],
        );
    }

    public static function layerOverContent(): PaintingScene
    {
        $buffer = new CommandBuffer();
        $buffer->paint(0xFF << 24 | 0x0000FF);
        $buffer->save();
        $buffer->clipRect(10.0, 10.0, 44.0, 44.0);
        $buffer->beginLayer(0.5, BlendMode::NORMAL);
        $buffer->fillRect(10.0, 10.0, 44.0, 44.0, 0xFF << 24 | 0xFF0000);
        $buffer->endLayer();
        $buffer->restore();
        $buffer->finish();

        return new PaintingScene(
            name: 'layer_over_content',
            width: 64,
            height: 64,
            buffer: $buffer,
            points: [
                new SamplePoint(32, 32, 0xFF << 24 | 0x800080),
                new SamplePoint(4, 4, 0xFF << 24 | 0x0000FF),
            ],
        );
    }

    public static function linearGradient(): PaintingScene
    {
        $gradient = new LinearGradient(
            x0: 0.0,
            y0: 0.0,
            x1: 100.0,
            y1: 0.0,
            stops: [
                new ColorStop(0.0, 0xFF << 24 | 0xFF0000),
                new ColorStop(0.4, 0xFF << 24 | 0xFF0000),
                new ColorStop(0.6, 0xFF << 24 | 0x0000FF),
                new ColorStop(1.0, 0xFF << 24 | 0x0000FF),
            ],
        );

        $buffer = new CommandBuffer();
        $buffer->fillRect(0.0, 0.0, 100.0, 40.0, $gradient);
        $buffer->finish();

        return new PaintingScene(
            name: 'linear_gradient',
            width: 100,
            height: 40,
            buffer: $buffer,
            points: [
                new SamplePoint(15, 20, 0xFF << 24 | 0xFF0000),
                new SamplePoint(85, 20, 0xFF << 24 | 0x0000FF),
            ],
        );
    }

    public static function radialGradient(): PaintingScene
    {
        $gradient = new RadialGradient(
            cx: 50.0,
            cy: 50.0,
            radius: 40.0,
            fx: 50.0,
            fy: 50.0,
            focal_radius: 0.0,
            stops: [
                new ColorStop(0.0, 0xFF << 24 | 0x00FF00),
                new ColorStop(0.4, 0xFF << 24 | 0x00FF00),
                new ColorStop(0.6, 0xFF << 24 | 0x0000FF),
                new ColorStop(1.0, 0xFF << 24 | 0x0000FF),
            ],
        );

        $buffer = new CommandBuffer();
        $buffer->fillRect(0.0, 0.0, 100.0, 100.0, $gradient);
        $buffer->finish();

        return new PaintingScene(
            name: 'radial_gradient',
            width: 100,
            height: 100,
            buffer: $buffer,
            points: [
                new SamplePoint(50, 50, 0xFF << 24 | 0x00FF00),
                new SamplePoint(85, 50, 0xFF << 24 | 0x0000FF),
            ],
        );
    }

    public static function drawImageAndPattern(Image $image): PaintingScene
    {
        $pattern = new ImagePattern(
            image: $image,
            matrix: Matrix::identity(),
        );

        $buffer = new CommandBuffer();
        $buffer->paint(0xFF << 24);
        $buffer->drawImage(
            $image,
            new Rect(0.0, 0.0, 16.0, 16.0),
            new Rect(8.0, 8.0, 24.0, 24.0),
            1.0,
            ImageFilter::NEAREST,
        );
        $buffer->fillRect(40.0, 8.0, 24.0, 24.0, $pattern);
        $buffer->finish();

        return new PaintingScene(
            name: 'draw_image_and_pattern',
            width: 72,
            height: 40,
            buffer: $buffer,
            points: [
                new SamplePoint(20, 20, 0xFF << 24 | 0x00FF00),
                new SamplePoint(52, 20, 0xFF << 24 | 0x00FF00),
                new SamplePoint(2, 2, 0xFF << 24),
            ],
        );
    }

    public static function maskOverBackground(Image $mask): PaintingScene
    {
        $buffer = new CommandBuffer();
        $buffer->paint(0xFF << 24);
        $buffer->mask($mask, 16.0, 16.0, 0xFF << 24 | 0x00FFFF);
        $buffer->finish();

        return new PaintingScene(
            name: 'mask_over_background',
            width: 64,
            height: 64,
            buffer: $buffer,
            points: [
                new SamplePoint(32, 32, 0xFF << 24 | 0x00FFFF),
                new SamplePoint(4, 4, 0xFF << 24),
            ],
        );
    }

    public static function nestedBuffer(): PaintingScene
    {
        $child = new CommandBuffer();
        $child->transform(new Matrix(1.0, 0.0, 0.0, 1.0, 20.0, 20.0));
        $child->fillRect(0.0, 0.0, 24.0, 24.0, 0xFF << 24 | 0x00FF00);
        $child->finish();

        $parent = new CommandBuffer();
        $parent->paint(0xFF << 24);
        $parent->drawBuffer($child);
        // Child's transform must not leak out of drawBuffer().
        $parent->fillRect(0.0, 0.0, 16.0, 16.0, 0xFF << 24 | 0xFF0000);
        $parent->finish();

        return new PaintingScene(
            name: 'nested_buffer',
            width: 64,
            height: 64,
            buffer: $parent,
            points: [
                new SamplePoint(32, 32, 0xFF << 24 | 0x00FF00),
                new SamplePoint(8, 8, 0xFF << 24 | 0xFF0000),
                new SamplePoint(56, 56, 0xFF << 24),
            ],
        );
    }

    public static function blendModes(): PaintingScene
    {
        // Backdrop D = (0.8, 0.4, 0.2) = 0xFFCC6633; Source S = (0.4, 0.8, 0.6) = 0xFF66CC99.
        $backdrop = 0xFF << 24 | 0xCC6633;
        $source = 0xFF << 24 | 0x66CC99;

        $expected = [
            [BlendMode::NORMAL, 0xFF << 24 | 0x66CC99],
            [BlendMode::MULTIPLY, 0xFF << 24 | 0x52521F],
            [BlendMode::SCREEN, 0xFF << 24 | 0xE0E0AD],
            [BlendMode::OVERLAY, 0xFF << 24 | 0xC2A33D],
            [BlendMode::DARKEN, 0xFF << 24 | 0x666633],
            [BlendMode::LIGHTEN, 0xFF << 24 | 0xCCCC99],
            [BlendMode::COLOR_DODGE, 0xFF << 24 | 0xFFFF80],
            [BlendMode::COLOR_BURN, 0xFF << 24 | 0x804000],
            [BlendMode::HARD_LIGHT, 0xFF << 24 | 0xA3C25C],
            [BlendMode::SOFT_LIGHT, 0xFF << 24 | 0xC48A40],
            [BlendMode::DIFFERENCE, 0xFF << 24 | 0x666666],
            [BlendMode::EXCLUSION, 0xFF << 24 | 0x8F8F8F],
            [BlendMode::ADD, 0xFF << 24 | 0xFFFFCC],
        ];

        $tile = 20;
        $buffer = new CommandBuffer();
        $buffer->paint($backdrop);

        $points = [];

        foreach ($expected as $index => [$mode, $argb]) {
            $x = $index * $tile;
            $buffer->fillRect((float) $x, 0.0, (float) $tile, (float) $tile, $source, $mode);
            $points[] = new SamplePoint(
                x: $x + 10,
                y: 10,
                expected_argb: $argb,
                blend_mode: $mode,
                fallback_argb: $source,
            );
        }

        $buffer->finish();

        return new PaintingScene(
            name: 'blend_modes',
            width: count($expected) * $tile,
            height: $tile,
            buffer: $buffer,
            points: $points,
        );
    }

    public static function glyphRunOutline(): PaintingScene
    {
        $outline = (new PathBuilder())
            ->rect(0.0, 0.0, 24.0, 24.0)
            ->path();

        $run = new OutlineGlyphRun($outline);

        $buffer = new CommandBuffer();
        $buffer->paint(0xFF << 24);
        $buffer->glyphs($run, 20.0, 20.0, 0xFF << 24 | 0xFFFFFF);
        $buffer->finish();

        return new PaintingScene(
            name: 'glyph_run_outline',
            width: 64,
            height: 64,
            buffer: $buffer,
            points: [
                new SamplePoint(32, 32, 0xFF << 24 | 0xFFFFFF),
                new SamplePoint(8, 8, 0xFF << 24),
            ],
        );
    }

    public static function partialRepaint(): PaintingScene
    {
        $first = new CommandBuffer();
        $first->paint(0xFF << 24 | 0xFF0000);
        $first->finish();

        $second = new CommandBuffer();
        $second->paint(0xFF << 24 | 0x0000FF);
        $second->finish();

        return new PaintingScene(
            name: 'partial_repaint',
            width: 64,
            height: 64,
            buffer: $first,
            points: [
                new SamplePoint(32, 32, 0xFF << 24 | 0x0000FF),
                new SamplePoint(8, 8, 0xFF << 24 | 0xFF0000),
            ],
            second_buffer: $second,
            changed: [new Rect(20.0, 20.0, 24.0, 24.0)],
        );
    }

    /**
     * MULTIPLY inside a clip: the blend reads the backdrop under the clip.
     */
    public static function blendInsideClip(): PaintingScene
    {
        $buffer = new CommandBuffer();
        $buffer->paint(0xFF << 24 | 0xCC6633);
        $buffer->save();
        $buffer->clipRect(10.0, 10.0, 20.0, 20.0);
        $buffer->fillRect(0.0, 0.0, 64.0, 64.0, 0xFF << 24 | 0x66CC99, BlendMode::MULTIPLY);
        $buffer->restore();
        $buffer->finish();

        return new PaintingScene(
            name: 'blend_inside_clip',
            width: 64,
            height: 64,
            buffer: $buffer,
            points: [
                new SamplePoint(20, 20, 0xFF << 24 | 0x52521F, BlendMode::MULTIPLY, 0xFF << 24 | 0x66CC99),
                new SamplePoint(5, 5, 0xFF << 24 | 0xCC6633),
                new SamplePoint(40, 40, 0xFF << 24 | 0xCC6633),
            ],
        );
    }

    /**
     * A clip rectangle set under a translation, then a fill under the same translation.
     */
    public static function clipRectTranslated(): PaintingScene
    {
        $buffer = new CommandBuffer();
        $buffer->paint(0xFF << 24);
        $buffer->save();
        $buffer->transform(new Matrix(1.0, 0.0, 0.0, 1.0, 16.0, 16.0));
        $buffer->clipRect(0.0, 0.0, 16.0, 16.0);
        $buffer->fillRect(0.0, 0.0, 64.0, 64.0, 0xFF << 24 | 0xFF0000);
        $buffer->restore();
        $buffer->finish();

        return new PaintingScene(
            name: 'clip_rect_translated',
            width: 64,
            height: 64,
            buffer: $buffer,
            points: [
                new SamplePoint(24, 24, 0xFF << 24 | 0xFF0000),
                new SamplePoint(8, 8, 0xFF << 24),
                new SamplePoint(40, 40, 0xFF << 24),
            ],
        );
    }

    /**
     * A clip rectangle under a 45 degree rotation is a diamond, not its bounding box.
     */
    public static function rotatedClipRect(): PaintingScene
    {
        $buffer = new CommandBuffer();
        $buffer->paint(0xFF << 24);
        $buffer->save();
        $buffer->transform(self::rotationAbout(45.0, 32.0, 32.0));
        $buffer->clipRect(16.0, 16.0, 32.0, 32.0);
        $buffer->fillRect(0.0, 0.0, 64.0, 64.0, 0xFF << 24 | 0x00FF00);
        $buffer->restore();
        $buffer->finish();

        // The diamond is |x - 32| + |y - 32| <= 22.6.
        return new PaintingScene(
            name: 'rotated_clip_rect',
            width: 64,
            height: 64,
            buffer: $buffer,
            points: [
                new SamplePoint(32, 32, 0xFF << 24 | 0x00FF00),
                new SamplePoint(32, 13, 0xFF << 24 | 0x00FF00),
                new SamplePoint(50, 32, 0xFF << 24 | 0x00FF00),
                new SamplePoint(13, 13, 0xFF << 24),
                new SamplePoint(50, 50, 0xFF << 24),
            ],
        );
    }

    /**
     * Two clip rectangles that do not overlap leave nothing to draw.
     */
    public static function disjointClipRects(): PaintingScene
    {
        $buffer = new CommandBuffer();
        $buffer->paint(0xFF << 24);
        $buffer->save();
        $buffer->clipRect(0.0, 0.0, 20.0, 20.0);
        $buffer->clipRect(40.0, 40.0, 20.0, 20.0);
        $buffer->fillRect(0.0, 0.0, 64.0, 64.0, 0xFF << 24 | 0xFF0000);
        $buffer->restore();
        $buffer->finish();

        return new PaintingScene(
            name: 'disjoint_clip_rects',
            width: 64,
            height: 64,
            buffer: $buffer,
            points: [
                new SamplePoint(10, 10, 0xFF << 24),
                new SamplePoint(50, 50, 0xFF << 24),
                new SamplePoint(30, 30, 0xFF << 24),
            ],
        );
    }

    /**
     * Two clip paths intersect.
     */
    public static function twoClipPaths(): PaintingScene
    {
        $buffer = new CommandBuffer();
        $buffer->paint(0xFF << 24);
        $buffer->save();
        $buffer->clipPath((new PathBuilder())->ellipse(20.0, 20.0, 24.0, 24.0)->path());
        $buffer->clipPath((new PathBuilder())->ellipse(44.0, 44.0, 24.0, 24.0)->path());
        $buffer->fillRect(0.0, 0.0, 64.0, 64.0, 0xFF << 24 | 0xFF0000);
        $buffer->restore();
        $buffer->finish();

        return new PaintingScene(
            name: 'two_clip_paths',
            width: 64,
            height: 64,
            buffer: $buffer,
            points: [
                new SamplePoint(32, 32, 0xFF << 24 | 0xFF0000),
                new SamplePoint(10, 10, 0xFF << 24),
                new SamplePoint(54, 54, 0xFF << 24),
            ],
        );
    }

    /**
     * A clip path keeps the transform it was set under after the transform changes.
     */
    public static function clipPathUnderTransform(): PaintingScene
    {
        $buffer = new CommandBuffer();
        $buffer->paint(0xFF << 24);
        $buffer->save();
        $buffer->transform(new Matrix(1.0, 0.0, 0.0, 1.0, 20.0, 20.0));
        $buffer->clipPath((new PathBuilder())->ellipse(10.0, 10.0, 12.0, 12.0)->path());
        $buffer->transform(new Matrix(1.0, 0.0, 0.0, 1.0, -20.0, -20.0));
        $buffer->fillRect(0.0, 0.0, 64.0, 64.0, 0xFF << 24 | 0xFF0000);
        $buffer->restore();
        $buffer->finish();

        return new PaintingScene(
            name: 'clip_path_under_transform',
            width: 64,
            height: 64,
            buffer: $buffer,
            points: [
                new SamplePoint(30, 30, 0xFF << 24 | 0xFF0000),
                new SamplePoint(10, 10, 0xFF << 24),
                new SamplePoint(50, 50, 0xFF << 24),
            ],
        );
    }

    /**
     * A nested buffer drawn inside a clip path is clipped by it.
     */
    public static function clipPathAroundNestedBuffer(): PaintingScene
    {
        $child = new CommandBuffer();
        $child->fillRect(0.0, 0.0, 64.0, 64.0, 0xFF << 24 | 0x00FF00);
        $child->finish();

        $buffer = new CommandBuffer();
        $buffer->paint(0xFF << 24);
        $buffer->save();
        $buffer->clipPath((new PathBuilder())->ellipse(32.0, 32.0, 16.0, 16.0)->path());
        $buffer->drawBuffer($child);
        $buffer->restore();
        $buffer->finish();

        return new PaintingScene(
            name: 'clip_path_around_nested_buffer',
            width: 64,
            height: 64,
            buffer: $buffer,
            points: [
                new SamplePoint(32, 32, 0xFF << 24 | 0x00FF00),
                new SamplePoint(8, 8, 0xFF << 24),
                new SamplePoint(56, 56, 0xFF << 24),
            ],
        );
    }

    /**
     * paint() covers the whole clip whatever the transform.
     */
    public static function paintUnderTransform(): PaintingScene
    {
        $buffer = new CommandBuffer();
        $buffer->paint(0xFF << 24);
        $buffer->save();
        $buffer->transform(new Matrix(0.5, 0.0, 0.0, 0.5, 10.0, 10.0));
        $buffer->paint(0xFF << 24 | 0xFF0000);
        $buffer->restore();
        $buffer->finish();

        return new PaintingScene(
            name: 'paint_under_transform',
            width: 64,
            height: 64,
            buffer: $buffer,
            points: [
                new SamplePoint(2, 2, 0xFF << 24 | 0xFF0000),
                new SamplePoint(32, 32, 0xFF << 24 | 0xFF0000),
                new SamplePoint(60, 60, 0xFF << 24 | 0xFF0000),
            ],
        );
    }

    /**
     * paint() inside a nested buffer drawn under a transform still covers the whole clip.
     */
    public static function paintInNestedBuffer(): PaintingScene
    {
        $child = new CommandBuffer();
        $child->paint(0xFF << 24 | 0x00FF00);
        $child->finish();

        $buffer = new CommandBuffer();
        $buffer->paint(0xFF << 24);
        $buffer->save();
        $buffer->transform(new Matrix(1.0, 0.0, 0.0, 1.0, 20.0, 20.0));
        $buffer->drawBuffer($child);
        $buffer->restore();
        $buffer->finish();

        return new PaintingScene(
            name: 'paint_in_nested_buffer',
            width: 64,
            height: 64,
            buffer: $buffer,
            points: [
                new SamplePoint(4, 4, 0xFF << 24 | 0x00FF00),
                new SamplePoint(32, 32, 0xFF << 24 | 0x00FF00),
                new SamplePoint(60, 60, 0xFF << 24 | 0x00FF00),
            ],
        );
    }

    /**
     * A nested buffer filled with a pattern, drawn first inside a narrow clip and then lower down
     * with no clip. The second drawing covers the whole rectangle, though the first needed one tile
     * only: a painter that keeps a nested buffer must not keep tiles laid for one placement.
     */
    public static function patternInReusedBuffer(Image $tile): PaintingScene
    {
        $child = new CommandBuffer();
        $child->fillRect(
            0.0,
            0.0,
            32.0,
            16.0,
            new ImagePattern($tile, Matrix::identity(), Spread::REPEAT, ImageFilter::NEAREST),
        );
        $child->finish();

        $buffer = new CommandBuffer();
        $buffer->paint(0xFF << 24);
        $buffer->save();
        $buffer->clipRect(0.0, 0.0, 8.0, 16.0);
        $buffer->drawBuffer($child);
        $buffer->restore();
        $buffer->save();
        $buffer->transform(new Matrix(1.0, 0.0, 0.0, 1.0, 0.0, 16.0));
        $buffer->drawBuffer($child);
        $buffer->restore();
        $buffer->finish();

        return new PaintingScene(
            name: 'pattern_in_reused_buffer',
            width: 32,
            height: 32,
            buffer: $buffer,
            points: [
                new SamplePoint(4, 4, 0xFF << 24 | 0xFF0000),
                new SamplePoint(12, 4, 0xFF << 24),
                new SamplePoint(4, 20, 0xFF << 24 | 0xFF0000),
                new SamplePoint(12, 20, 0xFF << 24 | 0x0000FF),
                new SamplePoint(20, 20, 0xFF << 24 | 0xFF0000),
                new SamplePoint(28, 20, 0xFF << 24 | 0x0000FF),
            ],
        );
    }

    /**
     * A layer inside a layer keeps the outer layer's opacity.
     */
    public static function nestedLayers(): PaintingScene
    {
        $buffer = new CommandBuffer();
        $buffer->paint(0xFF << 24 | 0x0000FF);
        $buffer->beginLayer(0.5);
        $buffer->beginLayer(1.0);
        $buffer->fillRect(16.0, 16.0, 32.0, 32.0, 0xFF << 24 | 0xFF0000);
        $buffer->endLayer();
        $buffer->endLayer();
        $buffer->finish();

        return new PaintingScene(
            name: 'nested_layers',
            width: 64,
            height: 64,
            buffer: $buffer,
            points: [
                new SamplePoint(32, 32, 0xFF << 24 | 0x800080),
                new SamplePoint(4, 4, 0xFF << 24 | 0x0000FF),
            ],
        );
    }

    /**
     * Dashes of 8 on, 8 off along a line from x = 4: on over [4, 12), [20, 28), [36, 44), [52, 60).
     */
    public static function dashes(): PaintingScene
    {
        $buffer = new CommandBuffer();
        $buffer->paint(0xFF << 24);
        $buffer->stroke(
            (new PathBuilder())->moveTo(4.0, 16.0)->lineTo(60.0, 16.0)->path(),
            new Stroke(width: 8.0, dashes: [8.0, 8.0]),
            0xFF << 24 | 0xFFFFFF,
        );
        $buffer->finish();

        return new PaintingScene(
            name: 'dashes',
            width: 64,
            height: 32,
            buffer: $buffer,
            points: [
                new SamplePoint(8, 16, 0xFF << 24 | 0xFFFFFF),
                new SamplePoint(16, 16, 0xFF << 24),
                new SamplePoint(24, 16, 0xFF << 24 | 0xFFFFFF),
                new SamplePoint(32, 16, 0xFF << 24),
                new SamplePoint(56, 16, 0xFF << 24 | 0xFFFFFF),
                new SamplePoint(8, 26, 0xFF << 24),
            ],
        );
    }

    /**
     * The same dashes started 4 into the pattern: on over [4, 8), [16, 24), [32, 40), [48, 56).
     */
    public static function dashOffset(): PaintingScene
    {
        $buffer = new CommandBuffer();
        $buffer->paint(0xFF << 24);
        $buffer->stroke(
            (new PathBuilder())->moveTo(4.0, 16.0)->lineTo(60.0, 16.0)->path(),
            new Stroke(width: 8.0, dashes: [8.0, 8.0], dash_offset: 4.0),
            0xFF << 24 | 0xFFFFFF,
        );
        $buffer->finish();

        return new PaintingScene(
            name: 'dash_offset',
            width: 64,
            height: 32,
            buffer: $buffer,
            points: [
                new SamplePoint(5, 16, 0xFF << 24 | 0xFFFFFF),
                new SamplePoint(12, 16, 0xFF << 24),
                new SamplePoint(20, 16, 0xFF << 24 | 0xFFFFFF),
                new SamplePoint(28, 16, 0xFF << 24),
                new SamplePoint(36, 16, 0xFF << 24 | 0xFFFFFF),
                new SamplePoint(44, 16, 0xFF << 24),
            ],
        );
    }

    /**
     * A linear gradient 20 wide, repeated: red over [0, 8), blue over [12, 20), and again every 20.
     */
    public static function linearGradientRepeat(): PaintingScene
    {
        $buffer = new CommandBuffer();
        $buffer->fillRect(0.0, 0.0, 100.0, 20.0, new LinearGradient(0.0, 0.0, 20.0, 0.0, self::redToBlue(), Spread::REPEAT));
        $buffer->finish();

        return new PaintingScene(
            name: 'linear_gradient_repeat',
            width: 100,
            height: 20,
            buffer: $buffer,
            points: [
                new SamplePoint(4, 10, 0xFF << 24 | 0xFF0000),
                new SamplePoint(16, 10, 0xFF << 24 | 0x0000FF),
                new SamplePoint(24, 10, 0xFF << 24 | 0xFF0000),
                new SamplePoint(36, 10, 0xFF << 24 | 0x0000FF),
                new SamplePoint(84, 10, 0xFF << 24 | 0xFF0000),
            ],
        );
    }

    /**
     * The same gradient reflected: every second period runs blue to red.
     */
    public static function linearGradientReflect(): PaintingScene
    {
        $buffer = new CommandBuffer();
        $buffer->fillRect(0.0, 0.0, 100.0, 20.0, new LinearGradient(0.0, 0.0, 20.0, 0.0, self::redToBlue(), Spread::REFLECT));
        $buffer->finish();

        return new PaintingScene(
            name: 'linear_gradient_reflect',
            width: 100,
            height: 20,
            buffer: $buffer,
            points: [
                new SamplePoint(4, 10, 0xFF << 24 | 0xFF0000),
                new SamplePoint(16, 10, 0xFF << 24 | 0x0000FF),
                new SamplePoint(24, 10, 0xFF << 24 | 0x0000FF),
                new SamplePoint(36, 10, 0xFF << 24 | 0xFF0000),
                new SamplePoint(44, 10, 0xFF << 24 | 0xFF0000),
            ],
        );
    }

    /**
     * A radial gradient of radius 20, repeated outward: green near each multiple of 20, blue just inside it.
     */
    public static function radialGradientRepeat(): PaintingScene
    {
        $gradient = new RadialGradient(50.0, 50.0, 20.0, 50.0, 50.0, 0.0, [
            new ColorStop(0.0, 0xFF << 24 | 0x00FF00),
            new ColorStop(0.4, 0xFF << 24 | 0x00FF00),
            new ColorStop(0.6, 0xFF << 24 | 0x0000FF),
            new ColorStop(1.0, 0xFF << 24 | 0x0000FF),
        ], Spread::REPEAT);

        $buffer = new CommandBuffer();
        $buffer->fillRect(0.0, 0.0, 100.0, 100.0, $gradient);
        $buffer->finish();

        return new PaintingScene(
            name: 'radial_gradient_repeat',
            width: 100,
            height: 100,
            buffer: $buffer,
            points: [
                new SamplePoint(54, 50, 0xFF << 24 | 0x00FF00),
                new SamplePoint(66, 50, 0xFF << 24 | 0x0000FF),
                new SamplePoint(74, 50, 0xFF << 24 | 0x00FF00),
                new SamplePoint(86, 50, 0xFF << 24 | 0x0000FF),
            ],
        );
    }

    /**
     * A radial gradient whose focal point sits 20 left of its centre. At (64, 50) the gradient is
     * past its edge stop seen from the focal point, but not seen from the centre, which is what a
     * library without focal points draws.
     */
    public static function radialGradientFocal(): PaintingScene
    {
        $gradient = new RadialGradient(50.0, 50.0, 40.0, 30.0, 50.0, 0.0, [
            new ColorStop(0.0, 0xFF << 24 | 0x00FF00),
            new ColorStop(0.45, 0xFF << 24 | 0x00FF00),
            new ColorStop(0.5, 0xFF << 24 | 0x0000FF),
            new ColorStop(1.0, 0xFF << 24 | 0x0000FF),
        ]);

        $buffer = new CommandBuffer();
        $buffer->fillRect(0.0, 0.0, 100.0, 100.0, $gradient);
        $buffer->finish();

        return new PaintingScene(
            name: 'radial_gradient_focal',
            width: 100,
            height: 100,
            buffer: $buffer,
            points: [
                new SamplePoint(40, 50, 0xFF << 24 | 0x00FF00),
                new SamplePoint(64, 50, 0xFF << 24 | 0x0000FF, fallback_argb: 0xFF << 24 | 0x00FF00),
            ],
        );
    }

    /**
     * A stroke painted with a gradient.
     */
    public static function strokeGradient(): PaintingScene
    {
        $buffer = new CommandBuffer();
        $buffer->paint(0xFF << 24);
        $buffer->stroke(
            (new PathBuilder())->moveTo(4.0, 16.0)->lineTo(60.0, 16.0)->path(),
            new Stroke(width: 8.0),
            new LinearGradient(0.0, 0.0, 64.0, 0.0, self::redToBlue()),
        );
        $buffer->finish();

        return new PaintingScene(
            name: 'stroke_gradient',
            width: 64,
            height: 32,
            buffer: $buffer,
            points: [
                new SamplePoint(10, 16, 0xFF << 24 | 0xFF0000),
                new SamplePoint(54, 16, 0xFF << 24 | 0x0000FF),
                new SamplePoint(32, 4, 0xFF << 24),
            ],
        );
    }

    /**
     * A stroke painted with the red and blue tile, repeated.
     */
    public static function strokePattern(Image $tile): PaintingScene
    {
        $buffer = new CommandBuffer();
        $buffer->paint(0xFF << 24);
        $buffer->stroke(
            (new PathBuilder())->moveTo(0.0, 16.0)->lineTo(64.0, 16.0)->path(),
            new Stroke(width: 8.0),
            new ImagePattern($tile, Matrix::identity(), Spread::REPEAT, ImageFilter::NEAREST),
        );
        $buffer->finish();

        return new PaintingScene(
            name: 'stroke_pattern',
            width: 64,
            height: 32,
            buffer: $buffer,
            points: [
                new SamplePoint(4, 16, 0xFF << 24 | 0xFF0000),
                new SamplePoint(12, 16, 0xFF << 24 | 0x0000FF),
                new SamplePoint(20, 16, 0xFF << 24 | 0xFF0000),
                new SamplePoint(44, 16, 0xFF << 24 | 0x0000FF),
                new SamplePoint(4, 4, 0xFF << 24),
            ],
        );
    }

    /**
     * The tile repeated under a scale of one half: every tile is 8 wide on the target, all the way across.
     */
    public static function patternUnderScale(Image $tile): PaintingScene
    {
        $buffer = new CommandBuffer();
        $buffer->save();
        $buffer->transform(new Matrix(0.5, 0.0, 0.0, 0.5, 0.0, 0.0));
        $buffer->fillRect(0.0, 0.0, 128.0, 64.0, new ImagePattern($tile, Matrix::identity(), Spread::REPEAT, ImageFilter::NEAREST));
        $buffer->restore();
        $buffer->finish();

        return new PaintingScene(
            name: 'pattern_under_scale',
            width: 64,
            height: 32,
            buffer: $buffer,
            points: [
                new SamplePoint(1, 4, 0xFF << 24 | 0xFF0000),
                new SamplePoint(6, 4, 0xFF << 24 | 0x0000FF),
                new SamplePoint(49, 4, 0xFF << 24 | 0xFF0000),
                new SamplePoint(62, 28, 0xFF << 24 | 0x0000FF),
            ],
        );
    }

    /**
     * The tile repeated from 4 to the right of the origin.
     */
    public static function patternMatrix(Image $tile): PaintingScene
    {
        $pattern = new ImagePattern($tile, new Matrix(1.0, 0.0, 0.0, 1.0, 4.0, 0.0), Spread::REPEAT, ImageFilter::NEAREST);

        $buffer = new CommandBuffer();
        $buffer->fillRect(0.0, 0.0, 64.0, 32.0, $pattern);
        $buffer->finish();

        return new PaintingScene(
            name: 'pattern_matrix',
            width: 64,
            height: 32,
            buffer: $buffer,
            points: [
                new SamplePoint(2, 4, 0xFF << 24 | 0x0000FF),
                new SamplePoint(6, 4, 0xFF << 24 | 0xFF0000),
                new SamplePoint(14, 4, 0xFF << 24 | 0x0000FF),
                new SamplePoint(22, 4, 0xFF << 24 | 0xFF0000),
            ],
        );
    }

    /**
     * The tile padded: its edge pixels extend past it, so past x = 16 it is blue where a repeat would
     * be red (x = 36 and 52).
     */
    public static function patternPad(Image $tile): PaintingScene
    {
        $buffer = new CommandBuffer();
        $buffer->fillRect(0.0, 0.0, 64.0, 32.0, new ImagePattern($tile, Matrix::identity(), Spread::PAD, ImageFilter::NEAREST));
        $buffer->finish();

        return new PaintingScene(
            name: 'pattern_pad',
            width: 64,
            height: 32,
            buffer: $buffer,
            points: [
                new SamplePoint(4, 4, 0xFF << 24 | 0xFF0000),
                new SamplePoint(12, 4, 0xFF << 24 | 0x0000FF),
                new SamplePoint(36, 4, 0xFF << 24 | 0x0000FF),
                new SamplePoint(4, 24, 0xFF << 24 | 0xFF0000),
                new SamplePoint(52, 24, 0xFF << 24 | 0x0000FF),
            ],
        );
    }

    /**
     * The tile reflected: every second tile is mirrored, blue then red.
     */
    public static function patternReflect(Image $tile): PaintingScene
    {
        $buffer = new CommandBuffer();
        $buffer->fillRect(0.0, 0.0, 64.0, 32.0, new ImagePattern($tile, Matrix::identity(), Spread::REFLECT, ImageFilter::NEAREST));
        $buffer->finish();

        return new PaintingScene(
            name: 'pattern_reflect',
            width: 64,
            height: 32,
            buffer: $buffer,
            points: [
                new SamplePoint(4, 4, 0xFF << 24 | 0xFF0000),
                new SamplePoint(20, 4, 0xFF << 24 | 0x0000FF),
                new SamplePoint(28, 4, 0xFF << 24 | 0xFF0000),
                new SamplePoint(36, 4, 0xFF << 24 | 0xFF0000),
            ],
        );
    }

    /**
     * The tile that is red over blue, repeated: a tile drawn upside down puts blue at the top.
     */
    public static function patternOrientation(Image $tall_tile): PaintingScene
    {
        $buffer = new CommandBuffer();
        $buffer->fillRect(0.0, 0.0, 32.0, 32.0, new ImagePattern($tall_tile, Matrix::identity(), Spread::REPEAT, ImageFilter::NEAREST));
        $buffer->finish();

        return new PaintingScene(
            name: 'pattern_orientation',
            width: 32,
            height: 32,
            buffer: $buffer,
            points: [
                new SamplePoint(4, 4, 0xFF << 24 | 0xFF0000),
                new SamplePoint(4, 12, 0xFF << 24 | 0x0000FF),
                new SamplePoint(20, 20, 0xFF << 24 | 0xFF0000),
                new SamplePoint(20, 28, 0xFF << 24 | 0x0000FF),
            ],
        );
    }

    /**
     * The red over blue image drawn at 8, 8 at twice its size: its first row is at the top.
     */
    public static function imageOrientation(Image $tall_tile): PaintingScene
    {
        $buffer = new CommandBuffer();
        $buffer->paint(0xFF << 24);
        $buffer->drawImage($tall_tile, new Rect(0.0, 0.0, 16.0, 16.0), new Rect(8.0, 8.0, 32.0, 32.0), 1.0, ImageFilter::NEAREST);
        $buffer->finish();

        return new PaintingScene(
            name: 'image_orientation',
            width: 48,
            height: 48,
            buffer: $buffer,
            points: [
                new SamplePoint(16, 12, 0xFF << 24 | 0xFF0000),
                new SamplePoint(16, 36, 0xFF << 24 | 0x0000FF),
                new SamplePoint(4, 4, 0xFF << 24),
                new SamplePoint(44, 44, 0xFF << 24),
            ],
        );
    }

    /**
     * A mask 32 wide and 8 high.
     */
    public static function nonSquareMask(Image $wide_mask): PaintingScene
    {
        $buffer = new CommandBuffer();
        $buffer->paint(0xFF << 24);
        $buffer->mask($wide_mask, 16.0, 16.0, 0xFF << 24 | 0x00FFFF);
        $buffer->finish();

        return new PaintingScene(
            name: 'non_square_mask',
            width: 64,
            height: 64,
            buffer: $buffer,
            points: [
                new SamplePoint(20, 20, 0xFF << 24 | 0x00FFFF),
                new SamplePoint(44, 20, 0xFF << 24 | 0x00FFFF),
                new SamplePoint(20, 28, 0xFF << 24),
                new SamplePoint(4, 4, 0xFF << 24),
            ],
        );
    }

    /**
     * A mask drawn inside a clip that cuts it in half.
     */
    public static function maskInClip(Image $mask): PaintingScene
    {
        $buffer = new CommandBuffer();
        $buffer->paint(0xFF << 24);
        $buffer->save();
        $buffer->clipRect(0.0, 0.0, 32.0, 64.0);
        $buffer->mask($mask, 16.0, 16.0, 0xFF << 24 | 0x00FFFF);
        $buffer->restore();
        $buffer->finish();

        return new PaintingScene(
            name: 'mask_in_clip',
            width: 64,
            height: 64,
            buffer: $buffer,
            points: [
                new SamplePoint(24, 24, 0xFF << 24 | 0x00FFFF),
                new SamplePoint(40, 24, 0xFF << 24),
                new SamplePoint(8, 8, 0xFF << 24),
            ],
        );
    }

    /**
     * A 32 by 32 mask under a scale of one half and a translation: it covers [20, 36) by [4, 20).
     */
    public static function maskUnderTransform(Image $mask): PaintingScene
    {
        $buffer = new CommandBuffer();
        $buffer->paint(0xFF << 24);
        $buffer->save();
        $buffer->transform(new Matrix(0.5, 0.0, 0.0, 0.5, 20.0, 4.0));
        $buffer->mask($mask, 0.0, 0.0, 0xFF << 24 | 0x00FFFF);
        $buffer->restore();
        $buffer->finish();

        return new PaintingScene(
            name: 'mask_under_transform',
            width: 64,
            height: 64,
            buffer: $buffer,
            points: [
                new SamplePoint(28, 12, 0xFF << 24 | 0x00FFFF),
                new SamplePoint(40, 12, 0xFF << 24),
                new SamplePoint(28, 24, 0xFF << 24),
                new SamplePoint(10, 10, 0xFF << 24),
            ],
        );
    }

    /**
     * A mask whose source is a gradient.
     */
    public static function maskGradientSource(Image $mask): PaintingScene
    {
        $buffer = new CommandBuffer();
        $buffer->paint(0xFF << 24);
        $buffer->mask($mask, 16.0, 16.0, new LinearGradient(16.0, 0.0, 48.0, 0.0, self::redToBlue()));
        $buffer->finish();

        return new PaintingScene(
            name: 'mask_gradient_source',
            width: 64,
            height: 64,
            buffer: $buffer,
            points: [
                new SamplePoint(20, 32, 0xFF << 24 | 0xFF0000),
                new SamplePoint(44, 32, 0xFF << 24 | 0x0000FF),
                new SamplePoint(4, 4, 0xFF << 24),
            ],
        );
    }

    /**
     * Red flat over the first 40 percent, blue flat over the last 40.
     *
     * @return list<ColorStop>
     */
    private static function redToBlue(): array
    {
        return [
            new ColorStop(0.0, 0xFF << 24 | 0xFF0000),
            new ColorStop(0.4, 0xFF << 24 | 0xFF0000),
            new ColorStop(0.6, 0xFF << 24 | 0x0000FF),
            new ColorStop(1.0, 0xFF << 24 | 0x0000FF),
        ];
    }

    private static function rotationAbout(float $degrees, float $cx, float $cy): Matrix
    {
        $c = cos(deg2rad($degrees));
        $s = sin(deg2rad($degrees));

        return new Matrix($c, $s, -$s, $c, $cx - ($c * $cx) + ($s * $cy), $cy - ($s * $cx) - ($c * $cy));
    }
}
