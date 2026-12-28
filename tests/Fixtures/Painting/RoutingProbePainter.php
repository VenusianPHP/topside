<?php

namespace Venusian\Topside\Tests\Fixtures\Painting;

use RuntimeException;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\Commands\RecordedCommands;

/**
 * The test painter, with one behaviour picked by its name, for routing tests:
 * "throws" throws on every frame, "warns" prints a PHP warning and paints, "slow" takes its time over a frame
 * and can be held at a gate, "held" is held at a gate before it makes its target.
 * Any other name paints as the test painter does.
 */
class RoutingProbePainter extends TestPainter
{
    public function render(RecordedCommands $buffer, Rect ...$changed): bool
    {
        if ($this->name === 'throws') {
            throw new RuntimeException('The probe painter threw.');
        }

        if ($this->name === 'warns') {
            ini_set('display_errors', 'stdout');
            trigger_error('The probe painter warned.', E_USER_WARNING);
        }

        if ($this->name === 'slow') {
            $this->waitAtTheGate(true);
        }

        return parent::render($buffer, ...$changed);
    }

    /**
     * The held painter waits for its gate to open before it makes a target, so a test reads what
     * the caller's side had done while a prepare was still owed.
     */
    protected function allocateTarget(SurfaceGeometry $geometry, ?PixelMemory $into): ?PixelMemory
    {
        if ($this->name === 'held') {
            $this->waitAtTheGate(false);
        }

        return parent::allocateTarget($geometry, $into);
    }

    /**
     * Waits for the gate to open where one is named, for ten seconds at most so a test that never
     * opens it ends. With no gate, a slow painter sleeps and any other goes straight on. A mark,
     * where one is named, is left once it is through.
     */
    private function waitAtTheGate(bool $sleeps_without_a_gate): void
    {
        $gate = getenv('TOPSIDE_ROUTE_GATE');

        if ($gate === false || $gate === '') {
            if ($sleeps_without_a_gate) {
                usleep(300_000);
            }
        } else {
            for ($waited = 0; $waited < 1000 && !file_exists($gate); $waited++) {
                usleep(10_000);
                clearstatcache(true, $gate);
            }
        }

        $mark = getenv('TOPSIDE_ROUTE_MARK');

        if ($mark !== false && $mark !== '') {
            touch($mark);
        }
    }
}
