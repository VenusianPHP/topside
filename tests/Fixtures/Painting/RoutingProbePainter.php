<?php

namespace Venusian\Topside\Tests\Fixtures\Painting;

use RuntimeException;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\Commands\RecordedCommands;

/**
 * The test painter, with one behaviour picked by its name, for routing tests:
 * "throws" throws on every frame, "warns" prints a PHP warning and paints, "slow" takes its time over a frame
 * and can be held at a gate.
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
            $this->paintSlowly();
        }

        return parent::render($buffer, ...$changed);
    }

    /**
     * Takes its time. With a gate named it waits for the gate to open, for ten seconds at most;
     * with none it sleeps. A mark, where one is named, is left once it is done.
     */
    private function paintSlowly(): void
    {
        $gate = getenv('TOPSIDE_ROUTE_GATE');

        if ($gate === false || $gate === '') {
            usleep(300_000);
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
