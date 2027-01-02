<?php

namespace Surface\Painting;

use WeakMap;
use Throwable;
use Surface\Contracts\Drawing\Rotation;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Path;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\Commands\Image;
use Surface\Contracts\Drawing\Commands\Matrix;
use Surface\Contracts\Drawing\Commands\Source;
use Surface\Contracts\Drawing\Commands\Spread;
use Surface\Contracts\Drawing\Commands\Stroke;
use Surface\Contracts\Drawing\Commands\FillRule;
use Surface\Contracts\Drawing\Commands\GlyphRun;
use Surface\Contracts\Drawing\Commands\PathVerb;
use Surface\Contracts\Drawing\Commands\BlendMode;
use Surface\Contracts\Drawing\Commands\ImageFilter;
use Surface\Contracts\Drawing\Commands\BufferStatus;
use Surface\Contracts\Drawing\Commands\DrawerCommands;
use Surface\Contracts\Drawing\Commands\ImagePattern;
use Surface\Contracts\Drawing\Commands\LinearGradient;
use Surface\Contracts\Drawing\Commands\RadialGradient;
use Surface\Contracts\Drawing\Commands\RecordedCommands;
use Surface\Drawing\PathBuilder;
use Surface\Drawing\PathDasher;
use Surface\Contracts\Painting\DashSupport;
use Surface\Contracts\Painting\TellsDrawers;
use Surface\Contracts\Painting\PaintingDrawer;
use Surface\Contracts\Painting\PaintingStatus;
use Surface\Contracts\Painting\Painter as PainterContract;
use Surface\Contracts\Painting\Exceptions\PaintingException;
use Surface\Contracts\Painting\StateMachines\PainterReady;
use Surface\Contracts\Painting\StateMachines\PainterState;
use Surface\Contracts\Painting\StateMachines\PainterPainting;
use Surface\Contracts\Painting\StateMachines\PainterUnprepared;

/**
 * What every painter does whatever its target is: the state machine, base transform, WeakMap caches,
 * path walking, nested buffer replay, blend mode fallback, and source/image discrimination. It
 * promises no memory: a painter whose result is pixels in memory extends Painter, which adds that.
 *
 * It also keeps its own copy of the current transform and of the clip's bounds in pixels, which
 * `save`, `restore`, `transform`, the clips and the layers update for every painter. Stateful
 * painters still pass those calls to their library; this copy is only read, to clip a rotated
 * rectangle as a path, to lay out a gradient the library cannot spread, and to give a painter the
 * area a pattern must cover.
 */
abstract class CommandPainter implements PainterContract, DrawerCommands, TellsDrawers
{
    protected PainterState $state;

    protected ?RecordedCommands $last_buffer = null;

    /** @var list<Rect> */
    protected array $repainted = [];

    /** @var WeakMap<Path, mixed> */
    protected WeakMap $paths;

    /** @var WeakMap<Stroke, mixed> */
    protected WeakMap $strokes;

    /** @var WeakMap<Source, mixed> */
    protected WeakMap $sources;

    /** @var WeakMap<Image, mixed> */
    protected WeakMap $images;

    /** @var WeakMap<GlyphRun, mixed> */
    protected WeakMap $glyph_runs;

    /** @var array<int, bool> */
    protected array $logged_blend_modes = [];

    /** @var array<string, bool> */
    protected array $logged_image_formats = [];

    /** @var array<string, bool> */
    protected array $logged_glyph_libraries = [];

    /** @var list<Matrix> */
    protected array $tracked_transforms = [];

    /** @var list<Rect> */
    protected array $tracked_clip_bounds = [];

    /**
     * Rectangle paths a rotated clip rectangle was clipped with this frame, by their rectangle.
     *
     * @var array<string, Path>
     */
    protected array $clip_rect_paths = [];

    /** @var WeakMap<Source, array<string, Source>> */
    protected WeakMap $spread_gradients;

    /** @var WeakMap<Path, WeakMap<Stroke, array{0: Path, 1: Stroke}>> */
    protected WeakMap $dashed_paths;

    /** @var array<string, PaintingDrawer> the drawers this painter has been handed to, by name */
    protected array $drawers = [];

    /** @var array<string, true> the names no drawer was found for, each logged once */
    protected array $logged_drawers = [];

