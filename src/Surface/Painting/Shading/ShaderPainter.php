<?php

namespace Surface\Painting\Shading;

use Closure;
use WeakReference;
use Surface\Drawing\PathBuilder;
use Surface\Drawing\PixelSurface;
use Surface\Drawing\ShaderSurface;
use Surface\Painting\CommandPainter;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\MemorySpan;
use Surface\Contracts\Drawing\NativeHandle;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\Commands\Image;
use Surface\Contracts\Drawing\Commands\Matrix;
use Surface\Contracts\Drawing\Commands\Spread;
use Surface\Contracts\Drawing\Commands\FillRule;
use Surface\Contracts\Drawing\Commands\GlyphRun;
use Surface\Contracts\Drawing\Commands\BlendMode;
use Surface\Contracts\Drawing\Commands\ImageFilter;
use Surface\Contracts\Drawing\Commands\ImagePattern;
use Surface\Contracts\Drawing\Commands\LinearGradient;
use Surface\Contracts\Drawing\Commands\RadialGradient;
use Surface\Painting\Concerns\PaintsThroughSecondTarget;
use Surface\Contracts\Painting\DashSupport;
use Surface\Contracts\Painting\PaintsMemory;
use Surface\Contracts\Painting\PaintingStatus;
use Surface\Contracts\Painting\SecondTargetKind;
use Surface\Contracts\Painting\Shading\Data;
use Surface\Contracts\Painting\Shading\Buffer;
use Surface\Contracts\Painting\Shading\Mesh;
use Surface\Contracts\Painting\Shading\Indices;
use Surface\Contracts\Painting\Shading\Target;
use Surface\Contracts\Painting\Shading\Texture;
use Surface\Contracts\Painting\Shading\ShaderSet;
use Surface\Contracts\Painting\Shading\ClipSpace;
use Surface\Contracts\Painting\Shading\DrawState;
use Surface\Contracts\Painting\Shading\DataFormat;
use Surface\Contracts\Painting\Shading\ShaderRole;
use Surface\Contracts\Painting\Shading\VertexStep;
use Surface\Contracts\Painting\Shading\ShaderStage;
use Surface\Contracts\Painting\Shading\BlendFactor;
use Surface\Contracts\Painting\Shading\StencilMode;
use Surface\Contracts\Painting\Shading\DrawsMeshes;
use Surface\Contracts\Painting\Shading\ShaderSource;
use Surface\Contracts\Painting\Shading\TakesShaders;
use Surface\Contracts\Painting\Shading\VertexFormat;
use Surface\Contracts\Painting\Shading\VertexLayout;
use Surface\Contracts\Painting\Shading\IndexFormat;
use Surface\Contracts\Painting\Shading\TargetShape;
use Surface\Contracts\Painting\Shading\TextureFormat;
use Surface\Contracts\Painting\Shading\TextureBinding;
use Surface\Contracts\Painting\Shading\PaintsSurface;
use Surface\Contracts\Painting\Shading\VertexAttribute;
use Surface\Contracts\Painting\StateMachines\PainterReady;
use Surface\Contracts\Painting\Shading\PresentSync;
use Surface\Contracts\Painting\Shading\SyncsFrames;
use Surface\Contracts\Drawing\AnnouncesLeaving;
use Surface\Contracts\Painting\Shading\LeavesSurfaces;
use Surface\Contracts\Painting\StateMachines\PainterUnprepared;

/**
 * A painter that draws with shaders it is handed, through a graphics language its package calls. It
 * holds no shader of its own, and knows no graphics language: the hooks at the end are what a package
 * writes.
 *
 * It draws into a target of its own that keeps its pixels from one frame to the next. Prepared on a
 * surface, the package shows that target on the surface's handle at end(); prepared offscreen, the
 * package copies it into memory at end().
 *
 * - A path is flattened to lines within a quarter of a pixel, its fan is marked in the stencil with the
 *   COVERAGE role's shader, and its bounds are covered with the source's role where the stencil is
 *   marked. A stroke is outlined to polygons first and filled by the non-zero rule.
 * - A rectangle, an image and a mask are two triangles, with no stencil.
 * - A clip rectangle is the scissor. A clip path and a layer are a second target, composited with the
 *   IMAGE role's shader, through the clip path's stencil where there is one.
 * - NORMAL, SCREEN and ADD are blend factors. The other blend modes are drawn as NORMAL, and logged.
 * - A role no set it holds fills draws nothing, and is logged once.
 * - Text is drawn from the shapes of its glyphs, with the font shader the driver that set it hands over.
 *
 * Every role's shader is given the same inputs: a position in pixels at location 0, a point in user
 * space at location 1, the PaintBlock at set 0 binding 0, and an image at set 0 binding 1.
 */
abstract class ShaderPainter extends CommandPainter implements PaintsMemory, TakesShaders, PaintsSurface, DrawsMeshes, SyncsFrames, LeavesSurfaces
{
    use DrawsGlyphShapes;
    use PaintsThroughSecondTarget;

    /** @var array<string, ShaderSet> in the order they were taken: the last taken fills a role */
    private array $sets = [];

    /** @var array<string, bool> the sets whose shaders are compiled when a draw first needs them */
    private array $lazy = [];

    /** @var array<string, array<string, mixed>> what each shader compiled to, by set; false where it did not */
    private array $programs = [];

    /** @var array<string, bool> the roles logged as lacking */
    private array $logged_roles = [];

    private bool $logged_stops = false;

    /** The package's target, which keeps its pixels between frames. */
    private mixed $frame = null;

    private ?DrawingSurface $surface = null;

    /** @var (Closure(): void)|null takes back what the painter registered with the surface it is prepared on */
    private ?Closure $unregister = null;

    private int $generation = 0;

    /** Memory the package made, when none was given. */
    private ?PixelMemory $made_memory = null;

    /** The given memory, to know whether prepare() is asked for what it has already. */
    private ?PixelMemory $given_memory = null;

    /** The target the open pass draws into, or null when no pass is open. */
    private mixed $pass = null;

    private int $pass_width = 0;

    private int $pass_height = 0;

    /**
     * The second targets opened and not drawn into yet: each is cleared whole when a pass first opens
     * on it, and one still here when it is laid down holds nothing.
     *
     * @var list<mixed>
     */
    private array $fresh = [];

    /** How a frame is shown on a surface. Every painter has always shown its frames synced. */
    private PresentSync $sync = PresentSync::SYNCED;

    /** Whether config's way was asked for yet: it is asked once, the first time the painter is on a surface. */
    private bool $sync_asked = false;

    /** Whether the frame being painted was begun whole: nothing of the frame before is kept. */
    private bool $whole = false;

    /** The offscreen, or the target of a caller's shape, into() is drawing into. */
    private ShaderTexture|ShaderTarget|null $into = null;

    /** @var array<int, array{target: WeakReference<ShaderTarget>, textures: list<WeakReference<ShaderTexture>>, native: mixed}> by the target's object id */
    private array $targets = [];

    /** @var list<mixed> offscreen targets of the frame's size, free for a second target */
    private array $spare = [];

    /** @var list<ShaderTexture> the offscreens offscreen() made */
    private array $offscreens = [];

    private ?ShaderTexture $captured = null;

    /** @var array<int, array{image: WeakReference<Image>, texture: mixed}> by the image's object id */
    private array $textures = [];

    /** @var array<int, array{mesh: WeakReference<ShaderMesh>, native: mixed}> by the mesh's object id */
    private array $meshes = [];

    /** @var array<int, array{indices: WeakReference<ShaderIndices>, native: mixed}> by the index set's object id */
    private array $index_sets = [];

    /** @var array<int, array{data: WeakReference<ShaderData>, native: mixed}> by the data's object id */
    private array $data = [];

    /** @var array<string, bool> the refusals of data logged already */
    private array $logged_data = [];

    /** @var array<string, bool> the refusals of a draw's state logged already */
    private array $logged_states = [];

    /**
     * The layout every role's shader reads: a position in pixels and a point in user space.
     */
    public static function roleLayout(): VertexLayout
    {
        return new VertexLayout(
            16,
            VertexStep::VERTEX,
            new VertexAttribute(0, VertexFormat::FLOAT_2, 0),
            new VertexAttribute(1, VertexFormat::FLOAT_2, 8),
        );
    }

    public function memory(): ?PixelMemory
    {
        return $this->state->memory;
    }

    /**
     * @return list<PixelFormat>
     */
    public function formats(): array
    {
        return [PixelFormat::ARGB8888];
    }

    /**
     * @return list<Rect>
     */
    public function repainted(): array
    {
        return $this->repainted;
    }

    public function surface(): ?DrawingSurface
    {
        return $this->surface;
    }

    /**
     * Makes an offscreen target. Each frame is copied into the memory given at end(), or into memory
     * the package makes when none is given.
     */
    public function prepare(
        SurfaceGeometry $geometry,
        PixelFormat $format = PixelFormat::ARGB8888,
        ?PixelMemory $into = null,
    ): bool {
        $refusal = $this->targetRefusal($geometry) ?? match (true) {
            !in_array($format, $this->formats(), true) => "pixel format [{$format->name}] is not supported",
            !is_null($into) && (($into->address === 0) || ($into->pitch < 1)) => 'the given pixel memory is not valid',
            default => null,
        };

        if (!is_null($refusal)) {
            $this->bridge->logFailure("Painter [{$this->name}] did not prepare: {$refusal}.");

            return false;
        }

        $effective = new SurfaceGeometry($geometry->width, $geometry->height, $geometry->scale, $format, $geometry->rotation);

        if (
            ($this->status() === PaintingStatus::READY)
            && is_null($this->surface)
            && ($this->geometry() == $effective)
            && ($this->given_memory == $into)
        ) {
            return true;
        }

        $frame = $this->makeTarget($geometry->width, $geometry->height, null, null);
        $memory = is_null($frame) ? null : ($into ?? $this->makeMemory($geometry->width, $geometry->height));

        if (is_null($memory)) {
            if (!is_null($frame)) {
                $this->freeFrameTarget($frame);
            }

            $this->bridge->logFailure(
                "Painter [{$this->name}] did not prepare: its library could not make a {$geometry->width} x {$geometry->height} target.",
            );

            return false;
        }

        $this->becomeReady($effective, $frame, $memory);
        $this->made_memory = is_null($into) ? $memory : null;
        $this->given_memory = $into;

        return true;
    }

