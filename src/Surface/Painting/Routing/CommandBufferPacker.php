<?php

namespace Surface\Painting\Routing;

use WeakMap;
use RuntimeException;
use Surface\Drawing\CommandBuffer;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\Commands\Path;
use Surface\Contracts\Drawing\Commands\Image;
use Surface\Contracts\Drawing\Commands\Matrix;
use Surface\Contracts\Drawing\Commands\Spread;
use Surface\Contracts\Drawing\Commands\Stroke;
use Surface\Contracts\Drawing\Commands\GlyphRun;
use Surface\Contracts\Fonts\SetParagraph;
use Surface\Contracts\Toolkits\UI\TextAlign;
use Surface\Contracts\Drawing\Commands\ColorStop;
use Surface\Contracts\Drawing\Commands\DrawerCall;
use Surface\Contracts\Drawing\Commands\StrokeCap;
use Surface\Contracts\Drawing\Commands\FontSource;
use Surface\Contracts\Drawing\Commands\StrokeJoin;
use Surface\Contracts\Drawing\Commands\ImageFilter;
use Surface\Contracts\Drawing\Commands\ImagePattern;
use Surface\Contracts\Drawing\Commands\LinearGradient;
use Surface\Contracts\Drawing\Commands\RadialGradient;
use Surface\Contracts\Drawing\Commands\RecordedCommands;

/**
 * Packs a CommandBuffer for a thread or a worker process. Each table object and nested buffer is sent
 * once and named by an id after that.
 *
 * The sender holds its objects weakly. Each pack() names the ids whose objects the caller has dropped
 * since the last one, and the receiver forgets them, so the painting side holds only what can still
 * be sent again.
 *
 * Images and glyph runs carry addresses. A thread shares the sender's address space, so they cross
 * as addresses. A worker process does not: each one is copied once, in C, into shared memory that
 * lives as long as the sender's object.
 */
class CommandBufferPacker
{
    /** @var WeakMap<object, int> */
    private WeakMap $sent;

    /** @var array<int, true> every id handed out whose object was alive at the last pack() */
    private array $handed_out = [];

    /** @var WeakMap<object, SharedPixelBuffer> the shared copy of each image and glyph run sent */
    private WeakMap $shared;

    private int $next_id = 1;

    /** @var array<int, object> */
    private array $received = [];

    /**
     * @param bool $shares_memory whether the receiver runs in this process's address space
     */
    public function __construct(
        private readonly bool $shares_memory = true,
    ) {
        $this->sent = new WeakMap();
        $this->shared = new WeakMap();
    }

    /**
     * Packs a finished CommandBuffer into a plain scalar/array payload plus any new object
     * definitions not yet sent to the receiving worker.
     *
     * @return array{buffer_id: int, defs: array<int, array<string, mixed>>, forget: list<int>}
     */
    public function pack(CommandBuffer $buffer): array
    {
        $live = [];

        foreach ($this->sent as $id) {
            $live[$id] = true;
        }

        $forget = array_keys(array_diff_key($this->handed_out, $live));
        $this->handed_out = $live;

        $defs = [];
        $id = $this->packObject($buffer, $defs);

        return [
            'buffer_id' => $id,
            'defs' => $defs,
            'forget' => $forget,
        ];
    }

    /**
     * Applies any new object definitions on the receiving worker and returns the cached
     * CommandBuffer instance for the given buffer ID.
     *
     * @param array{buffer_id: int, defs: array<int, array<string, mixed>>, forget?: list<int>} $payload
     */
    public function unpack(array $payload): CommandBuffer
    {
        foreach ($payload['forget'] ?? [] as $id) {
            unset($this->received[$id]);
        }

        foreach ($payload['defs'] as $id => $def) {
            if (!isset($this->received[$id])) {
                $this->received[$id] = $this->instantiate($def);
            }
        }

        /** @var CommandBuffer $buffer */
        $buffer = $this->received[$payload['buffer_id']];

        return $buffer;
    }

    /**
     * How many objects the receiving side holds.
     */
    public function receivedCount(): int
    {
        return count($this->received);
    }

    /**
     * Forgets everything on both sides, so every object is defined again on the next pack().
     */
    public function reset(): void
    {
        $this->sent = new WeakMap();
        $this->shared = new WeakMap();
        $this->handed_out = [];
        $this->received = [];
        $this->next_id = 1;
    }