    public function __construct(
        public readonly string $name,
        protected PaintingLibraryConnectionBridge $bridge,
    ) {
        $this->state = new PainterUnprepared();
        $this->resetCaches();
    }

    public function status(): PaintingStatus
    {
        return $this->state->status;
    }

    public function geometry(): ?SurfaceGeometry
    {
        return $this->state->geometry;
    }

    /**
     * @return list<Rect>
     */
    public function repainted(): array
    {
        return $this->repainted;
    }

    public function begin(Rect ...$changed): bool
    {
        if ($this->status() !== PaintingStatus::READY) {
            $this->bridge->logFailure(
                "Painter [{$this->name}] did not begin a frame: it is ".strtolower($this->status()->name).'.',
            );

            return false;
        }

        $geometry = $this->geometry();
        $base = $this->baseTransform($geometry);
        $changed_points = array_values($changed);
        $changed_pixels = $this->changedPixels($geometry, $base, $changed_points);

        if (!$this->beginFrame($base, $changed_points, $changed_pixels)) {
            $this->bridge->logFailure("Painter [{$this->name}] did not begin a frame: its library refused.");

            return false;
        }

        $this->repainted = empty($changed_points)
            ? [new Rect(0.0, 0.0, (float) $geometry->width, (float) $geometry->height)]
            : $this->resolveRepainted($geometry, $changed_pixels);

        $this->tracked_transforms = [$base];
        $this->tracked_clip_bounds = [$this->boundsOf($this->repainted)];
        $this->clip_rect_paths = [];

        $this->state = new PainterPainting($geometry, $this->state->memory);

        return true;
    }

    public function end(): bool
    {
        if ($this->status() !== PaintingStatus::PAINTING) {
            $this->bridge->logFailure(
                "Painter [{$this->name}] did not end a frame: it is ".strtolower($this->status()->name).'.',
            );

            return false;
        }

        $finished = $this->endFrame();
        $this->state = new PainterReady($this->geometry(), $this->state->memory);

        if (!$finished) {
            $this->bridge->logFailure("Painter [{$this->name}] did not finish its frame cleanly.");
        }

        return $finished;
    }

    public function render(RecordedCommands $buffer, Rect ...$changed): bool
    {
        if ($buffer->status() !== BufferStatus::FINISHED) {
            $this->bridge->logFailure(
                "Painter [{$this->name}] did not render: the command buffer is still recording.",
            );

            return false;
        }

        if ($this->status() !== PaintingStatus::READY) {
            $this->bridge->logFailure(
                "Painter [{$this->name}] did not render: it is ".strtolower($this->status()->name).'.',
            );

            return false;
        }

        if (empty($changed) && $this->last_buffer === $buffer) {
            $this->repainted = [];

            return true;
        }

        if (!$this->begin(...$changed)) {
            return false;
        }

        try {
            $buffer->play($this);
        } catch (Throwable $thrown) {
            // The frame is ended, so the painter takes the next one; whoever asked for this one is thrown to.
            $this->end();

            throw $thrown;
        }

        $finished = $this->end();

        if ($finished) {
            $this->last_buffer = $buffer;
        }

        return $finished;
    }

    public function release(): static
    {
        // Each drawer lets go of what it made with this painter while the painter still holds its target.
        foreach ($this->drawers as $name => $drawer) {
            try {
                $drawer->released($this);
            } catch (Throwable $thrown) {
                $this->bridge->logFailure(
                    "Drawer [{$name}] threw as painter [{$this->name}] was released: ".$thrown::class.': '.$thrown->getMessage(),
                );
            }
        }

        $this->drawers = [];

        if ($this->status() !== PaintingStatus::UNPREPARED) {
            $this->freeTarget();
        }

        $this->resetCaches();
        $this->last_buffer = null;
        $this->repainted = [];
        $this->state = new PainterUnprepared();

        return $this;
    }

    public function baseTransform(SurfaceGeometry $geometry): Matrix
    {
        $scale = $geometry->scale;
        $width = (float) $geometry->width;
        $height = (float) $geometry->height;

        return match ($geometry->rotation) {
            Rotation::NONE => new Matrix($scale, 0.0, 0.0, $scale, 0.0, 0.0),
            Rotation::QUARTER => new Matrix(0.0, -$scale, $scale, 0.0, 0.0, $height),
            Rotation::HALF => new Matrix(-$scale, 0.0, 0.0, -$scale, $width, $height),
            Rotation::THREE_QUARTER => new Matrix(0.0, $scale, -$scale, 0.0, $width, 0.0),
        };
    }