    public function prepareOn(DrawingSurface $surface): bool
    {
        $geometry = $surface->geometry();
        $handle = $surface->backing()?->handle;
        $refusal = match (true) {
            is_null($geometry) => 'it is not attached',
            $surface instanceof PixelSurface => 'its host shows pixels it is handed, not a graphics language',
            is_null($handle) => 'its host gave no native handle',
            default => $this->targetRefusal($geometry),
        };

        if (!is_null($refusal)) {
            $this->bridge->logFailure("Painter [{$this->name}] was not prepared on a surface: {$refusal}.");

            return false;
        }

        $api = ($surface instanceof ShaderSurface) ? $surface->api : null;
        $frame = $this->makeTarget($geometry->width, $geometry->height, $handle, $api);

        if (is_null($frame)) {
            $this->bridge->logFailure(
                "Painter [{$this->name}] was not prepared on a surface: its library could not make a target on its {$handle->kind->name} handle.",
            );

            return false;
        }

        $this->becomeReady($geometry, $frame, null);
        $this->surface = $surface;
        $this->generation = $surface->generation();
        $this->syncOnSurface();

        // A surface that says when it is about to lose its backing is asked to say so here.
        if ($surface instanceof AnnouncesLeaving) {
            $this->unregister = $surface->onLeaving(function (): null {
                $this->leaveSurface();

                return null;
            });
        }

        return true;
    }

    public function leaveSurface(): bool
    {
        $refusal = match (true) {
            is_null($this->surface) => 'it is on no surface',
            $this->status() === PaintingStatus::PAINTING => 'it is painting a frame',
            default => null,
        };

        if (!is_null($refusal)) {
            $this->bridge->logFailure("Painter [{$this->name}] did not leave its surface: {$refusal}.");

            return false;
        }

        $this->unregistered();
        $this->freeTarget();
        $this->forgetHandle();
        $this->surface = null;
        $this->last_buffer = null;
        $this->repainted = [];
        $this->state = new PainterUnprepared();

        return true;
    }

    public function sync(): PresentSync
    {
        return $this->sync;
    }

    public function setSync(PresentSync $sync): bool
    {
        // The way it already shows its frames is taken, with nothing asked of its library.
        if (!is_null($this->surface) && ($sync === $this->sync)) {
            return true;
        }

        $refusal = match (true) {
            is_null($this->surface) => 'it is not on a surface: a painter that paints into memory shows nothing',
            !$this->applySync($sync) => 'its library or its surface has not that way',
            default => null,
        };

        if (!is_null($refusal)) {
            $this->bridge->logFailure("Painter [{$this->name}] still shows its frames [{$this->sync->value}], not [{$sync->value}]: {$refusal}.");

            return false;
        }

        $this->sync = $sync;

        return true;
    }

    /**
     * Starts a frame. On a surface whose geometry or backing changed since the painter was prepared on
     * it, the target is made again first and the whole of it is repainted.
     */
    public function begin(Rect ...$changed): bool
    {
        $surface = $this->surface;
        $moved = !is_null($surface) && ($this->status() === PaintingStatus::READY)
            && ($surface->generation() !== $this->generation);

        if ($moved && !$this->prepareOn($surface)) {
            return false;
        }

        return $moved ? parent::begin() : parent::begin(...$changed);
    }

    public function release(): static
    {
        $this->unregistered();
        parent::release();

        foreach ($this->programs as $programs) {
            foreach ($programs as $program) {
                if ($program !== false) {
                    $this->freeShader($program);
                }
            }
        }

        foreach ($this->textures as $kept) {
            $this->freeTexture($kept['texture']);
        }

        $this->forgetGlyphs();

        foreach ($this->meshes as $kept) {
            $this->freeMesh($kept['native']);
        }

        foreach ($this->index_sets as $kept) {
            $this->freeIndices($kept['native']);
        }

        foreach ($this->data as $kept) {
            $this->freeData($kept['native']);
        }

        // A target of a caller's own shape owes nothing to the frame's: like a mesh, it lives until the painter is released.
        foreach ($this->targets as $kept) {
            $this->freeShapedTarget($kept['native']);
        }

        $this->programs = [];
        $this->textures = [];
        $this->meshes = [];
        $this->index_sets = [];
        $this->data = [];
        $this->targets = [];
        $this->surface = null;
        $this->given_memory = null;

        return $this;
    }

    public function load(ShaderSet $set): bool
    {
        if (!$this->outsideFrame('load', $set)) {
            return false;
        }

        $this->take($set, false);

        return ($this->status() === PaintingStatus::UNPREPARED) || $this->compileAll($set->name);
    }

    public function loadOne(ShaderSet $set, string $shader): bool
    {
        $refusal = match (true) {
            $this->status() === PaintingStatus::UNPREPARED => 'it is not prepared',
            $this->status() === PaintingStatus::PAINTING => 'a frame is in progress',
            is_null($set->shader($shader)) => "set [{$set->name}] has no shader [{$shader}]",
            default => null,
        };

        if (!is_null($refusal)) {
            $this->bridge->logFailure("Painter [{$this->name}] did not load shader [{$shader}]: {$refusal}.");

            return false;
        }

        if (($this->sets[$set->name] ?? null) !== $set) {
            $this->take($set, true);
        }

        return !is_null($this->program($set->name, $shader));
    }

    public function lazily(ShaderSet $set): bool
    {
        if (!$this->outsideFrame('take', $set)) {
            return false;
        }

        $this->take($set, true);

        return true;
    }

    public function unloaded(ShaderSet $set): array
    {
        $compiled = (($this->sets[$set->name] ?? null) === $set) ? ($this->programs[$set->name] ?? []) : [];

        return array_values(array_filter($set->names(), fn (string $name) => !array_key_exists($name, $compiled)));
    }

    public function unload(ShaderSet $set): bool
    {
        if (!$this->outsideFrame('unload', $set)) {
            return false;
        }

        if (($this->sets[$set->name] ?? null) !== $set) {
            $this->bridge->logFailure("Painter [{$this->name}] did not unload shader set [{$set->name}]: it does not hold it.");

            return false;
        }

        $this->forget($set->name);

        return true;
    }

    /**
     * While the painter is prepared, a role whose shaders did not compile is lacking too, and asking
     * compiles a lazily taken set's shader for each role.
     */
    public function lacking(): array
    {
        $prepared = $this->status() !== PaintingStatus::UNPREPARED;

        return array_values(array_filter(
            ShaderRole::cases(),
            fn (ShaderRole $role) => $prepared
                ? is_null($this->filling($role))
                : !array_any($this->sets, fn (ShaderSet $set) => !is_null($set->filling($role))),
        ));
    }

    public function mesh(string|MemorySpan $data, VertexLayout $layout): ?Mesh
    {
        $length = self::lengthOf($data);
        $refusal = match (true) {
            $this->status() === PaintingStatus::UNPREPARED => 'it is not prepared',
            !$layout->fits() => 'an attribute of its layout lies outside its stride',
            ($length < 1) || (($length % $layout->stride) !== 0) => "its {$length} bytes are not whole records of {$layout->stride}",
            ($data instanceof MemorySpan) && ($data->address === 0) => 'its span starts nowhere',
            default => null,
        };
        $native = match (true) {
            !is_null($refusal) => null,
            $data instanceof MemorySpan => $this->makeMeshFrom($data, $layout),
            default => $this->makeMesh($data, $layout),
        };

        if (is_null($refusal) && is_null($native)) {
            $refusal = ($data instanceof MemorySpan)
                ? 'its library could not upload it from memory'
                : 'its library could not upload it';
        }

        if (!is_null($refusal)) {
            $this->bridge->logFailure("Painter [{$this->name}] made no mesh: {$refusal}.");

            return null;
        }

        $mesh = new ShaderMesh($native, $layout, intdiv($length, $layout->stride));
        $this->meshes[spl_object_id($mesh)] = ['mesh' => WeakReference::create($mesh), 'native' => $native];

        return $mesh;
    }

    public function indices(string|MemorySpan $data, IndexFormat $format): ?Indices
    {
        $length = self::lengthOf($data);
        $refusal = match (true) {
            $this->status() === PaintingStatus::UNPREPARED => 'it is not prepared',
            ($length < 1) || (($length % $format->bytes()) !== 0) => "its {$length} bytes are not whole indices of {$format->bytes()}",
            ($data instanceof MemorySpan) && ($data->address === 0) => 'its span starts nowhere',
            default => null,
        };
        $native = is_null($refusal) ? $this->makeIndices($data, $format) : null;

        if (is_null($refusal) && is_null($native)) {
            $refusal = 'its library made no index data';
        }

        if (!is_null($refusal)) {
            $this->bridge->logFailure("Painter [{$this->name}] made no indices: {$refusal}.");

            return null;
        }

        $indices = new ShaderIndices($native, $format, intdiv($length, $format->bytes()));
        $this->index_sets[spl_object_id($indices)] = ['indices' => WeakReference::create($indices), 'native' => $native];

        return $indices;
    }

