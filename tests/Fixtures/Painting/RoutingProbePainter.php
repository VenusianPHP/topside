<?php

namespace Venusian\Topside\Tests\Fixtures\Painting;

use RuntimeException;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\Commands\RecordedCommands;

/**
 * The test painter, with one behaviour picked by its name, for routing tests:
 * "throws" throws on every frame, "warns" prints a PHP warning and paints, "slow" takes 300 ms a frame.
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
            usleep(300_000);
        }

        return parent::render($buffer, ...$changed);
    }
}