    public function paint(int|Source $source, BlendMode $blend = BlendMode::NORMAL): void
    {
        if (!$this->requirePainting('paint')) {
            return;
        }

        $this->drawPaint(
            $this->resolveSource($source),
            $this->resolveBlendMode($blend),
        );
    }

    public function fillRect(
        float $x,
        float $y,
        float $width,
        float $height,
        int|Source $source,
        BlendMode $blend = BlendMode::NORMAL,
    ): void {
        if (!$this->requirePainting('fillRect')) {
            return;
        }

        $this->drawFillRect(
            $x,
            $y,
            $width,
            $height,
            $this->resolveSource($source),
            $this->resolveBlendMode($blend),
        );
    }

    public function fill(
        Path $path,
        int|Source $source,
        FillRule $rule = FillRule::NON_ZERO,
        BlendMode $blend = BlendMode::NORMAL,
    ): void {
        if (!$this->requirePainting('fill')) {
            return;
        }

        $this->drawFill(
            $this->resolvePath($path),
            $this->resolveSource($source),
            $rule,
            $this->resolveBlendMode($blend),
        );
    }

    public function stroke(
        Path $path,
        Stroke $stroke,
        int|Source $source,
        BlendMode $blend = BlendMode::NORMAL,
    ): void {
        if (!$this->requirePainting('stroke')) {
            return;
        }

        $support = $this->dashes();

        if (
            !empty($stroke->dashes)
            && ($support === DashSupport::NONE
                || ($support === DashSupport::NO_OFFSET && $stroke->dash_offset != 0.0))
        ) {
            [$path, $stroke] = $this->dashedStroke($path, $stroke);
        }

        $this->drawStroke(
            $this->resolvePath($path),
            $this->resolveStroke($stroke),
            $this->resolveSource($source),
            $this->resolveBlendMode($blend),
        );
    }

    public function glyphs(
        GlyphRun $run,
        float $x,
        float $y,
        int|Source $source,
        BlendMode $blend = BlendMode::NORMAL,
    ): void {
        if (!$this->requirePainting('glyphs')) {
            return;
        }

        $library = $run->library();

        if (!is_null($library) && !$this->drawsRunsOf($library)) {
            if (!isset($this->logged_glyph_libraries[$library])) {
                $this->logged_glyph_libraries[$library] = true;
                $this->bridge->logFailure(
                    "Painter [{$this->name}] does not draw glyphs set by [{$library}]: only a painter of that library can; skipping draw.",
                );
            }

            return;
        }

        $this->drawGlyphs(
            $this->resolveGlyphRun($run),
            $x,
            $y,
            $this->resolveSource($source),
            $this->resolveBlendMode($blend),
        );
    }

    public function drawImage(
        Image $image,
        Rect $from,
        Rect $onto,
        float $opacity = 1.0,
        ImageFilter $filter = ImageFilter::BILINEAR,
        BlendMode $blend = BlendMode::NORMAL,
    ): void {
        if (!$this->requirePainting('drawImage')) {
            return;
        }

        $native = $this->resolveImage($image);

        if (is_null($native)) {
            return;
        }

        $this->drawImageNative(
            $native,
            $from,
            $onto,
            $opacity,
            $filter,
            $this->resolveBlendMode($blend),
        );
    }

    public function mask(
        Image $mask,
        float $x,
        float $y,
        int|Source $source,
        BlendMode $blend = BlendMode::NORMAL,
    ): void {
        if (!$this->requirePainting('mask')) {
            return;
        }

        $native = $this->resolveImage($mask);

        if (is_null($native)) {
            return;
        }

        $this->drawMask(
            $native,
            $x,
            $y,
            $this->resolveSource($source),
            $this->resolveBlendMode($blend),
        );
    }

    public function drawBuffer(RecordedCommands $buffer): void
    {
        if (!$this->requirePainting('drawBuffer')) {
            return;
        }

        if ($buffer->status() !== BufferStatus::FINISHED) {
            $this->bridge->logFailure(
                "Painter [{$this->name}] did not draw nested buffer: it is still recording.",
            );

            return;
        }

        $this->save();
        $buffer->play($this);
        $this->restore();
    }