    public function data(string|MemorySpan $bytes, DataFormat $format, int $width, int $height): ?Data
    {
        $length = self::lengthOf($bytes);
        $side = $this->dataSide();
        $refusal = match (true) {
            $this->status() === PaintingStatus::UNPREPARED => 'it is not prepared',
            $side < 1 => 'its library reads no data',
            ($width < 1) || ($height < 1) => "data is at least one element a side, not {$width} x {$height}",
            max($width, $height) > $side => "its library holds at most {$side} elements a side, not {$width} x {$height}",
            $length !== ($width * $height * $format->bytes()) => "its {$length} bytes are not {$height} whole rows of ".($width * $format->bytes()),
            ($bytes instanceof MemorySpan) && ($bytes->address === 0) => 'its span starts nowhere',
            default => null,
        };
        $native = is_null($refusal) ? $this->makeData($bytes, $format, $width, $height) : null;

        if (is_null($refusal) && is_null($native)) {
            $refusal = 'its library could not upload it';
        }

        if (!is_null($refusal)) {
            $this->refuseData("made no data: {$refusal}");

            return null;
        }

        $data = new ShaderData($native, $format, $width, $height);
        $this->data[spl_object_id($data)] = ['data' => WeakReference::create($data), 'native' => $native];

        return $data;
    }

    public function update(Mesh|Indices|Data $held, string|MemorySpan $data, int $first = 0): bool
    {
        if ($held instanceof Data) {
            return $this->updateData($held, $data, $first);
        }

        $is_mesh = $held instanceof Mesh;
        $own = $is_mesh
            ? (($held instanceof ShaderMesh) && isset($this->meshes[spl_object_id($held)]))
            : (($held instanceof ShaderIndices) && isset($this->index_sets[spl_object_id($held)]));
        $each = $is_mesh ? $held->layout()->stride : $held->format()->bytes();
        $length = self::lengthOf($data);
        $what = $is_mesh ? 'mesh' : 'index set';

        $refusal = match (true) {
            !$own => "the {$what} is not one it made",
            ($length < 1) || (($length % $each) !== 0) => "its {$length} bytes are not whole records of {$each}",
            ($data instanceof MemorySpan) && ($data->address === 0) => 'its span starts nowhere',
            ($first < 0) || (($first + intdiv($length, $each)) > $held->count()) => "records {$first} to ".($first + intdiv($length, $each))." run past the {$held->count()} it holds",
            default => null,
        };

        if (is_null($refusal)) {
            // A library writes a buffer between passes: the open one is ended, and the next draw opens it again as it was.
            $this->endPassIfOpen();
            $written = $is_mesh
                ? $this->writeMesh($held->native, $data, $first * $each)
                : $this->writeIndices($held->native, $data, $first * $each);
            $refusal = $written ? null : "its library could not write the {$what}";
        }

        if (!is_null($refusal)) {
            $this->bridge->logFailure("Painter [{$this->name}] did not update a {$what}: {$refusal}.");

            return false;
        }

        return true;
    }

    private function updateData(Data $held, string|MemorySpan $bytes, int $first): bool
    {
        $length = self::lengthOf($bytes);
        $row = $held->width() * $held->format()->bytes();
        $rows = intdiv($length, $row);
        $refusal = match (true) {
            !$this->holdsData($held) => 'it is not data it made',
            ($length < 1) || (($length % $row) !== 0) => "its {$length} bytes are not whole rows of {$row}",
            ($bytes instanceof MemorySpan) && ($bytes->address === 0) => 'its span starts nowhere',
            ($first < 0) || (($first + $rows) > $held->height()) => "rows {$first} to ".($first + $rows)." run past the {$held->height()} it holds",
            default => null,
        };

        if (is_null($refusal)) {
            $this->endPassIfOpen();
            $refusal = $this->writeData($held->native, $bytes, $held->format(), $held->width(), $first, $rows) ? null : 'its library could not write it';
        }

        if (!is_null($refusal)) {
            $this->refuseData("did not update data: {$refusal}");

            return false;
        }

        return true;
    }

    /** Says why data was refused, once for each reason: a caller may ask in every frame. */
    private function refuseData(string $what): void
    {
        if (!isset($this->logged_data[$what])) {
            $this->logged_data[$what] = true;
            $this->bridge->logFailure("Painter [{$this->name}] {$what}.");
        }
    }

    private function holdsData(Data $data): bool
    {
        return ($data instanceof ShaderData) && isset($this->data[spl_object_id($data)]);
    }

    public function clipSpace(): ClipSpace
    {
        return new ClipSpace($this->clipSpaceYDown(), $this->clipSpaceDepthFromZero());
    }

    public function draw(
        string $shader,
        ?Mesh $mesh,
        int $vertices,
        int $instances = 1,
        string $values = '',
        array $textures = [],
        BlendMode $blend = BlendMode::NORMAL,
        ?DrawState $state = null,
        ?Indices $indices = null,
        int $first = 0,
    ): bool {
        if (!$this->requirePainting('draw')) {
            return false;
        }

        $state ??= new DrawState();
        $program = $this->ownProgram($shader);
        $refusal = match (true) {
            is_null($program) => "no set it holds has a loaded shader [{$shader}] with no role",
            !is_null($mesh) && !($mesh instanceof ShaderMesh) => 'the mesh is not one it made',
            !is_null($indices) && !(($indices instanceof ShaderIndices) && isset($this->index_sets[spl_object_id($indices)])) => 'the indices are not ones it made',
            !is_null($indices) && is_null($mesh) => 'indices name the records of a mesh, and it was given none',
            !is_null($indices) && ($mesh->layout()->step === VertexStep::INSTANCE) => 'indices name the records of a mesh that steps by vertex, and this one steps by instance',
            !is_null($indices) && (($first < 0) || (($first + $vertices) > $indices->count())) => "indices {$first} to ".($first + $vertices)." run past the {$indices->count()} it was given",
            is_null($indices) && ($first !== 0) => 'a first index was given with no indices',
            default => null,
        };

        [$bound, $buffers] = $this->resolveBindings($textures, $refusal);

        if (!is_null($refusal)) {
            $this->bridge->logFailure("Painter [{$this->name}] did not draw with shader [{$shader}]: {$refusal}.");

            return false;
        }

        // What a draw asks of depth and facing is refused once for each reason, and nothing is drawn.
        $unmet = match (true) {
            $state->plain() => null,
            !$this->takesDrawState() => 'its library reads no depth or facing from a draw',
            $state->usesDepth() && ($this->into instanceof ShaderTarget) && !$this->into->shape->depth => 'the target it draws into has no depth',
            $state->usesDepth() && !($this->into instanceof ShaderTarget) && !$this->bridge->asksForDepth() => 'its targets have no depth: config.painting.depth is off',
            default => null,
        };

        if (!is_null($unmet)) {
            if (!isset($this->logged_states[$unmet])) {
                $this->logged_states[$unmet] = true;
                $this->bridge->logFailure("Painter [{$this->name}] did not draw with shader [{$shader}]: {$unmet}.");
            }

            return false;
        }

        $scissor = $this->scissor();

        if (!$this->aim() || ($scissor === false)) {
            return $scissor === false;
        }

        [$color_source, $color_target, $alpha_source, $alpha_target] = self::factors($this->resolveBlendMode($blend));
        $this->drawMesh(new ShaderDraw(
            $program,
            $mesh?->layout(),
            ($mesh instanceof ShaderMesh) ? $mesh->native : null,
            '',
            $first,
            $vertices,
            max(1, $instances),
            is_null($mesh) || ($mesh->layout()->step === VertexStep::INSTANCE),
            $values,
            $bound,
            $color_source,
            $color_target,
            $alpha_source,
            $alpha_target,
            true,
            StencilMode::NONE,
            $scissor,
            $state->depth,
            $state->writes_depth,
            $state->cull,
            $state->front,
            ($indices instanceof ShaderIndices) ? $indices->native : null,
            $indices?->format(),
            $buffers,
        ));

        return true;
    }

    /**
     * What each binding of a draw or a compute reads, as the package is handed it: the textures with
     * how each is read, and the buffers. $refusal is given the first reason one cannot be, unless it
     * holds a reason already.
     *
     * @param array<int, Image|Texture|TextureBinding|Buffer> $textures
     * @return array{0: array<int, array{0: mixed, 1: ImageFilter, 2: Spread}>, 1: array<int, mixed>}
     */
    protected function resolveBindings(array $textures, ?string &$refusal): array
    {
        $bound = [];
        $buffers = [];

        foreach ($textures as $binding => $texture) {
            $given = ($texture instanceof TextureBinding) ? $texture->texture : $texture;

            if ($given instanceof Buffer) {
                $buffers[$binding] = $this->nativeBuffer($given);
                $refusal ??= is_null($buffers[$binding]) ? "the buffer at binding {$binding} is not one it can read" : null;

                continue;
            }

            $native = match (true) {
                $given instanceof Image => $this->resolveImage($given)['texture'] ?? null,
                $given instanceof Data => $this->holdsData($given) ? $given->native : null,
                default => (($given instanceof ShaderTexture) && $this->holdsTexture($given)) ? $given->native : null,
            };
            $refusal ??= match (true) {
                is_null($native) => "the texture at binding {$binding} is not one it can read",
                ($this->into instanceof ShaderTarget) && ($given instanceof ShaderTexture) && $this->into->holds($given) => "the texture at binding {$binding} belongs to the target being drawn into",
                default => null,
            };
            // Data is fetched by element: a library that filters whole numbers reads nothing at all.
            $bound[$binding] = match (true) {
                $given instanceof Data => [$native, ImageFilter::NEAREST, Spread::PAD],
                $texture instanceof TextureBinding => [$native, $texture->filter, $texture->spread],
                default => [$native, ImageFilter::BILINEAR, Spread::PAD],
            };
        }

        return [$bound, $buffers];
    }