    /**
     * @param array<int, array<string, mixed>> $defs
     */
    private function packObject(object $object, array &$defs): int
    {
        if (isset($this->sent[$object])) {
            return $this->sent[$object];
        }

        $id = $this->next_id++;
        $this->sent[$object] = $id;
        $this->handed_out[$id] = true;

        if ($object instanceof CommandBuffer) {
            $exported = $object->export();
            $table_ids = [];

            foreach ($exported['table'] as $entry) {
                $table_ids[] = $this->packObject($entry, $defs);
            }

            $defs[$id] = [
                'type' => 'buffer',
                'list' => $exported['list'],
                'table_ids' => $table_ids,
                'count' => $object->count(),
                'paints_whole_clip' => $object->paintsWholeClip(),
            ];

            return $id;
        }

        if ($object instanceof Path) {
            $defs[$id] = [
                'type' => 'path',
                'verbs' => $object->verbs,
                'points' => $object->points,
            ];

            return $id;
        }

        if ($object instanceof Stroke) {
            $defs[$id] = [
                'type' => 'stroke',
                'width' => $object->width,
                'cap' => $object->cap->value,
                'join' => $object->join->value,
                'miter_limit' => $object->miter_limit,
                'dashes' => $object->dashes,
                'dash_offset' => $object->dash_offset,
            ];

            return $id;
        }

        if ($object instanceof LinearGradient) {
            $defs[$id] = [
                'type' => 'linear_gradient',
                'x0' => $object->x0,
                'y0' => $object->y0,
                'x1' => $object->x1,
                'y1' => $object->y1,
                'spread' => $object->spread->value,
                'stops' => array_map(fn(ColorStop $s) => [$s->offset, $s->color], $object->stops),
            ];

            return $id;
        }

        if ($object instanceof RadialGradient) {
            $defs[$id] = [
                'type' => 'radial_gradient',
                'cx' => $object->cx,
                'cy' => $object->cy,
                'radius' => $object->radius,
                'fx' => $object->fx,
                'fy' => $object->fy,
                'focal_radius' => $object->focal_radius,
                'spread' => $object->spread->value,
                'stops' => array_map(fn(ColorStop $s) => [$s->offset, $s->color], $object->stops),
            ];

            return $id;
        }

        if ($object instanceof ImagePattern) {
            $image_id = $this->packObject($object->image, $defs);
            $m = $object->matrix;

            $defs[$id] = [
                'type' => 'image_pattern',
                'image_id' => $image_id,
                'matrix' => [$m->xx, $m->yx, $m->xy, $m->yy, $m->x0, $m->y0],
                'spread' => $object->spread->value,
                'filter' => $object->filter->value,
            ];

            return $id;
        }

        if ($object instanceof Image) {
            $mem = $object->memory();
            $defs[$id] = [
                'type' => 'image',
                'width' => $object->width(),
                'height' => $object->height(),
                'format' => $object->format()->name,
                'address' => $mem->address,
                'pitch' => $mem->pitch,
                'shared' => $this->shares_memory ? null : $this->shareImage($object),
            ];

            return $id;
        }

        if ($object instanceof GlyphRun) {
            $outline = $object->outline();
            $outline_id = is_null($outline) ? null : $this->packObject($outline, $defs);
            $font = $object->font();
            $defs[$id] = [
                'type' => 'glyph_run',
                'outline_id' => $outline_id,
                'size' => $object->size(),
                'count' => $object->count(),
                'glyphs' => $object->glyphs(),
                'positions' => $object->positions(),
                'font' => [$font->file, $font->face_index, $font->variations, $font->instance],
                'library' => $object->library(),
                'placement' => $object->placement(),
                'glyph_stride' => $object->glyphStride(),
                'position_stride' => $object->positionStride(),
                'text' => $object->text(),
                'paragraph' => $object instanceof SetParagraph
                    ? [$object->width(), $object->align()->value, $object->height(), $object->lines(), $object->ascent()]
                    : null,
                'shared' => $this->shares_memory ? null : $this->shareGlyphRun($object),
            ];

            return $id;
        }

        if ($object instanceof DrawerCall) {
            $defs[$id] = ['type' => 'drawer_call', 'drawer' => $object->drawer, 'values' => $object->values];

            return $id;
        }

        $defs[$id] = ['type' => 'raw', 'value' => $object];

        return $id;
    }

    /**
     * @param array<string, mixed> $def
     */
    private function instantiate(array $def): object
    {
        return match ($def['type']) {
            'buffer' => CommandBuffer::fromExport(
                $def['list'],
                array_map(fn(int $tid) => $this->received[$tid], $def['table_ids']),
                $def['count'],
                $def['paints_whole_clip'],
            ),
            'path' => new Path($def['verbs'], $def['points']),
            'stroke' => new Stroke(
                $def['width'],
                StrokeCap::from($def['cap']),
                StrokeJoin::from($def['join']),
                $def['miter_limit'],
                $def['dashes'],
                $def['dash_offset'],
            ),
            'linear_gradient' => new LinearGradient(
                $def['x0'],
                $def['y0'],
                $def['x1'],
                $def['y1'],
                array_map(fn(array $s) => new ColorStop($s[0], $s[1]), $def['stops']),
                Spread::from($def['spread']),
            ),
            'radial_gradient' => new RadialGradient(
                $def['cx'],
                $def['cy'],
                $def['radius'],
                $def['fx'],
                $def['fy'],
                $def['focal_radius'],
                array_map(fn(array $s) => new ColorStop($s[0], $s[1]), $def['stops']),
                Spread::from($def['spread']),
            ),
            'image_pattern' => new ImagePattern(
                $this->received[$def['image_id']],
                new Matrix(...$def['matrix']),
                Spread::from($def['spread']),
                ImageFilter::from($def['filter']),
            ),
            'image' => $this->instantiateImage($def),
            'drawer_call' => new DrawerCall($def['drawer'], $def['values']),
            'glyph_run' => $this->instantiateGlyphRun($def),
            default => $def['value'],
        };
    }