    /**
     * Hands this painter to the drawer of that name, between a save and a restore of its own. What
     * the drawer saved and left unrestored is restored for it, also when it throws.
     */
    public function drawWith(string $drawer, string $values = ''): void
    {
        if (!$this->requirePainting('drawWith')) {
            return;
        }

        $held = $this->drawerNamed($drawer);

        if (is_null($held)) {
            if (!isset($this->logged_drawers[$drawer])) {
                $this->logged_drawers[$drawer] = true;
                $this->bridge->logFailure(
                    "Painter [{$this->name}] drew nothing with drawer [{$drawer}]: no provider registered one where it runs.",
                );
            }

            return;
        }

        $depth = count($this->tracked_transforms);
        $this->save();

        try {
            $held->draw($this, $values);
        } finally {
            while (($this->status() === PaintingStatus::PAINTING) && (count($this->tracked_transforms) > $depth)) {
                $this->restore();
            }
        }
    }

    public function tell(string $drawer, string $message): string
    {
        if ($this->status() === PaintingStatus::PAINTING) {
            throw new PaintingException("Painter [{$this->name}] did not tell drawer [{$drawer}]: it is inside a frame.");
        }

        $held = $this->drawerNamed($drawer);

        if (is_null($held)) {
            throw new PaintingException("Painter [{$this->name}] has no drawer [{$drawer}]: no provider registered one where it runs.");
        }

        return $held->told($this, $message);
    }

    /**
     * The drawer of that name where this painter runs, kept once found so it is told when the
     * painter is released.
     */
    protected function drawerNamed(string $name): ?PaintingDrawer
    {
        if (isset($this->drawers[$name])) {
            return $this->drawers[$name];
        }

        $drawer = $this->bridge->drawer($name);

        if (!is_null($drawer)) {
            $this->drawers[$name] = $drawer;
        }

        return $drawer;
    }

    public function save(): void
    {
        if (!$this->requirePainting('save')) {
            return;
        }

        $this->pushTrackedState();
        $this->drawSave();
    }

    public function restore(): void
    {
        if (!$this->requirePainting('restore')) {
            return;
        }

        $this->popTrackedState();
        $this->drawRestore();
    }

    public function transform(Matrix $matrix): void
    {
        if (!$this->requirePainting('transform')) {
            return;
        }

        $top = count($this->tracked_transforms) - 1;
        $this->tracked_transforms[$top] = $this->tracked_transforms[$top]->multiply($matrix);
        $this->drawTransform($matrix);
    }

    /**
     * A rectangle the current transform turns is clipped as a rectangle path, unless the painter
     * says its library clips a turned rectangle itself.
     */
    public function clipRect(float $x, float $y, float $width, float $height): void
    {
        if (!$this->requirePainting('clipRect')) {
            return;
        }

        $transform = $this->trackedTransform();
        $this->narrowTrackedClip($this->mapRect(new Rect($x, $y, $width, $height), $transform));

        if ($this->clipsRotatedRects() || $transform->keepsRectsAxisAligned()) {
            $this->drawClipRect($x, $y, $width, $height);

            return;
        }

        $key = "{$x},{$y},{$width},{$height}";

        if (!isset($this->clip_rect_paths[$key])) {
            $this->clip_rect_paths[$key] = (new PathBuilder())->rect($x, $y, $width, $height)->path();
        }

        $this->drawClipPath($this->resolvePath($this->clip_rect_paths[$key]), FillRule::NON_ZERO);
    }

    public function clipPath(Path $path, FillRule $rule = FillRule::NON_ZERO): void
    {
        if (!$this->requirePainting('clipPath')) {
            return;
        }

        $this->narrowTrackedClip($this->pathBounds($path, $this->trackedTransform()));
        $this->drawClipPath($this->resolvePath($path), $rule);
    }

    public function beginLayer(float $opacity = 1.0, BlendMode $blend = BlendMode::NORMAL): void
    {
        if (!$this->requirePainting('beginLayer')) {
            return;
        }

        $this->pushTrackedState();
        $this->drawBeginLayer($opacity, $this->resolveBlendMode($blend));
    }

    public function endLayer(): void
    {
        if (!$this->requirePainting('endLayer')) {
            return;
        }

        $this->popTrackedState();
        $this->drawEndLayer();
    }