    /**
     * What the package made for a buffer of this painter's; null for any other, and always from a
     * painter that does not compute.
     */
    protected function nativeBuffer(Buffer $buffer): mixed
    {
        return null;
    }

    /**
     * The compiled shader of that name with a compute stage, from the last set taken that has it.
     */
    protected function computeProgram(string $name): mixed
    {
        return $this->ownProgram($name, true);
    }

    /**
     * Ends the open pass: the next draw opens it again as it was.
     */
    protected function betweenPasses(): void
    {
        $this->endPassIfOpen();
    }

    /**
     * Called as each frame begins, once what nothing holds any longer was let go.
     */
    protected function swept(): void {}

    /**
     * A compute stage made into what the package runs; null when its graphics language refused it,
     * with what it said logged by the package, and from a package that does not compute. It is let go
     * with freeShader(), as a drawing shader is.
     */
    protected function compileCompute(ShaderSource $source): mixed
    {
        return null;
    }

    public function capture(Rect ...$areas): ?Texture
    {
        if (!$this->requirePainting('capture')) {
            return null;
        }

        if ($this->into instanceof ShaderTarget) {
            $this->bridge->logFailure("Painter [{$this->name}] captured nothing: a capture is of the frame, and draws are going into a target of the caller's own. Read that target's colour.");

            return null;
        }

        $geometry = $this->geometry();

        if (is_null($this->captured)) {
            $native = $this->makeOffscreen($geometry->width, $geometry->height);
            $this->captured = is_null($native) ? null : new ShaderTexture($native, $geometry->width, $geometry->height);
        }

        if (is_null($this->captured)) {
            $this->bridge->logFailure("Painter [{$this->name}] captured nothing: its library could not make a target to copy into.");

            return null;
        }

        $areas = empty($areas) ? [new Rect(0.0, 0.0, (float) $geometry->width, (float) $geometry->height)] : array_values($areas);
        [$from] = $this->aimed();
        $this->endPassIfOpen();
        $this->copyTarget($from, $this->captured->native, $areas);

        return $this->captured;
    }

    public function offscreen(int $width, int $height): ?Texture
    {
        $native = (($this->status() !== PaintingStatus::UNPREPARED) && ($width > 0) && ($height > 0))
            ? $this->makeOffscreen($width, $height)
            : null;

        if (is_null($native)) {
            $this->bridge->logFailure("Painter [{$this->name}] made no {$width} x {$height} offscreen target.");

            return null;
        }

        return $this->offscreens[] = new ShaderTexture($native, $width, $height);
    }

    public function target(TargetShape $shape): ?Target
    {
        $limits = $this->targetLimits();
        $colors = count($shape->colors);
        $refusal = match (true) {
            $this->status() === PaintingStatus::UNPREPARED => 'it is not prepared',
            ($limits['side'] < 1) || ($limits['colors'] < 1) => "its library makes no target of a caller's shape",
            ($shape->width < 1) || ($shape->height < 1) => "a target is at least one pixel a side, not {$shape->width} x {$shape->height}",
            max($shape->width, $shape->height) > $limits['side'] => "its library holds a target of at most {$limits['side']} pixels a side, not {$shape->width} x {$shape->height}",
            $colors < 1 => 'a target holds at least one colour',
            !array_is_list($shape->colors) || !empty(array_filter($shape->colors, fn (mixed $format) => !($format instanceof TextureFormat))) => 'each colour of a target is a TextureFormat',
            $colors > $limits['colors'] => "its library writes at most {$limits['colors']} colours in one pass, not {$colors}",
            !in_array($shape->samples, [1, 4], true) => "a target has 1 sample or 4, not {$shape->samples}",
            ($shape->samples !== 1) && ($colors > 1) => 'a target with more than one colour has one sample',
            ($shape->samples !== 1) && $shape->reads_depth => 'a target whose depth is read has one sample',
            $shape->reads_depth && !$shape->depth => 'a target whose depth is read has depth',
            default => null,
        };
        $native = is_null($refusal) ? $this->makeShapedTarget($shape) : null;

        if (is_null($refusal) && is_null($native)) {
            $refusal = 'its library could not make it';
        }

        if (!is_null($refusal)) {
            $this->bridge->logFailure("Painter [{$this->name}] made no target: {$refusal}.");

            return null;
        }

        $textures = [];

        foreach (array_keys($shape->colors) as $index) {
            $textures[] = new ShaderTexture($this->shapedTargetColor($native, $index), $shape->width, $shape->height);
        }

        $depth = $shape->reads_depth ? new ShaderTexture($this->shapedTargetDepth($native), $shape->width, $shape->height) : null;

        $target = new ShaderTarget($native, $shape, $textures, $depth);
        $this->targets[spl_object_id($target)] = [
            'target' => WeakReference::create($target),
            'textures' => array_map(WeakReference::create(...), is_null($depth) ? $textures : [...$textures, $depth]),
            'native' => $native,
        ];

        return $target;
    }

    public function into(Texture|Target $target, Closure $draw, bool $keeps = false): bool
    {
        if (!$this->requirePainting('into')) {
            return false;
        }

        $own = ($target instanceof Target) ? (($this->targets[spl_object_id($target)] ?? null)['target'] ?? null)?->get() === $target : in_array($target, $this->offscreens, true);

        if (!$own) {
            $what = ($target instanceof Target) ? 'a target: it is not one it made, or it was let go as the painter was released' : 'a texture: it is not an offscreen target it made';
            $this->bridge->logFailure("Painter [{$this->name}] did not draw into {$what}.");

            return false;
        }

        $outer = $this->into;
        $this->into = $target;
        $this->endPassIfOpen();
        // Cleared whole as it is entered; kept, a pass is opened that loads what the target holds.
        $results = $this->aim($keeps ? [] : [new Rect(0.0, 0.0, (float) $target->width(), (float) $target->height())]);

        try {
            if ($results) {
                $draw();
            }
        } finally {
            $this->endPassIfOpen();
            $this->into = $outer;
        }

        return $results;
    }

    protected function beginFrame(Matrix $base, array $changed_points, array $changed_pixels): bool
    {
        $geometry = $this->geometry();
        $this->sweep();
        $this->resetSecondTargets();
        $this->into = null;
        $this->pass = null;
        $this->fresh = [];

        $this->whole = empty($changed_points);
        $clear = $this->whole
            ? [new Rect(0.0, 0.0, (float) $geometry->width, (float) $geometry->height)]
            : $this->resolveRepainted($geometry, $changed_pixels);

        return $this->aim($clear);
    }

    /**
     * A whole frame on a surface, whose last pass is still open on the frame's target, is the
     * package's to finish straight onto the surface. Any other frame, and a frame the package
     * declines, ends as it always did: the pass is closed and the target is shown or read.
     */
    protected function endFrame(): bool
    {
        $this->into = null;
        $this->finishSecondTargets();

        if (is_null($this->surface)) {
            $this->endPassIfOpen();

            return $this->readInto($this->frame, $this->memory(), $this->repainted);
        }

        if ($this->whole && !is_null($this->pass) && ($this->pass === $this->frame) && $this->finishOnSurface($this->frame)) {
            $this->pass = null;

            return true;
        }

        $this->endPassIfOpen();

        return $this->show($this->frame);
    }

    /**
     * A shader painter clears and clips to one rectangle: the bounds of what changed, in whole pixels.
     */
    protected function resolveRepainted(SurfaceGeometry $geometry, array $changed_pixels): array
    {
        if (empty($changed_pixels)) {
            return [];
        }

        $bounds = $this->boundsOf($changed_pixels);
        $x0 = max(0.0, floor($bounds->x));
        $y0 = max(0.0, floor($bounds->y));
        $x1 = min((float) $geometry->width, ceil($bounds->x + $bounds->width));
        $y1 = min((float) $geometry->height, ceil($bounds->y + $bounds->height));

        return (($x1 > $x0) && ($y1 > $y0)) ? [new Rect($x0, $y0, $x1 - $x0, $y1 - $y0)] : [];
    }

    protected function freeTarget(): void
    {
        foreach ($this->spare as $target) {
            $this->freeOffscreen($target);
        }

        foreach ($this->offscreens as $texture) {
            $this->freeOffscreen($texture->native);
        }

        if (!is_null($this->captured)) {
            $this->freeOffscreen($this->captured->native);
        }

        if (!is_null($this->made_memory)) {
            $this->freeMemory($this->made_memory);
        }

        if (!is_null($this->frame)) {
            $this->freeFrameTarget($this->frame);
        }

        $this->spare = [];
        $this->offscreens = [];
        $this->captured = null;
        $this->made_memory = null;
        $this->frame = null;
        $this->pass = null;
    }

    /**
     * @return list<BlendMode>
     */
    protected function supportedBlendModes(): array
    {
        return [BlendMode::NORMAL, BlendMode::SCREEN, BlendMode::ADD];
    }

    protected function dashes(): DashSupport
    {
        return DashSupport::NONE;
    }

    /**
     * A mask is an ARGB8888 image whose alpha is used, so every image is ARGB8888.
     *
     * @return list<PixelFormat>
     */
    protected function supportedImageFormats(): array
    {
        return [PixelFormat::ARGB8888];
    }

    protected function pathBegin(): mixed
    {
        return new PathBuilder();
    }

    protected function pathMoveTo(mixed $builder, float $x, float $y): void
    {
        $builder->moveTo($x, $y);
    }

    protected function pathLineTo(mixed $builder, float $x, float $y): void
    {
        $builder->lineTo($x, $y);
    }

