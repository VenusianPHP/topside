<?php

namespace Venusian\Topside\Tests\Fixtures\Painting;

use RuntimeException;
use Surface\Contracts\Painting\Painter;
use Surface\Contracts\Painting\PaintingDrawer;
use Surface\Contracts\Drawing\Commands\Matrix;

/**
 * A drawer for tests. It keeps a journal of everything asked of it, which it reports when told
 * "journal", so a test reads what happened where the painter runs, on any route.
 *
 * Drawing, it fills one rectangle of its own, and leaves a save and a transform unrestored. Its
 * values pick what else it does: "throw" throws. Told "throw", it throws; told "calls", it answers
 * the names of the operations a test painter has recorded; told anything else, it answers
 * "kept:" and the message's length.
 */
class ProbeDrawer implements PaintingDrawer
{
    /** @var list<string> */
    public array $journal = [];

    public function draw(Painter $painter, string $values): void
    {
        $this->journal[] = 'draw:'.$painter->name.':'.$painter->status()->name.':'.bin2hex($values);

        if ($values === 'throw') {
            throw new RuntimeException('The probe drawer threw.');
        }

        $painter->fillRect(1.0, 2.0, 3.0, 4.0, 0xFF << 24 | 0xABCDEF);
        $painter->save();
        $painter->transform(new Matrix(1.0, 0.0, 0.0, 1.0, 5.0, 5.0));
    }

    public function told(Painter $painter, string $message): string
    {
        if ($message === 'journal') {
            return json_encode($this->journal);
        }

        if ($message === 'calls') {
            return json_encode(array_column($painter->calls ?? [], 'op'));
        }

        $this->journal[] = 'told:'.$painter->name.':'.$painter->status()->name.':'.bin2hex($message);

        if ($message === 'throw') {
            throw new RuntimeException('The probe drawer threw when told.');
        }

        return 'kept:'.strlen($message);
    }

    public function released(Painter $painter): void
    {
        $this->journal[] = 'released:'.$painter->name;
    }
}