    /**
     * The current transform from user space to pixels, the frame's base transform included.
     */
    public function trackedTransform(): Matrix
    {
        return empty($this->tracked_transforms)
            ? Matrix::identity()
            : $this->tracked_transforms[count($this->tracked_transforms) - 1];
    }

    /**
     * The bounds, in pixels, of everything the current clips leave: the repainted area narrowed by
     * each clip rectangle's and clip path's bounds. Empty when the clips do not overlap.
     */
    public function trackedClipBounds(): Rect
    {
        return empty($this->tracked_clip_bounds)
            ? new Rect(0.0, 0.0, 0.0, 0.0)
            : $this->tracked_clip_bounds[count($this->tracked_clip_bounds) - 1];
    }

    /**
     * The current clip bounds mapped back into a pattern's own space (the inverse of the current
     * transform times the pattern matrix), as a box in pattern pixels: the area a painter that
     * tiles a pattern itself must cover, and no more. Null when nothing is left to cover.
     */
    public function patternBounds(ImagePattern $pattern): ?Rect
    {
        $inverse = $this->trackedTransform()->multiply($pattern->matrix)->inverse();

        if (is_null($inverse)) {
            return null;
        }

        $bounds = $this->trackedClipBounds();

        if ($bounds->width <= 0.0 || $bounds->height <= 0.0) {
            return null;
        }

        return $this->mapRect($bounds, $inverse);
    }

    /**
     * Blend modes natively supported by this painter. Unsupported modes fall back to NORMAL and are
     * logged once each.
     *
     * @return list<BlendMode>
     */
    protected function supportedBlendModes(): array
    {
        return BlendMode::cases();
    }

    /**
     * Whether this painter's library clips a rectangle under a turning transform to the turned
     * rectangle. When it does not, the base clips such a rectangle as a path.
     */
    protected function clipsRotatedRects(): bool
    {
        return false;
    }

    /**
     * Gradient spread modes this painter's library draws. A gradient with any other spread is laid
     * out as a PAD gradient over the current clip before the painter sees it.
     *
     * @return list<Spread>
     */
    protected function gradientSpreads(): array
    {
        return Spread::cases();
    }

    /**
     * What this painter's library does with a stroke's dashes. Dashes it cannot draw are cut into
     * the path before the painter sees the stroke.
     */
    protected function dashes(): DashSupport
    {
        return DashSupport::NATIVE;
    }

    /**
     * The library whose glyph runs this painter draws, by the name the run gives as its library().
     * Null for a painter whose library sets no runs: it fills only runs given as an outline.
     */
    protected function glyphLibrary(): ?string
    {
        return null;
    }

    /**
     * Whether this painter draws the runs a library set: its own, unless it is made to draw others'.
     */
    protected function drawsRunsOf(string $library): bool
    {
        return $library === $this->glyphLibrary();
    }

    /**
     * Image pixel formats this painter can read directly.
     *
     * @return list<PixelFormat>
     */
    protected function supportedImageFormats(): array
    {
        return [PixelFormat::ARGB8888, PixelFormat::R8];
    }

    protected function resolveBlendMode(BlendMode $blend): BlendMode
    {
        if (in_array($blend, $this->supportedBlendModes(), true)) {
            return $blend;
        }

        if (!isset($this->logged_blend_modes[$blend->value])) {
            $this->logged_blend_modes[$blend->value] = true;
            $this->bridge->logFailure(
                "Painter [{$this->name}] does not support blend mode [{$blend->name}]; drawing as NORMAL.",
            );
        }

        return BlendMode::NORMAL;
    }

    protected function resolvePath(Path $path): mixed
    {
        if (isset($this->paths[$path])) {
            return $this->paths[$path];
        }

        $builder = $this->pathBegin();
        $points = $path->points;
        $point_index = 0;

        foreach ($path->verbs as $verb) {
            if ($verb === PathVerb::MOVE->value) {
                $this->pathMoveTo($builder, $points[$point_index], $points[$point_index + 1]);
                $point_index += 2;
            } elseif ($verb === PathVerb::LINE->value) {
                $this->pathLineTo($builder, $points[$point_index], $points[$point_index + 1]);
                $point_index += 2;
            } elseif ($verb === PathVerb::CUBIC->value) {
                $this->pathCubicTo(
                    $builder,
                    $points[$point_index],
                    $points[$point_index + 1],
                    $points[$point_index + 2],
                    $points[$point_index + 3],
                    $points[$point_index + 4],
                    $points[$point_index + 5],
                );
                $point_index += 6;
            } elseif ($verb === PathVerb::CLOSE->value) {
                $this->pathClose($builder);
            }
        }

        $native = $this->pathFinish($builder);
        $this->paths[$path] = $native;

        return $native;
    }