    protected function pathCubicTo(mixed $builder, float $x1, float $y1, float $x2, float $y2, float $x, float $y): void
    {
        $builder->cubicTo($x1, $y1, $x2, $y2, $x, $y);
    }

    protected function pathClose(mixed $builder): void
    {
        $builder->close();
    }

    protected function pathFinish(mixed $builder): mixed
    {
        return new FlattenedPath($builder->path());
    }

    /**
     * @return array{texture: mixed, width: int, height: int}|null
     */
    protected function buildImage(Image $image): mixed
    {
        $texture = $this->makeTexture($image);

        if (is_null($texture)) {
            $this->bridge->logFailure(
                "Painter [{$this->name}] did not draw a {$image->width()} x {$image->height()} image: its library could not upload it.",
            );

            return null;
        }

        $this->textures[spl_object_id($image)] = ['image' => WeakReference::create($image), 'texture' => $texture];

        return ['texture' => $texture, 'width' => $image->width(), 'height' => $image->height()];
    }

    /**
     * A shader painter opened no font. A run given as an outline is filled as a path. A run a library set
     * is drawn from the shapes its driver supplies.
     */
    protected function buildGlyphRun(GlyphRun $run): mixed
    {
        $outline = $run->outline();

        if (!is_null($outline)) {
            return $this->resolvePath($outline);
        }

        return is_null($run->library()) ? null : $this->uploadedGlyphs($run);
    }

    protected function drawPaint(mixed $source, BlendMode $blend): void
    {
        $bounds = $this->trackedClipBounds();
        $inverse = $this->trackedTransform()->inverse();

        if (!is_null($inverse)) {
            $this->cover($this->quad($bounds, $inverse), $source, $blend, StencilMode::NONE);
        }
    }

    protected function drawFillRect(float $x, float $y, float $width, float $height, mixed $source, BlendMode $blend): void
    {
        $this->cover($this->userQuad(new Rect($x, $y, $width, $height), $this->trackedTransform()), $source, $blend, StencilMode::NONE);
    }

    protected function drawFill(mixed $path, mixed $source, FillRule $rule, BlendMode $blend): void
    {
        $transform = $this->trackedTransform();
        $polygons = array_map(
            fn (array $contour) => $contour['points'],
            $path->contours(self::scaleOf($transform)),
        );

        $this->fillPolygons($polygons, $transform, $source, $rule, $blend);
    }

    protected function drawStroke(mixed $path, mixed $stroke, mixed $source, BlendMode $blend): void
    {
        $transform = $this->trackedTransform();

        $this->fillPolygons($path->outline($stroke, self::scaleOf($transform)), $transform, $source, FillRule::NON_ZERO, $blend);
    }

    protected function drawGlyphs(mixed $run, float $x, float $y, mixed $source, BlendMode $blend): void
    {
        if ($run instanceof UploadedGlyphs) {
            $this->drawUploadedGlyphs($run, $x, $y, $source, $blend);

            return;
        }

        if (!($run instanceof FlattenedPath)) {
            return;
        }

        $transform = $this->trackedTransform()->multiply(new Matrix(1.0, 0.0, 0.0, 1.0, $x, $y));
        $polygons = array_map(
            fn (array $contour) => $contour['points'],
            $run->contours(self::scaleOf($transform)),
        );

        $this->fillPolygons($polygons, $transform, $source, FillRule::NON_ZERO, $blend);
    }

    protected function drawImageNative(mixed $image, Rect $from, Rect $onto, float $opacity, ImageFilter $filter, BlendMode $blend): void
    {
        $program = $this->roleProgram(ShaderRole::IMAGE);
        $scissor = $this->scissor();

        if (is_null($program) || ($scissor === false) || !$this->aim()) {
            return;
        }

        $transform = $this->trackedTransform();
        $u0 = $from->x / $image['width'];
        $v0 = $from->y / $image['height'];
        $u1 = ($from->x + $from->width) / $image['width'];
        $v1 = ($from->y + $from->height) / $image['height'];
        $vertices = $this->corners($onto, $transform, [[$u0, $v0], [$u1, $v0], [$u1, $v1], [$u0, $v1]]);

        $this->emit(
            $program,
            $vertices,
            PaintBlock::image($this->viewport(), Matrix::identity(), $opacity, Spread::PAD, false),
            [1 => [$image['texture'], $filter, Spread::PAD]],
            self::factors($blend),
            StencilMode::NONE,
            $scissor,
        );
    }

    /**
     * A solid colour is drawn through the mask's alpha with the MASK role. Any other source is drawn
     * into a second target over the mask, which the mask then keeps only where its alpha is, as
     * Blend2D draws it with DST_IN, and that target is laid down with the blend mode.
     */
    protected function drawMask(mixed $mask, float $x, float $y, mixed $source, BlendMode $blend): void
    {
        $area = new Rect($x, $y, (float) $mask['width'], (float) $mask['height']);
        $transform = $this->trackedTransform();
        $program = $this->roleProgram(ShaderRole::MASK);

        if (is_null($program)) {
            return;
        }

        if (is_int($source)) {
            $this->maskWith($program, $mask, $area, $transform, $source, self::factors($blend));

            return;
        }

        $this->pushLayerTarget($this->trackedClipBounds(), 1.0, $blend);
        $this->drawFillRect($x, $y, $area->width, $area->height, $source, BlendMode::NORMAL);
        $this->maskWith($program, $mask, $area, $transform, 0xFF << 24 | 0xFFFFFF, [BlendFactor::ZERO, BlendFactor::SRC_ALPHA, BlendFactor::ZERO, BlendFactor::SRC_ALPHA]);
        $this->popLayerTarget();
    }

    protected function drawSave(): void
    {
        $this->recordSecondTargetSave();
    }

    protected function drawRestore(): void
    {
        $this->restoreSecondTargetsForSave();
    }

    /**
     * The transform is the tracked one, read at each draw.
     */
    protected function drawTransform(Matrix $matrix): void {}

    /**
     * The clip's bounds are the tracked ones, the scissor of each draw.
     */
    protected function drawClipRect(float $x, float $y, float $width, float $height): void {}

    protected function drawClipPath(mixed $path, FillRule $rule): void
    {
        $this->pushPathClipTarget($this->trackedClipBounds(), ['path' => $path, 'transform' => $this->trackedTransform()], $rule);
    }

    protected function drawBeginLayer(float $opacity, BlendMode $blend): void
    {
        $this->pushLayerTarget($this->trackedClipBounds(), $opacity, $blend);
    }

    /**
     * Path clips opened inside the layer and not restored are laid down first, then the layer.
     */
    protected function drawEndLayer(): void
    {
        while (!empty($this->second_targets) && ($this->second_targets[count($this->second_targets) - 1]['kind'] === SecondTargetKind::PATH_CLIP)) {
            $entry = array_pop($this->second_targets);
            $this->compositeSecondTarget($entry['target'], $entry['bounds'], 1.0, BlendMode::NORMAL, $entry['clip_path'], $entry['clip_rule']);
            $this->closeSecondTarget($entry['target']);
        }

        $this->popLayerTarget();
    }

    protected function openSecondTarget(Rect $bounds): mixed
    {
        $geometry = $this->geometry();
        $target = array_pop($this->spare) ?? $this->makeOffscreen($geometry->width, $geometry->height);

        if (is_null($target)) {
            $this->bridge->logFailure("Painter [{$this->name}] drew a layer or clip in place: its library could not make a second target.");
        }

        $this->endPassIfOpen();

        if (!is_null($target)) {
            $this->fresh[] = $target;
        }

        return $target;
    }

    protected function compositeSecondTarget(mixed $target, Rect $bounds, float $opacity, BlendMode $blend, mixed $clip_path, ?FillRule $clip_rule): void
    {
        $this->layDownTarget($target, $bounds, $opacity, self::factors($blend), $clip_path, $clip_rule);
    }

    /**
     * Draws a second target over the one draws go into, through a clip path where there is one.
     *
     * @param array{0: BlendFactor, 1: BlendFactor, 2: BlendFactor, 3: BlendFactor} $factors
     */
    private function layDownTarget(mixed $target, Rect $bounds, float $opacity, array $factors, mixed $clip_path, ?FillRule $clip_rule): void
    {
        $empty = in_array($target, $this->fresh, true);
        $program = (is_null($target) || $empty) ? null : $this->roleProgram(ShaderRole::IMAGE);
        $scissor = $this->scissor();

        if (is_null($program) || ($scissor === false)) {
            return;
        }

        $this->endPassIfOpen();
        $geometry = $this->geometry();
        $width = (float) $geometry->width;
        $height = (float) $geometry->height;
        $turned = $this->rendersBottomUp();
        $stencil = StencilMode::NONE;

        if (!is_null($clip_path) && !$this->markPolygons(
            array_map(fn (array $contour) => $contour['points'], $clip_path['path']->contours(self::scaleOf($clip_path['transform']))),
            $clip_path['transform'],
            $clip_rule ?? FillRule::NON_ZERO,
            $scissor,
        )) {
            return;
        }

        if (!is_null($clip_path)) {
            $stencil = StencilMode::COVER;
        }

        if (!$this->aim()) {
            return;
        }

        $vertices = '';
        $corners = [
            [$bounds->x, $bounds->y],
            [$bounds->x + $bounds->width, $bounds->y],
            [$bounds->x + $bounds->width, $bounds->y + $bounds->height],
            [$bounds->x, $bounds->y + $bounds->height],
        ];

        foreach ([0, 1, 2, 0, 2, 3] as $corner) {
            [$px, $py] = $corners[$corner];
            $vertices .= pack('g*', $px, $py, $px / $width, $py / $height);
        }

        $this->emit(
            $program,
            $vertices,
            PaintBlock::image($this->viewport(), Matrix::identity(), $opacity, Spread::PAD, $turned),
            [1 => [$target, ImageFilter::NEAREST, Spread::PAD]],
            $factors,
            $stencil,
            $scissor,
        );
    }

