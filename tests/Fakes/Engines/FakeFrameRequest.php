<?php

namespace Venusian\Topside\Tests\Fakes\Engines;

use Surface\Engines\FrameRequest;

/**
 * FrameRequest under a class of its own, so a test can see which class reaches the driver.
 */
readonly class FakeFrameRequest extends FrameRequest
{
}
