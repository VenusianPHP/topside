<?php

namespace Venusian\Topside\Tests\Fixtures\Painting\Shading;

use Surface\Painting\Shading\ShaderPainter;

/**
 * A shader painter that calls no graphics language: every hook keeps what it was handed, and answers
 * a made-up object or number nothing reads through. A shader whose code names a refused word does not
 * compile.
 *
 * As made it is a package from before a draw's state, indices and spans: it takes no state and its
 * library can do none of them. A test switches on what it is about.
 */
class TestShaderPainter extends ShaderPainter
{
    use KeepsHooks;
}