    protected function resolveSource(int|Source $source): mixed
    {
        if (is_int($source)) {
            return $source;
        }

        if (
            ($source instanceof LinearGradient || $source instanceof RadialGradient)
            && !in_array($source->spread, $this->gradientSpreads(), true)
        ) {
            $source = $this->spreadGradient($source);
        }

        return $this->sources[$source] ?? $this->keep($this->sources, $source, $this->buildSource($source));
    }

    /**
     * Keeps what was made of a recorded object for as long as that object lives. A painter that draws
     * the object as it is has nothing to keep: an entry holding its own key would never let go of it,
     * nor of the pixels it holds.
     */
    private function keep(WeakMap $cache, object $recorded, mixed $native): mixed
    {
        if ($native !== $recorded) {
            $cache[$recorded] = $native;
        }

        return $native;
    }

    /**
     * A REPEAT or REFLECT gradient as the PAD gradient that covers the current clip the same way,
     * kept per gradient and per span of periods.
     */
    protected function spreadGradient(LinearGradient|RadialGradient $gradient): Source
    {
        $inverse = $this->trackedTransform()->inverse();
        $bounds = $this->trackedClipBounds();

        if (is_null($inverse)) {
            return $gradient;
        }

        $region = $this->mapRect($bounds, $inverse);
        $periods = $gradient instanceof LinearGradient
            ? GradientSpreader::linearPeriods($gradient, $region)
            : GradientSpreader::radialPeriods($gradient, $region);

        if (is_null($periods)) {
            return $gradient;
        }

        [$first, $last] = $periods;
        $key = "{$first}:{$last}";
        $spread = $this->spread_gradients[$gradient] ?? [];

        if (!isset($spread[$key])) {
            $spread[$key] = $gradient instanceof LinearGradient
                ? GradientSpreader::linear($gradient, $first, $last)
                : GradientSpreader::radial($gradient, $first, $last);
            $this->spread_gradients[$gradient] = $spread;
        }

        return $spread[$key];
    }

    /**
     * The path cut into its dashes and the stroke without them, kept per path and stroke.
     *
     * @return array{0: Path, 1: Stroke}
     */
    protected function dashedStroke(Path $path, Stroke $stroke): array
    {
        if (!isset($this->dashed_paths[$path])) {
            $this->dashed_paths[$path] = new WeakMap();
        }

        $by_stroke = $this->dashed_paths[$path];

        if (!isset($by_stroke[$stroke])) {
            $by_stroke[$stroke] = [
                PathDasher::dash($path, $stroke->dashes, $stroke->dash_offset),
                new Stroke($stroke->width, $stroke->cap, $stroke->join, $stroke->miter_limit),
            ];
        }

        return $by_stroke[$stroke];
    }

    protected function pushTrackedState(): void
    {
        $this->tracked_transforms[] = $this->trackedTransform();
        $this->tracked_clip_bounds[] = $this->trackedClipBounds();
    }

    protected function popTrackedState(): void
    {
        if (count($this->tracked_transforms) > 1) {
            array_pop($this->tracked_transforms);
        }

        if (count($this->tracked_clip_bounds) > 1) {
            array_pop($this->tracked_clip_bounds);
        }
    }

    protected function narrowTrackedClip(Rect $pixels): void
    {
        $top = count($this->tracked_clip_bounds) - 1;

        if ($top < 0) {
            return;
        }

        $current = $this->tracked_clip_bounds[$top];
        $x0 = max($current->x, $pixels->x);
        $y0 = max($current->y, $pixels->y);
        $x1 = min($current->x + $current->width, $pixels->x + $pixels->width);
        $y1 = min($current->y + $current->height, $pixels->y + $pixels->height);

        $this->tracked_clip_bounds[$top] = $x1 > $x0 && $y1 > $y0
            ? new Rect($x0, $y0, $x1 - $x0, $y1 - $y0)
            : new Rect($x0, $y0, 0.0, 0.0);
    }