    protected function closeSecondTarget(mixed $target): void
    {
        if (!is_null($target)) {
            $this->fresh = array_values(array_filter($this->fresh, fn (mixed $opened) => $opened !== $target));
            $this->spare[] = $target;
        }
    }

    /**
     * The shading language the package's graphics language reads, by the name its compilers know it by.
     */
    abstract protected function language(): string;

    /**
     * Whether the package's clip space has y pointing down, as Vulkan's does.
     */
    abstract protected function clipSpaceYDown(): bool;

    /**
     * Whether a target the package drew into is read with its rows turned over, as an OpenGL texture
     * drawn into is.
     */
    abstract protected function rendersBottomUp(): bool;

    /**
     * A vertex and a fragment stage made into what the package draws with; null when its graphics
     * language refused them, with what it said logged by the package.
     */
    abstract protected function compileShader(ShaderSource $vertex, ShaderSource $fragment): mixed;

    abstract protected function freeShader(mixed $program): void;

    /**
     * The painter's target: premultiplied colour of 32 bits, 4 samples resolved at endPass(), and an 8-bit
     * stencil, kept from one frame to the next. With a handle it is shown there by show(); with none it is
     * offscreen. $api is the name the surface asked its host to suit, or null.
     */
    abstract protected function makeTarget(int $width, int $height, ?NativeHandle $handle, ?string $api): mixed;

    abstract protected function freeFrameTarget(mixed $target): void;

    /**
     * A target like the painter's own, with no handle, that a draw can also read as a texture.
     */
    abstract protected function makeOffscreen(int $width, int $height): mixed;

    abstract protected function freeOffscreen(mixed $target): void;

    /**
     * The image's premultiplied ARGB8888 pixels as a texture, read from its address.
     */
    abstract protected function makeTexture(Image $image): mixed;

    abstract protected function freeTexture(mixed $texture): void;

    abstract protected function makeMesh(string $data, VertexLayout $layout): mixed;

    abstract protected function freeMesh(mixed $mesh): void;

    /*
     * What follows a package writes when its library can. Each answers, until it is written, that the
     * library cannot: a package made before these was added paints exactly as it did.
     */

    /**
     * Whether the package's drawMesh() reads a draw's depth compare, depth write, cull mode and winding,
     * and its targets carry depth when the bridge's asksForDepth() is true: cleared to the far value
     * wherever a pass clears colour.
     */
    protected function takesDrawState(): bool
    {
        return false;
    }

    /**
     * Whether the package's clip space has depth from 0 at the near plane to 1 at the far; false where
     * it runs from -1 to 1.
     */
    protected function clipSpaceDepthFromZero(): bool
    {
        return true;
    }

    /**
     * As makeMesh(), from memory the caller owns: the library copies it, and PHP reads none of it.
     * Null when the package has no way to.
     */
    protected function makeMeshFrom(MemorySpan $data, VertexLayout $layout): mixed
    {
        return null;
    }

    /**
     * Index data the package's drawMesh() draws through; null when the package draws no indexed meshes.
     */
    protected function makeIndices(string|MemorySpan $data, IndexFormat $format): mixed
    {
        return null;
    }

    /**
     * Frees what makeIndices() answered. A package that makes index data writes this with it; one
     * that reaches here made index data and left it held, which is logged.
     */
    protected function freeIndices(mixed $indices): void
    {
        $this->bridge->logFailure("Painter [{$this->name}] could not free index data: its package makes it and does not free it.");
    }

    /**
     * The most elements along one side of a data texture the library holds, as it reports it. Zero,
     * from a package that does not write this and the three after it, refuses all data.
     */
    protected function dataSide(): int
    {
        return 0;
    }

    /**
     * A texture of whole numbers, $height rows of $width elements filled exactly by the bytes, which a
     * shader of either stage reads with a fetch by element. drawMesh() is handed what this answers
     * among a draw's textures. The library copies a span from its address. Null when it could not.
     */
    protected function makeData(string|MemorySpan $bytes, DataFormat $format, int $width, int $height): mixed
    {
        return null;
    }

    /**
     * Writes over $rows whole rows from $row on, in order with the draws before and after it. No pass
     * is open.
     */
    protected function writeData(mixed $native, string|MemorySpan $bytes, DataFormat $format, int $width, int $row, int $rows): bool
    {
        return false;
    }

    /**
     * Frees what makeData() answered. A package that makes data writes this with it.
     */
    protected function freeData(mixed $native): void
    {
        $this->bridge->logFailure("Painter [{$this->name}] could not free data: its package makes it and does not free it.");
    }

    /**
     * Lets go of whatever else the package made on the surface's native handle and kept between
     * prepares: the frame target is freed already. A package that keeps nothing there writes nothing.
     */
    protected function forgetHandle(): void {}

    /**
     * Makes the library show frames on the painter's surface that way; false when the library or the
     * surface has not that way, and from a package that does not write this. It is asked again each
     * time the painter's target is made on a surface, since what it set may have been made anew.
     */
    protected function applySync(PresentSync $sync): bool
    {
        return false;
    }

    /**
     * Whether the pass a package is opening may be the one finishOnSurface() is asked to finish: it is
     * on the frame's target, in a frame begun whole, on a surface. A package reads this inside
     * beginPass() when its library must be told where a pass resolves as the pass is opened.
     */
    protected function endsOnSurface(): bool
    {
        return $this->whole && !is_null($this->surface) && is_null($this->into) && is_null($this->activeSecondTarget());
    }

    /**
     * Ends the open pass on the frame's target by resolving its samples straight into the surface's
     * own picture, and shows it: no finished picture is copied a second time. The target keeps its
     * samples, so a later frame of changed rectangles draws over what was there. True when the frame
     * is shown. False leaves the pass open and untouched, and the base closes it and calls show(), as
     * it does for a package that does not write this.
     */
    protected function finishOnSurface(mixed $target): bool
    {
        return false;
    }

    /**
     * The largest side, in pixels, of a target the library holds, and the most colours it writes in
     * one pass, each as the library reports it. A package that makes no target of a caller's shape
     * answers zero for both.
     *
     * @return array{side: int, colors: int}
     */
    protected function targetLimits(): array
    {
        return ['side' => 0, 'colors' => 0];
    }

    /**
     * A target of the shape, which beginPass() opens a pass on and drawMesh() draws into with
     * pipelines made for its formats and samples; null when the library could not make it. Every
     * target carries a stencil, so the drawing commands fill paths in it as they do in the frame.
     * The base has refused a shape with no colour, more colours or a longer side than
     * targetLimits() answers, more than one colour or depth that is read with four samples, and
     * depth that is read without depth.
     */
    protected function makeShapedTarget(TargetShape $shape): mixed
    {
        return null;
    }

    /**
     * Frees what makeShapedTarget() answered. A package that makes such targets writes this with it;
     * one that reaches here made a target and left it held, which is logged.
     */
    protected function freeShapedTarget(mixed $target): void
    {
        $this->bridge->logFailure("Painter [{$this->name}] could not free a target of a caller's shape: its package makes them and frees none.");
    }

    /**
     * What a draw binds to read colour $index of a target makeShapedTarget() answered, as drawMesh()
     * is handed it among a draw's textures.
     */
    protected function shapedTargetColor(mixed $target, int $index): mixed
    {
        return null;
    }

    /**
     * What a draw binds to read the depth of a target whose shape asked to read it.
     */
    protected function shapedTargetDepth(mixed $target): mixed
    {
        return null;
    }

    /**
     * Writes over a mesh's bytes from $offset on. No pass is open. False when the package cannot.
     */
    protected function writeMesh(mixed $mesh, string|MemorySpan $data, int $offset): bool
    {
        return false;
    }

    /**
     * Writes over an index set's bytes from $offset on. No pass is open. False when the package cannot.
     */
    protected function writeIndices(mixed $indices, string|MemorySpan $data, int $offset): bool
    {
        return false;
    }

    /**
     * Memory of 32 bits a pixel the package made, for a frame to be copied into.
     */
    abstract protected function makeMemory(int $width, int $height): ?PixelMemory;

    abstract protected function freeMemory(PixelMemory $memory): void;

    /**
     * Opens a pass drawing into $target. What it holds is kept, but for the rectangles in $clear, in
     * pixels, which are cleared to transparent with their stencil set to 0.
     *
     * @param list<Rect> $clear
     */
    abstract protected function beginPass(mixed $target, array $clear): bool;

    /**
     * Ends the open pass, so what it drew is in its target.
     */
    abstract protected function endPass(): void;

    abstract protected function drawMesh(ShaderDraw $draw): void;

    /**
     * Copies the areas, in pixels, of $from into the same places in $into. No pass is open.
     *
     * @param list<Rect> $areas
     */
    abstract protected function copyTarget(mixed $from, mixed $into, array $areas): void;

    /**
     * Shows the target on the handle it was made on.
     */
    abstract protected function show(mixed $target): bool;

    /**
     * Copies the areas, in pixels, of the target into the memory, rows from the top.
     *
     * @param list<Rect> $areas
     */
    abstract protected function readInto(mixed $target, PixelMemory $memory, array $areas): bool;

    protected static function lengthOf(string|MemorySpan $data): int
    {
        return ($data instanceof MemorySpan) ? $data->length : strlen($data);
    }

