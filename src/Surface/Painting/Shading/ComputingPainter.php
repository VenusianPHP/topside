<?php

namespace Surface\Painting\Shading;

use WeakReference;
use Voyager\Contracts\IOPools\Promise;
use Surface\Contracts\Drawing\MemorySpan;
use Surface\Contracts\Painting\PaintingStatus;
use Surface\Contracts\Painting\Shading\Buffer;
use Surface\Contracts\Painting\Shading\Computes;
use Surface\Contracts\Painting\Shading\BufferUse;
use Surface\Contracts\Painting\Shading\BufferBinding;

/**
 * A shader painter whose library also runs shaders for their numbers. A package extends this in place
 * of ShaderPainter once it writes the hooks at the end; one that does not is no Computes, and paints
 * as it always did.
 */
abstract class ComputingPainter extends ShaderPainter implements Computes
{
    /** @var array<int, array{buffer: WeakReference<ShaderBuffer>, native: mixed, lent: mixed}> by the buffer's object id; what startRead() answered for the read whose memory is lent */
    private array $buffers = [];

    /** @var list<array{promise: ReadBack, read: mixed, buffer: ShaderBuffer}> what the library was asked to copy out and has not said is done, in order */
    private array $reads = [];

    /** @var array<string, bool> the refusals logged already */
    private array $logged_computes = [];

    public function buffer(int $bytes, string|MemorySpan|null $from = null): ?Buffer
    {
        $most = $this->computeLimits()['bytes'];
        $refusal = match (true) {
            $this->status() === PaintingStatus::UNPREPARED => 'it is not prepared',
            $bytes < 1 => "a buffer is at least one byte, not {$bytes}",
            ($most > 0) && ($bytes > $most) => "its library holds at most {$most} bytes in one buffer, not {$bytes}",
            is_null($from) => null,
            self::lengthOf($from) !== $bytes => 'it was given '.self::lengthOf($from)." bytes for a buffer of {$bytes}",
            ($from instanceof MemorySpan) && ($from->address === 0) => 'its span starts nowhere',
            default => null,
        };

        if (is_null($refusal)) {
            $this->sweepBuffers();
            $native = $this->makeComputeBuffer($bytes, $from);
            $refusal = is_null($native) ? 'its library could not make it' : null;
        }

        if (!is_null($refusal)) {
            $this->refuseCompute("made no buffer: {$refusal}");

            return null;
        }

        $buffer = new ShaderBuffer($native, $bytes);
        $this->buffers[spl_object_id($buffer)] = ['buffer' => WeakReference::create($buffer), 'native' => $native, 'lent' => null];

        return $buffer;
    }

    public function write(Buffer $buffer, string|MemorySpan $from, int $first = 0): bool
    {
        $length = self::lengthOf($from);
        $refusal = match (true) {
            is_null($this->nativeBuffer($buffer)) => 'it is not a buffer it made',
            ($length < 1) || (($length % 4) !== 0) || (($first % 4) !== 0) => "{$length} bytes from byte {$first} are not whole 32-bit words",
            ($first < 0) || (($first + $length) > $buffer->bytes()) => "bytes {$first} to ".($first + $length)." run past the {$buffer->bytes()} it holds",
            ($from instanceof MemorySpan) && ($from->address === 0) => 'its span starts nowhere',
            default => null,
        };

        if (is_null($refusal)) {
            $this->betweenPasses();
            $refusal = $this->writeComputeBuffer($buffer->native, $from, $first) ? null : 'its library could not write it';
        }

        if (!is_null($refusal)) {
            $this->refuseCompute("did not write a buffer: {$refusal}");
        }

        return is_null($refusal);
    }

    public function compute(
        string $shader,
        int $x,
        int $y = 1,
        int $z = 1,
        string $values = '',
        array $buffers = [],
        array $textures = [],
    ): bool {
        $program = $this->computeProgram($shader);
        $most = $this->computeLimits()['groups'];
        $refusal = match (true) {
            $this->status() === PaintingStatus::UNPREPARED => 'it is not prepared',
            is_null($program) => 'no set it holds has a loaded shader of that name with a compute stage',
            min($x, $y, $z) < 1 => "it was asked for {$x} by {$y} by {$z} groups, and each is at least one",
            array_any([$x, $y, $z], fn (int $count, int $axis) => ($most[$axis] > 0) && ($count > $most[$axis])) => "{$x} by {$y} by {$z} groups are more than the ".implode(' by ', $most).' its library runs',
            default => null,
        };
        $bound = [];

        foreach ($buffers as $binding => $given) {
            $use = ($given instanceof BufferBinding) ? $given->use : BufferUse::WRITE;
            $native = $this->nativeBuffer(($given instanceof BufferBinding) ? $given->buffer : $given);
            $refusal ??= match (true) {
                $binding < 1 => "a buffer was given at binding {$binding}, and binding 0 is the shader's block of values",
                isset($textures[$binding]) => "binding {$binding} was given both a buffer and a texture",
                is_null($native) => "the buffer at binding {$binding} is not one it made",
                default => null,
            };
            $bound[$binding] = [$native, $use];
        }

        [$read, $also] = $this->resolveBindings($textures, $refusal);

        if (is_null($refusal) && !empty($also)) {
            $refusal = 'a buffer was given among its textures';
        }

        if (is_null($refusal)) {
            $this->betweenPasses();
            $refusal = $this->runCompute(new ShaderCompute($program, [$x, $y, $z], $values, $bound, $read)) ? null : 'its library could not run it';
        }

        if (!is_null($refusal)) {
            $this->refuseCompute("did not compute with shader [{$shader}]: {$refusal}");
        }

        return is_null($refusal);
    }