    /**
     * The bounds of a path's points under a transform. A cubic lies inside its control points, so
     * these bounds hold the whole path.
     */
    protected function pathBounds(Path $path, Matrix $matrix): Rect
    {
        if (count($path->points) < 2) {
            return new Rect(0.0, 0.0, 0.0, 0.0);
        }

        $xs = [];
        $ys = [];

        for ($index = 0; $index + 1 < count($path->points); $index += 2) {
            [$x, $y] = $matrix->apply($path->points[$index], $path->points[$index + 1]);
            $xs[] = $x;
            $ys[] = $y;
        }

        $min_x = min($xs);
        $min_y = min($ys);

        return new Rect($min_x, $min_y, max($xs) - $min_x, max($ys) - $min_y);
    }

    /**
     * @param list<Rect> $rects
     */
    protected function boundsOf(array $rects): Rect
    {
        if (empty($rects)) {
            return new Rect(0.0, 0.0, 0.0, 0.0);
        }

        $x0 = min(array_map(fn(Rect $rect) => $rect->x, $rects));
        $y0 = min(array_map(fn(Rect $rect) => $rect->y, $rects));
        $x1 = max(array_map(fn(Rect $rect) => $rect->x + $rect->width, $rects));
        $y1 = max(array_map(fn(Rect $rect) => $rect->y + $rect->height, $rects));

        return new Rect($x0, $y0, $x1 - $x0, $y1 - $y0);
    }

    protected function resolveStroke(Stroke $stroke): mixed
    {
        return $this->strokes[$stroke] ?? $this->keep($this->strokes, $stroke, $this->buildStroke($stroke));
    }

    protected function resolveImage(Image $image): mixed
    {
        // A released image answers address 0: it draws nothing, and what was made over its old memory
        // is dropped, so no library reads the freed pixels.
        if ($image->memory()->address === 0) {
            unset($this->images[$image]);

            return null;
        }

        if (isset($this->images[$image])) {
            return $this->images[$image];
        }

        $format = $image->format();

        if (!in_array($format, $this->supportedImageFormats(), true)) {
            if (!isset($this->logged_image_formats[$format->name])) {
                $this->logged_image_formats[$format->name] = true;
                $this->bridge->logFailure(
                    "Painter [{$this->name}] cannot read image format [{$format->name}]; skipping draw.",
                );
            }

            return null;
        }

        return $this->keep($this->images, $image, $this->buildImage($image));
    }

    protected function resolveGlyphRun(GlyphRun $run): mixed
    {
        return $this->glyph_runs[$run] ?? $this->keep($this->glyph_runs, $run, $this->buildGlyphRun($run));
    }

    protected function buildSource(Source $source): mixed
    {
        return $source;
    }

    protected function buildStroke(Stroke $stroke): mixed
    {
        return $stroke;
    }

    protected function buildImage(Image $image): mixed
    {
        return $image;
    }

    protected function buildGlyphRun(GlyphRun $run): mixed
    {
        return $run;
    }

    /**
     * Subclasses whose library cannot confine a repaint override this to return the full target
     * rectangle; libraries that clip to one rectangle override it to return the bounding box.
     *
     * @param list<Rect> $changed_pixels
     * @return list<Rect>
     */
    protected function resolveRepainted(SurfaceGeometry $geometry, array $changed_pixels): array
    {
        return $changed_pixels;
    }

    protected function requirePainting(string $command): bool
    {
        if ($this->status() === PaintingStatus::PAINTING) {
            return true;
        }

        $this->bridge->logFailure(
            "Painter [{$this->name}] refused [{$command}]: it is ".strtolower($this->status()->name).'.',
        );

        return false;
    }

    /**
     * @param list<Rect> $changed_points
     * @return list<Rect>
     */
    protected function changedPixels(SurfaceGeometry $geometry, Matrix $base, array $changed_points): array
    {
        $results = [];

        foreach ($changed_points as $rect) {
            $mapped = $this->mapRect($rect, $base);
            $x0 = max(0.0, floor($mapped->x));
            $y0 = max(0.0, floor($mapped->y));
            $x1 = min((float) $geometry->width, ceil($mapped->x + $mapped->width));
            $y1 = min((float) $geometry->height, ceil($mapped->y + $mapped->height));

            if ($x1 > $x0 && $y1 > $y0) {
                $results[] = new Rect($x0, $y0, $x1 - $x0, $y1 - $y0);
            }
        }

        return $results;
    }