    private function becomeReady(SurfaceGeometry $geometry, mixed $frame, ?PixelMemory $memory): void
    {
        if ($this->status() !== PaintingStatus::UNPREPARED) {
            $this->freeTarget();
        }

        $this->unregistered();
        $this->frame = $frame;
        $this->surface = null;
        $this->given_memory = null;
        $this->last_buffer = null;
        $this->repainted = [];
        $this->state = new PainterReady($geometry, $memory);

        foreach ($this->sets as $name => $set) {
            if (!($this->lazy[$name] ?? false)) {
                $this->compileAll($name);
            }
        }
    }

    private function outsideFrame(string $verb, ShaderSet $set): bool
    {
        $results = $this->status() !== PaintingStatus::PAINTING;

        if (!$results) {
            $this->bridge->logFailure("Painter [{$this->name}] did not {$verb} shader set [{$set->name}]: a frame is in progress.");
        }

        return $results;
    }

    /**
     * Holds the set, last, in place of any set of its name.
     */
    private function take(ShaderSet $set, bool $lazily): void
    {
        if (isset($this->sets[$set->name])) {
            $this->forget($set->name);
        }

        $this->sets[$set->name] = $set;
        $this->lazy[$set->name] = $lazily;
        $this->logged_roles = [];
    }

    private function forget(string $name): void
    {
        foreach ($this->programs[$name] ?? [] as $program) {
            if ($program !== false) {
                $this->freeShader($program);
            }
        }

        unset($this->sets[$name], $this->lazy[$name], $this->programs[$name]);
    }

    private function compileAll(string $set): bool
    {
        $results = true;

        foreach ($this->sets[$set]->names() as $shader) {
            $results = !is_null($this->program($set, $shader)) && $results;
        }

        return $results;
    }

    /**
     * What a shader of a held set compiled to, compiled now when it was not yet; null when it did not
     * compile, and while the painter is unprepared.
     */
    private function program(string $set, string $shader): mixed
    {
        $kept = $this->programs[$set][$shader] ?? null;

        if (is_null($kept) && ($this->status() !== PaintingStatus::UNPREPARED)) {
            $kept = $this->programs[$set][$shader] = $this->compile($this->sets[$set], $shader) ?? false;
        }

        return ($kept === false) ? null : $kept;
    }

    private function compile(ShaderSet $set, string $name): mixed
    {
        $shader = $set->shader($name);
        $language = $this->language();

        if ($shader->computes()) {
            $source = ShaderCompiling::source($shader, $language, ShaderStage::COMPUTE);
            $results = is_null($source) ? null : $this->compileCompute($source);
        } else {
            $vertex = ShaderCompiling::source($shader, $language, ShaderStage::VERTEX);
            $fragment = is_null($vertex) ? null : ShaderCompiling::source($shader, $language, ShaderStage::FRAGMENT);
            $results = is_null($fragment) ? null : $this->compileShader($vertex, $fragment);
        }

        if (is_null($results)) {
            $this->bridge->logFailure("Painter [{$this->name}] could not use shader [{$name}] of set [{$set->name}] in [{$language}].");
        }

        return $results;
    }

    /**
     * The compiled shader that fills a role, from the last set taken that has one that compiles.
     */
    private function filling(ShaderRole $role): mixed
    {
        foreach (array_reverse($this->sets, true) as $name => $set) {
            $shader = $set->filling($role);
            $program = is_null($shader) ? null : $this->program($name, $shader->name);

            if (!is_null($program)) {
                return $program;
            }
        }

        return null;
    }

    private function roleProgram(ShaderRole $role): mixed
    {
        $results = $this->filling($role);

        if (is_null($results) && !isset($this->logged_roles[$role->value])) {
            $this->logged_roles[$role->value] = true;
            $this->bridge->logFailure(
                "Painter [{$this->name}] drew nothing that needs a [{$role->value}] shader: no shader set it holds has one that compiled.",
            );
        }

        return $results;
    }

    /**
     * The compiled shader of that name with no role, from the last set taken that has it, which
     * draws or computes as asked.
     */
    private function ownProgram(string $name, bool $computes = false): mixed
    {
        foreach (array_reverse($this->sets, true) as $set_name => $set) {
            $shader = $set->shader($name);

            if (!is_null($shader) && is_null($shader->role) && ($shader->computes() === $computes)) {
                return $this->program($set_name, $name);
            }
        }

        return null;
    }

    /**
     * Fills polygons in user space by the rule: their fan marks the stencil with the COVERAGE shader,
     * then their bounds are covered with the source where the stencil is marked.
     *
     * @param list<list<array{0: float, 1: float}>> $polygons
     */
    private function fillPolygons(array $polygons, Matrix $transform, mixed $source, FillRule $rule, BlendMode $blend): void
    {
        $scissor = $this->scissor();
        $inverse = $transform->inverse();

        if (($scissor === false) || is_null($inverse) || is_null($this->paintOf($source))) {
            return;
        }

        $pixels = [];

        foreach ($polygons as $polygon) {
            foreach ($polygon as [$x, $y]) {
                $pixels[] = $transform->apply($x, $y);
            }
        }

        if ((count($pixels) < 3) || !$this->markPolygons($polygons, $transform, $rule, $scissor)) {
            return;
        }

        $xs = array_column($pixels, 0);
        $ys = array_column($pixels, 1);
        $bounds = new Rect(min($xs), min($ys), max($xs) - min($xs), max($ys) - min($ys));

        $this->cover($this->quad($bounds, $inverse), $source, $blend, StencilMode::COVER);
    }

    /**
     * Marks the polygons' fan in the stencil of the current target, by the rule.
     *
     * @param list<list<array{0: float, 1: float}>> $polygons
     * @return bool false when nothing was marked
     */
    private function markPolygons(array $polygons, Matrix $transform, FillRule $rule, ?Rect $scissor): bool
    {
        $program = $this->roleProgram(ShaderRole::COVERAGE);
        $vertices = '';

        foreach ($polygons as $polygon) {
            $count = count($polygon);

            for ($i = 1; $i < $count - 1; $i++) {
                foreach ([$polygon[0], $polygon[$i], $polygon[$i + 1]] as [$x, $y]) {
                    [$px, $py] = $transform->apply($x, $y);
                    $vertices .= pack('g*', $px, $py, $x, $y);
                }
            }
        }

        if (is_null($program) || ($vertices === '') || !$this->aim()) {
            return false;
        }

        $this->emit(
            $program,
            $vertices,
            PaintBlock::solid($this->viewport(), 0),
            [],
            self::factors(BlendMode::NORMAL),
            ($rule === FillRule::EVEN_ODD) ? StencilMode::EVEN_ODD : StencilMode::NON_ZERO,
            $scissor,
            false,
        );

        return true;
    }

    /**
     * Draws vertices with the source's role.
     */
    private function cover(string $vertices, mixed $source, BlendMode $blend, StencilMode $stencil): void
    {
        $paint = $this->paintOf($source);
        $scissor = $this->scissor();

        if (is_null($paint) || ($scissor === false) || ($vertices === '') || !$this->aim()) {
            return;
        }

        [$program, $values, $textures] = $paint;
        $this->emit($program, $vertices, $values, $textures, self::factors($blend), $stencil, $scissor);
    }

    /**
     * The role's compiled shader, its values and its textures for a source; null when its role is lacking
     * or its image cannot be read.
     *
     * @return array{0: mixed, 1: string, 2: array<int, array{0: mixed, 1: ImageFilter, 2: Spread}>}|null
     */
    private function paintOf(mixed $source): ?array
    {
        $viewport = $this->viewport();

        if (($source instanceof LinearGradient) || ($source instanceof RadialGradient)) {
            $this->noteStops($source);
        }

        if ($source instanceof ImagePattern) {
            $image = $this->resolveImage($source->image);
            $inverse = $source->matrix->inverse();

            if (is_null($image) || is_null($inverse)) {
                return null;
            }

            $paint = (new Matrix(1.0 / $image['width'], 0.0, 0.0, 1.0 / $image['height'], 0.0, 0.0))->multiply($inverse);
            $program = $this->roleProgram(ShaderRole::IMAGE);

            return is_null($program) ? null : [
                $program,
                PaintBlock::image($viewport, $paint, 1.0, $source->spread, false),
                [1 => [$image['texture'], $source->filter, $source->spread]],
            ];
        }

        [$role, $values] = match (true) {
            $source instanceof LinearGradient => [ShaderRole::LINEAR_GRADIENT, PaintBlock::linear($viewport, $source)],
            $source instanceof RadialGradient => [ShaderRole::RADIAL_GRADIENT, PaintBlock::radial($viewport, $source)],
            default => [ShaderRole::SOLID, PaintBlock::solid($viewport, (int) $source)],
        };
        $program = $this->roleProgram($role);

        return is_null($program) ? null : [$program, $values, []];
    }

    /**
     * @param array{texture: mixed, width: int, height: int} $mask
     * @param array{0: BlendFactor, 1: BlendFactor, 2: BlendFactor, 3: BlendFactor} $factors
     */
    private function maskWith(mixed $program, array $mask, Rect $area, Matrix $transform, int $color, array $factors, ImageFilter $filter = ImageFilter::BILINEAR): void
    {
        $scissor = $this->scissor();

        if (($scissor === false) || !$this->aim()) {
            return;
        }

        $this->emit(
            $program,
            $this->corners($area, $transform, [[0.0, 0.0], [1.0, 0.0], [1.0, 1.0], [0.0, 1.0]]),
            PaintBlock::image($this->viewport(), Matrix::identity(), 1.0, Spread::PAD, false, $color),
            [1 => [$mask['texture'], $filter, Spread::PAD]],
            $factors,
            StencilMode::NONE,
            $scissor,
        );
    }

    private function noteStops(LinearGradient|RadialGradient $gradient): void
    {
        if (!$this->logged_stops && (count($gradient->stops) > PaintBlock::stops())) {
            $this->logged_stops = true;
            $this->bridge->logFailure(
                "Painter [{$this->name}] drew a gradient of ".count($gradient->stops).' stops with its first '.PaintBlock::stops().'.',
            );
        }
    }