    /**
     * Copies an image's rows into shared memory once, for as long as the image lives.
     *
     * @return array{name: string, size: int, pitch: int}
     */
    private function shareImage(Image $image): array
    {
        $memory = $image->memory();
        $bytes = $memory->pitch * $image->height();
        $shared = SharedPixelBuffer::allocate($bytes, $memory->pitch);

        if (is_null($shared)) {
            throw new RuntimeException('An image could not be sent to a worker process: shared memory was refused.');
        }

        if ($bytes > 0) {
            memcpy($shared->address, $memory->address, $bytes);
        }

        $this->shared[$image] = $shared;

        return ['name' => $shared->name, 'size' => $shared->size, 'pitch' => $shared->pitch];
    }

    /**
     * Copies a run's glyph ids, then its placements on the next 8-byte boundary, into one shared
     * memory object, for as long as the run lives. Each keeps the stride the library laid it out with.
     *
     * @return array{name: string, size: int, offset: int}|null null when the run carries no ids
     */
    private function shareGlyphRun(GlyphRun $run): ?array
    {
        $count = $run->count();

        if ($count < 1 || $run->glyphs() === 0) {
            return null;
        }

        $id_bytes = $count * $run->glyphStride();
        $placement_bytes = $count * $run->positionStride();
        $offset = ($id_bytes + 7) & ~7;
        $shared = SharedPixelBuffer::allocate($offset + $placement_bytes, 0);

        if (is_null($shared)) {
            throw new RuntimeException('A glyph run could not be sent to a worker process: shared memory was refused.');
        }

        memcpy($shared->address, $run->glyphs(), $id_bytes);

        if ($run->positions() !== 0) {
            memcpy($shared->address + $offset, $run->positions(), $placement_bytes);
        }

        $this->shared[$run] = $shared;

        return ['name' => $shared->name, 'size' => $shared->size, 'offset' => $offset];
    }

    /**
     * @param array<string, mixed> $def
     */
    private function instantiateImage(array $def): RoutedImage
    {
        $format = $this->formatFromName($def['format']);

        if (is_null($def['shared'] ?? null)) {
            return new RoutedImage($def['width'], $def['height'], $format, new PixelMemory($def['address'], $def['pitch']));
        }

        $shared = SharedPixelBuffer::attach($def['shared']['name'], $def['shared']['size'], $def['shared']['pitch']);

        if (is_null($shared)) {
            throw new RuntimeException("An image's shared memory [{$def['shared']['name']}] could not be mapped.");
        }

        return new RoutedImage($def['width'], $def['height'], $format, $shared->memory(), $shared);
    }

    /**
     * @param array<string, mixed> $def
     */
    private function instantiateGlyphRun(array $def): RoutedGlyphRun|RoutedParagraph
    {
        $font = new FontSource($def['font'][0], $def['font'][1], $def['font'][2], $def['font'][3]);
        $outline = is_null($def['outline_id']) ? null : $this->received[$def['outline_id']];
        $glyphs = $def['glyphs'];
        $positions = $def['positions'];
        $shared = null;

        if (!is_null($def['shared'] ?? null)) {
            $shared = SharedPixelBuffer::attach($def['shared']['name'], $def['shared']['size'], 0);

            if (is_null($shared)) {
                throw new RuntimeException("A glyph run's shared memory [{$def['shared']['name']}] could not be mapped.");
            }

            $glyphs = $shared->address;
            $positions = $positions === 0 ? 0 : $shared->address + $def['shared']['offset'];
        }

        $run = new RoutedGlyphRun(
            $outline,
            $def['size'],
            $def['count'],
            $glyphs,
            $positions,
            $font,
            $def['library'],
            $def['placement'],
            $def['glyph_stride'],
            $def['position_stride'],
            $def['text'],
            $shared,
        );
        $paragraph = $def['paragraph'] ?? null;

        return is_null($paragraph)
            ? $run
            : new RoutedParagraph($run, $paragraph[0], TextAlign::from($paragraph[1]), $paragraph[2], $paragraph[3], $paragraph[4]);
    }

    private function formatFromName(string $name): PixelFormat
    {
        foreach (PixelFormat::cases() as $case) {
            if ($case->name === $name) {
                return $case;
            }
        }

        return PixelFormat::ARGB8888;
    }
}