    protected function mapRect(Rect $rect, Matrix $matrix): Rect
    {
        $corners = [
            [$rect->x, $rect->y],
            [$rect->x + $rect->width, $rect->y],
            [$rect->x, $rect->y + $rect->height],
            [$rect->x + $rect->width, $rect->y + $rect->height],
        ];

        $xs = [];
        $ys = [];

        foreach ($corners as [$px, $py]) {
            $xs[] = $matrix->xx * $px + $matrix->xy * $py + $matrix->x0;
            $ys[] = $matrix->yx * $px + $matrix->yy * $py + $matrix->y0;
        }

        $min_x = min($xs);
        $min_y = min($ys);

        return new Rect($min_x, $min_y, max($xs) - $min_x, max($ys) - $min_y);
    }

    protected function resetCaches(): void
    {
        $this->paths = new WeakMap();
        $this->strokes = new WeakMap();
        $this->sources = new WeakMap();
        $this->images = new WeakMap();
        $this->glyph_runs = new WeakMap();
        $this->spread_gradients = new WeakMap();
        $this->dashed_paths = new WeakMap();
    }

    /**
     * Why a target of this geometry cannot be made now, whatever the target is; null when it can.
     */
    protected function targetRefusal(SurfaceGeometry $geometry): ?string
    {
        if (!$this->bridge->online()) {
            return 'its library is not online';
        }

        if ($this->status() === PaintingStatus::PAINTING) {
            return 'a frame is currently in progress';
        }

        if ($geometry->width < 1 || $geometry->height < 1) {
            return "its size of {$geometry->width} x {$geometry->height} is not positive";
        }

        if ($geometry->scale <= 0.0) {
            return "its scale of {$geometry->scale} is not positive";
        }

        return null;
    }

    abstract protected function freeTarget(): void;

    /**
     * @param list<Rect> $changed_points
     * @param list<Rect> $changed_pixels
     */
    abstract protected function beginFrame(Matrix $base, array $changed_points, array $changed_pixels): bool;

    abstract protected function endFrame(): bool;

    abstract protected function pathBegin(): mixed;

    abstract protected function pathMoveTo(mixed $builder, float $x, float $y): void;

    abstract protected function pathLineTo(mixed $builder, float $x, float $y): void;

    abstract protected function pathCubicTo(
        mixed $builder,
        float $x1,
        float $y1,
        float $x2,
        float $y2,
        float $x,
        float $y,
    ): void;

    abstract protected function pathClose(mixed $builder): void;

    abstract protected function pathFinish(mixed $builder): mixed;

    abstract protected function drawPaint(mixed $source, BlendMode $blend): void;

    abstract protected function drawFillRect(
        float $x,
        float $y,
        float $width,
        float $height,
        mixed $source,
        BlendMode $blend,
    ): void;

    abstract protected function drawFill(
        mixed $path,
        mixed $source,
        FillRule $rule,
        BlendMode $blend,
    ): void;

    abstract protected function drawStroke(
        mixed $path,
        mixed $stroke,
        mixed $source,
        BlendMode $blend,
    ): void;

    abstract protected function drawGlyphs(
        mixed $run,
        float $x,
        float $y,
        mixed $source,
        BlendMode $blend,
    ): void;

    abstract protected function drawImageNative(
        mixed $image,
        Rect $from,
        Rect $onto,
        float $opacity,
        ImageFilter $filter,
        BlendMode $blend,
    ): void;

    abstract protected function drawMask(
        mixed $mask,
        float $x,
        float $y,
        mixed $source,
        BlendMode $blend,
    ): void;

    abstract protected function drawSave(): void;

    abstract protected function drawRestore(): void;

    abstract protected function drawTransform(Matrix $matrix): void;

    abstract protected function drawClipRect(float $x, float $y, float $width, float $height): void;

    abstract protected function drawClipPath(mixed $path, FillRule $rule): void;

    abstract protected function drawBeginLayer(float $opacity, BlendMode $blend): void;

    abstract protected function drawEndLayer(): void;
}