    /**
     * @param array<int, array{0: mixed, 1: ImageFilter, 2: Spread}> $textures
     * @param array{0: BlendFactor, 1: BlendFactor, 2: BlendFactor, 3: BlendFactor} $factors
     */
    private function emit(mixed $program, string $vertices, string $values, array $textures, array $factors, StencilMode $stencil, ?Rect $scissor, bool $writes_color = true): void
    {
        $this->drawMesh(new ShaderDraw(
            $program,
            self::roleLayout(),
            null,
            $vertices,
            0,
            intdiv(strlen($vertices), 16),
            1,
            false,
            $values,
            $textures,
            $factors[0],
            $factors[1],
            $factors[2],
            $factors[3],
            $writes_color,
            $stencil,
            $scissor,
        ));
    }

    /**
     * Two triangles over a rectangle in pixels, with the points in user space the inverse takes them to.
     */
    private function quad(Rect $pixels, Matrix $inverse): string
    {
        $results = '';
        $corners = [
            [$pixels->x, $pixels->y],
            [$pixels->x + $pixels->width, $pixels->y],
            [$pixels->x + $pixels->width, $pixels->y + $pixels->height],
            [$pixels->x, $pixels->y + $pixels->height],
        ];

        foreach ([0, 1, 2, 0, 2, 3] as $corner) {
            [$px, $py] = $corners[$corner];
            [$ux, $uy] = $inverse->apply($px, $py);
            $results .= pack('g*', $px, $py, $ux, $uy);
        }

        return $results;
    }

    /**
     * Two triangles over a rectangle in user space, each corner taken to pixels, with its own point.
     */
    private function userQuad(Rect $user, Matrix $transform): string
    {
        return $this->corners($user, $transform, [
            [$user->x, $user->y],
            [$user->x + $user->width, $user->y],
            [$user->x + $user->width, $user->y + $user->height],
            [$user->x, $user->y + $user->height],
        ]);
    }

    /**
     * @param list<array{0: float, 1: float}> $coords the point each corner carries, clockwise from the top left
     */
    private function corners(Rect $user, Matrix $transform, array $coords): string
    {
        $results = '';
        $corners = [
            [$user->x, $user->y],
            [$user->x + $user->width, $user->y],
            [$user->x + $user->width, $user->y + $user->height],
            [$user->x, $user->y + $user->height],
        ];

        foreach ([0, 1, 2, 0, 2, 3] as $corner) {
            [$px, $py] = $transform->apply(...$corners[$corner]);
            $results .= pack('g*', $px, $py, ...$coords[$corner]);
        }

        return $results;
    }

    /**
     * The target draws go into: into()'s, the innermost second target's, or the frame's, with its size.
     *
     * @return array{0: mixed, 1: int, 2: int}
     */
    private function aimed(): array
    {
        $geometry = $this->geometry();
        $second = $this->activeSecondTarget();

        return match (true) {
            !is_null($this->into) => [$this->into->native, $this->into->width(), $this->into->height()],
            !is_null($second) => [$second, $geometry->width, $geometry->height],
            default => [$this->frame, $geometry->width, $geometry->height],
        };
    }

    /**
     * Opens a pass on the target draws go into, when the open one is another's.
     *
     * @param list<Rect> $clear what to clear when a pass is opened; a second target opened is cleared whole
     */
    private function aim(array $clear = []): bool
    {
        [$target, $width, $height] = $this->aimed();

        if (is_null($target)) {
            return false;
        }

        if (!is_null($this->pass) && ($this->pass === $target)) {
            return true;
        }

        $this->endPassIfOpen();

        if (in_array($target, $this->fresh, true)) {
            $clear = [new Rect(0.0, 0.0, (float) $width, (float) $height)];
            $this->fresh = array_values(array_filter($this->fresh, fn (mixed $opened) => $opened !== $target));
        }

        $results = $this->beginPass($target, $clear);
        $this->pass = $results ? $target : null;
        $this->pass_width = $width;
        $this->pass_height = $height;

        if (!$results) {
            $this->bridge->logFailure("Painter [{$this->name}] drew nothing: its library could not open a pass.");
        }

        return $results;
    }

    /**
     * Whether the texture is one this painter still holds: the capture, an offscreen, or a texture of
     * a target of a caller's shape. A capture or an offscreen let go as the painter's own target was
     * remade is not, and nothing is once the painter is released.
     */
    private function holdsTexture(ShaderTexture $texture): bool
    {
        if (($texture === $this->captured) || in_array($texture, $this->offscreens, true)) {
            return true;
        }

        return array_any(
            $this->targets,
            fn (array $kept) => array_any($kept['textures'], fn (WeakReference $held) => $held->get() === $texture),
        );
    }

    /**
     * As the painter's target is made on a surface: the way config asks for is taken the first time,
     * and the way the painter shows frames is set again on what was just made. Synced, which every
     * library shows without being asked, asks nothing of a package.
     */
    private function syncOnSurface(): void
    {
        $asked = $this->bridge->asksForSync();

        if (!$this->sync_asked && ($asked !== $this->sync)) {
            $this->sync_asked = true;
            $this->setSync($asked);

            return;
        }

        $this->sync_asked = true;

        if (($this->sync !== PresentSync::SYNCED) && !$this->applySync($this->sync)) {
            $this->bridge->logFailure("Painter [{$this->name}] shows its frames [synced] again: its library could not keep [{$this->sync->value}] on the surface it was prepared on.");
            $this->sync = PresentSync::SYNCED;
        }
    }

    /**
     * Takes back what the painter registered with the surface it was prepared on.
     */
    private function unregistered(): void
    {
        if (!is_null($this->unregister)) {
            ($this->unregister)();
            $this->unregister = null;
        }
    }

    private function endPassIfOpen(): void
    {
        if (!is_null($this->pass)) {
            $this->endPass();
            $this->pass = null;
        }
    }

    /**
     * The scissor for a draw: the tracked clip's bounds in whole pixels, or null inside into(); false
     * when nothing is left to draw in.
     */
    private function scissor(): Rect|false|null
    {
        if (!is_null($this->into)) {
            return null;
        }

        $geometry = $this->geometry();
        $bounds = $this->trackedClipBounds();
        $x0 = max(0.0, floor($bounds->x));
        $y0 = max(0.0, floor($bounds->y));
        $x1 = min((float) $geometry->width, ceil($bounds->x + $bounds->width));
        $y1 = min((float) $geometry->height, ceil($bounds->y + $bounds->height));

        return (($x1 > $x0) && ($y1 > $y0)) ? new Rect($x0, $y0, $x1 - $x0, $y1 - $y0) : false;
    }

    /**
     * What the role shaders' viewport is for the pass's target: a point in pixels times xy, plus zw, is
     * in clip space.
     *
     * @return array{0: float, 1: float, 2: float, 3: float}
     */
    private function viewport(): array
    {
        [, $width, $height] = $this->aimed();

        return $this->clipSpaceYDown()
            ? [2.0 / $width, 2.0 / $height, -1.0, -1.0]
            : [2.0 / $width, -2.0 / $height, -1.0, 1.0];
    }

    /**
     * Frees what was made for images and meshes that are gone, or whose memory was released.
     */
    private function sweep(): void
    {
        foreach ($this->textures as $id => $kept) {
            $image = $kept['image']->get();

            if (is_null($image) || ($image->memory()->address === 0)) {
                $this->freeTexture($kept['texture']);
                unset($this->textures[$id]);
            }
        }

        foreach ($this->meshes as $id => $kept) {
            if (is_null($kept['mesh']->get())) {
                $this->freeMesh($kept['native']);
                unset($this->meshes[$id]);
            }
        }

        foreach ($this->index_sets as $id => $kept) {
            if (is_null($kept['indices']->get())) {
                $this->freeIndices($kept['native']);
                unset($this->index_sets[$id]);
            }
        }

        // A target is let go once nothing holds it nor a texture of it: a caller may keep only what it reads.
        foreach ($this->targets as $id => $kept) {
            if (is_null($kept['target']->get()) && array_all($kept['textures'], fn (WeakReference $held) => is_null($held->get()))) {
                $this->freeShapedTarget($kept['native']);
                unset($this->targets[$id]);
            }
        }

        foreach ($this->data as $id => $kept) {
            if (is_null($kept['data']->get())) {
                $this->freeData($kept['native']);
                unset($this->data[$id]);
            }
        }

        $this->swept();
    }

    /**
     * How far the transform stretches a unit at most, for how finely a path is cut.
     */
    private static function scaleOf(Matrix $transform): float
    {
        return max(hypot($transform->xx, $transform->yx), hypot($transform->xy, $transform->yy));
    }

    /**
     * The blend factors for premultiplied colour, for colour and then for alpha: NORMAL is source over,
     * SCREEN adds the source and keeps of the target what the source leaves, and ADD adds the two.
     *
     * @return array{0: BlendFactor, 1: BlendFactor, 2: BlendFactor, 3: BlendFactor}
     */
    private static function factors(BlendMode $blend): array
    {
        return match ($blend) {
            BlendMode::SCREEN => [BlendFactor::ONE, BlendFactor::ONE_MINUS_SRC_COLOR, BlendFactor::ONE, BlendFactor::ONE_MINUS_SRC_ALPHA],
            BlendMode::ADD => [BlendFactor::ONE, BlendFactor::ONE, BlendFactor::ONE, BlendFactor::ONE],
            default => [BlendFactor::ONE, BlendFactor::ONE_MINUS_SRC_ALPHA, BlendFactor::ONE, BlendFactor::ONE_MINUS_SRC_ALPHA],
        };
    }
}