    public function reading(Buffer $buffer): Promise
    {
        $native = $this->nativeBuffer($buffer);
        $refusal = match (true) {
            $this->status() === PaintingStatus::PAINTING => 'a frame is in progress',
            is_null($native) => 'it is not a buffer it made',
            default => null,
        };
        $read = null;

        if (is_null($refusal)) {
            // What was lent for the read before this one is the painter's again.
            $id = spl_object_id($buffer);
            $lent = $this->buffers[$id]['lent'];
            $this->buffers[$id]['lent'] = null;
            $read = $this->startRead($native, $buffer->bytes(), $lent);
            $refusal = is_null($read) ? 'its library could not copy it out' : null;
        }

        if (!is_null($refusal)) {
            $this->refuseCompute("did not read a buffer back: {$refusal}");

            return ReadBack::of(null);
        }

        $promise = new ReadBack($this->settleReads(...));
        $this->reads[] = ['promise' => $promise, 'read' => $read, 'buffer' => $buffer];

        return $promise;
    }

    /**
     * A read that is under way is waited for: the library is still writing for it.
     */
    public function release(): static
    {
        $this->settleReads(true);

        foreach ($this->buffers as $kept) {
            $this->letGo($kept);
        }

        $this->buffers = [];

        return parent::release();
    }

    protected function nativeBuffer(Buffer $buffer): mixed
    {
        return (($buffer instanceof ShaderBuffer) && isset($this->buffers[spl_object_id($buffer)])) ? $buffer->native : null;
    }

    protected function swept(): void
    {
        $this->sweepBuffers();
    }

    /**
     * What the library reports: the most bytes in one buffer, and the most groups along x, y and z.
     * A number it does not report is 0, and is asked of nobody.
     *
     * @return array{bytes: int, groups: array{0: int, 1: int, 2: int}}
     */
    abstract protected function computeLimits(): array;

    /**
     * A buffer a shader of any stage reads and a compute stage writes. The library copies a span from
     * its address. Null when it could not.
     */
    abstract protected function makeComputeBuffer(int $bytes, string|MemorySpan|null $from): mixed;

    abstract protected function freeComputeBuffer(mixed $native): void;

    /**
     * Writes over whole 32-bit words from byte $first on, in order with the draws and computes before
     * and after it. No pass is open.
     */
    abstract protected function writeComputeBuffer(mixed $native, string|MemorySpan $from, int $first): bool;

    /**
     * Runs the shader, in order with the draws and computes before and after it. No pass is open.
     */
    abstract protected function runCompute(ShaderCompute $compute): bool;

    /**
     * Has the library run everything asked before this and then copy the buffer to memory PHP can be
     * given the address of, waiting for none of it. $lent is what this answered for a read of the same
     * buffer that is over with: its memory is used again, or let go. What it answers is handed to
     * endRead() and freeRead(); null when the library refused. No frame is in progress.
     */
    abstract protected function startRead(mixed $native, int $bytes, mixed $lent): mixed;

    /**
     * Where the bytes are, once they are there; false when the library failed, with what it said
     * logged by the package; and null while it is still at work, which it never is with $waits.
     */
    abstract protected function endRead(mixed $read, bool $waits): MemorySpan|false|null;

    /**
     * Lets the memory of a read that is over with go.
     */
    abstract protected function freeRead(mixed $read): void;

    /**
     * Settles each read that is done, in the order they were asked for.
     */
    private function settleReads(bool $waits): void
    {
        while (!empty($this->reads)) {
            $ended = $this->endRead($this->reads[0]['read'], $waits);

            if (is_null($ended)) {
                return;
            }

            ['promise' => $promise, 'read' => $read, 'buffer' => $buffer] = array_shift($this->reads);
            $kept = &$this->buffers[spl_object_id($buffer)];

            // Two reads of one buffer were under way: what the first was lent goes as the second is.
            if (!is_null($kept['lent'])) {
                $this->freeRead($kept['lent']);
            }

            $kept['lent'] = $read;
            unset($kept);
            $promise->resolve(($ended === false) ? null : $ended);
        }
    }

    private function sweepBuffers(): void
    {
        foreach ($this->buffers as $id => $kept) {
            if (is_null($kept['buffer']->get())) {
                $this->letGo($kept);
                unset($this->buffers[$id]);
            }
        }
    }

    /**
     * @param array{buffer: WeakReference<ShaderBuffer>, native: mixed, lent: mixed} $kept
     */
    private function letGo(array $kept): void
    {
        if (!is_null($kept['lent'])) {
            $this->freeRead($kept['lent']);
        }

        $this->freeComputeBuffer($kept['native']);
    }

    private function refuseCompute(string $what): void
    {
        if (!isset($this->logged_computes[$what])) {
            $this->logged_computes[$what] = true;
            $this->bridge->logFailure("Painter [{$this->name}] {$what}.");
        }
    }
}
