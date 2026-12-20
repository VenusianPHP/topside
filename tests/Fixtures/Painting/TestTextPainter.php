<?php

namespace Venusian\Topside\Tests\Fixtures\Painting;

/**
 * A painter of a library that sets text: it draws the runs the test text setter sets, as a painting
 * library's painter draws its own.
 */
class TestTextPainter extends TestPainter
{
    protected function glyphLibrary(): ?string
    {
        return 'test';
    }
}
