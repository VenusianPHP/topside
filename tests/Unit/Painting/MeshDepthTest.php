<?php

use Surface\Painting\PaintingServiceProvider;
use Surface\Painting\Testing\MemoryImage;
use Surface\Contracts\Drawing\MemorySpan;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Spread;
use Surface\Contracts\Drawing\Commands\ImageFilter;
use Surface\Contracts\Painting\Shading\Winding;
use Surface\Contracts\Painting\Shading\CullMode;
use Surface\Contracts\Painting\Shading\ClipSpace;
use Surface\Contracts\Painting\Shading\DrawState;
use Surface\Contracts\Painting\Shading\VertexStep;
use Surface\Contracts\Painting\Shading\IndexFormat;
use Surface\Contracts\Painting\Shading\DepthCompare;
use Surface\Contracts\Painting\Shading\VertexFormat;
use Surface\Contracts\Painting\Shading\VertexLayout;
use Surface\Contracts\Painting\Shading\TextureBinding;
use Surface\Contracts\Painting\Shading\VertexAttribute;
use Venusian\Topside\Tests\Fixtures\Painting\Shading\TestShaderSets;
use Venusian\Topside\Tests\Fixtures\Painting\Shading\TestShaderPainter;
use Venusian\Topside\Tests\Fixtures\Painting\Shading\TestShaderPaintingBridge;

/*
 * A draw's depth, facing and indices, mesh data handed by address, and a mesh written over in place.
 * The painter calls no graphics language: each test reads what the package's hooks were handed, and
 * what was refused. As made, the test painter is a package from before any of this, whose library
 * can do none of it; a test switches on what it is about.
 */

/**
 * A shader painter prepared offscreen, 100 by 80, holding a shader for every role and one with no
 * role named 'glow'.
 */
function depthPainter(bool $depth_asked = false): TestShaderPainter
{
    test()->app['config']['painting.depth'] = $depth_asked;
    (new PaintingServiceProvider(test()->app))->register();
    $bridge = new TestShaderPaintingBridge(test()->app);
    $bridge->bringOnline();

    /** @var TestShaderPainter $painter */
    $painter = $bridge->painter('shaded');
    $painter->load(TestShaderSets::everyRole());
    $painter->prepare(new SurfaceGeometry(100, 80));
    $painter->calls = [];

    return $painter;
}

/**
 * Records of 12 bytes that step by vertex: a position of three floats.
 */
function vertexLayout(): VertexLayout
{
    return new VertexLayout(12, VertexStep::VERTEX, new VertexAttribute(0, VertexFormat::FLOAT_3, 0));
}

it('draws as it always did when a draw is given no state, no indices and its textures bare', function () {
    $painter = depthPainter();
    $image = new MemoryImage(4, 4, PixelFormat::ARGB8888, new PixelMemory(0x9000, 16));

    $painter->begin();
    expect($painter->draw('glow', null, 4, 1, 'values', [1 => $image]))->toBeTrue();
    $painter->end();

    [$draw] = $painter->draws();

    expect($draw->depth)->toBe(DepthCompare::ALWAYS)
        ->and($draw->writes_depth)->toBeFalse()
        ->and($draw->cull)->toBe(CullMode::NONE)
        ->and($draw->front)->toBe(Winding::COUNTER_CLOCKWISE)
        ->and($draw->indices)->toBeNull()
        ->and($draw->index_format)->toBeNull()
        ->and($draw->first)->toBe(0)
        ->and($draw->textures[1][1])->toBe(ImageFilter::BILINEAR)
        ->and($draw->textures[1][2])->toBe(Spread::PAD);
});

it('refuses a draw that asks for depth or culling of a package that reads no state, and logs it once', function () {
    $painter = depthPainter(true);

    $painter->begin();
    expect($painter->draw('glow', null, 4, state: new DrawState(DepthCompare::LESS, true)))->toBeFalse()
        ->and($painter->draw('glow', null, 4, state: new DrawState(cull: CullMode::BACK)))->toBeFalse()
        ->and($painter->draw('glow', null, 4, state: new DrawState()))->toBeTrue();
    $painter->end();

    expect($painter->draws())->toHaveCount(1)
        ->and(test()->app->make('log')->logged('its library reads no depth or facing from a draw'))->toBeTrue();
});

it('refuses a draw that uses depth while the application has not asked for it, and still culls', function () {
    $painter = depthPainter(false);
    $painter->takes_state = true;

    $painter->begin();
    expect($painter->draw('glow', null, 4, state: new DrawState(DepthCompare::LESS)))->toBeFalse()
        ->and($painter->draw('glow', null, 4, state: new DrawState(writes_depth: true)))->toBeFalse()
        ->and($painter->draw('glow', null, 4, state: new DrawState(cull: CullMode::BACK, front: Winding::CLOCKWISE)))->toBeTrue();
    $painter->end();

    [$draw] = $painter->draws();

    expect($painter->draws())->toHaveCount(1)
        ->and($draw->cull)->toBe(CullMode::BACK)
        ->and($draw->front)->toBe(Winding::CLOCKWISE)
        ->and($draw->depth)->toBe(DepthCompare::ALWAYS)
        ->and(test()->app->make('log')->logged('its targets have no depth: config.painting.depth is off'))->toBeTrue();
});

it('hands a draw\'s depth compare, depth write, cull and winding to a package that reads them', function () {
    $painter = depthPainter(true);
    $painter->takes_state = true;

    $painter->begin();
    expect($painter->draw('glow', null, 4, state: new DrawState(DepthCompare::LESS_OR_EQUAL, true, CullMode::FRONT, Winding::CLOCKWISE)))->toBeTrue();
    $painter->end();

    [$draw] = $painter->draws();

    expect($draw->depth)->toBe(DepthCompare::LESS_OR_EQUAL)
        ->and($draw->writes_depth)->toBeTrue()
        ->and($draw->cull)->toBe(CullMode::FRONT)
        ->and($draw->front)->toBe(Winding::CLOCKWISE);
});

it('uploads index data and draws a range of it, each index naming a record of the mesh', function () {
    $painter = depthPainter();
    $painter->makes_indices = true;
    $mesh = $painter->mesh(str_repeat("\0", 48), vertexLayout());

    $indices = $painter->indices(pack('v*', 0, 1, 2, 2, 1, 3), IndexFormat::UINT_16);

    expect($indices->count())->toBe(6)
        ->and($indices->format())->toBe(IndexFormat::UINT_16)
        ->and($painter->hooks('makeIndices')[0]['format'])->toBe(IndexFormat::UINT_16);

    $painter->begin();
    expect($painter->draw('glow', $mesh, 3, indices: $indices, first: 3))->toBeTrue();
    $painter->end();

    [$draw] = $painter->draws();

    expect($draw->indices)->toBe($indices->native)
        ->and($draw->index_format)->toBe(IndexFormat::UINT_16)
        ->and($draw->first)->toBe(3)
        ->and($draw->count)->toBe(3)
        ->and($draw->strip)->toBeFalse()
        ->and($draw->mesh)->toBe($mesh->native);
});

it('refuses index data that is not whole indices, and a library that makes none', function () {
    $painter = depthPainter();
    $log = test()->app->make('log');

    $painter->makes_indices = true;

    expect($painter->indices("\0\0\0", IndexFormat::UINT_16))->toBeNull()
        ->and($painter->indices("\0\0\0\0\0\0", IndexFormat::UINT_32))->toBeNull()
        ->and($painter->indices(new MemorySpan(0, 12), IndexFormat::UINT_32))->toBeNull()
        ->and($log->logged('are not whole indices of 2'))->toBeTrue()
        ->and($log->logged('its span starts nowhere'))->toBeTrue();

    $painter->makes_indices = false;

    expect($painter->indices(pack('v*', 0, 1, 2), IndexFormat::UINT_16))->toBeNull()
        ->and($log->logged('its library made no index data'))->toBeTrue();
});

it('refuses indices with no mesh, with a mesh that steps by instance, past their end, and a first index with none', function () {
    $painter = depthPainter();
    $painter->makes_indices = true;
    $log = test()->app->make('log');
    $by_vertex = $painter->mesh(str_repeat("\0", 48), vertexLayout());
    $by_instance = $painter->mesh(str_repeat("\0", 48), new VertexLayout(12, VertexStep::INSTANCE, new VertexAttribute(0, VertexFormat::FLOAT_3, 0)));
    $indices = $painter->indices(pack('v*', 0, 1, 2, 2, 1, 3), IndexFormat::UINT_16);

    $other = depthPainter();
    $other->makes_indices = true;
    $foreign = $other->indices(pack('v*', 0, 1, 2), IndexFormat::UINT_16);

    $painter->begin();
    expect($painter->draw('glow', null, 3, indices: $indices))->toBeFalse()
        ->and($painter->draw('glow', $by_instance, 3, indices: $indices))->toBeFalse()
        ->and($painter->draw('glow', $by_vertex, 4, indices: $indices, first: 3))->toBeFalse()
        ->and($painter->draw('glow', $by_vertex, 3, first: 1))->toBeFalse()
        ->and($painter->draw('glow', $by_vertex, 3, indices: $foreign))->toBeFalse();
    $painter->end();

    expect($painter->draws())->toBe([])
        ->and($log->logged('indices name the records of a mesh, and it was given none'))->toBeTrue()
        ->and($log->logged('this one steps by instance'))->toBeTrue()
        ->and($log->logged('indices 3 to 7 run past the 6 it was given'))->toBeTrue()
        ->and($log->logged('a first index was given with no indices'))->toBeTrue()
        ->and($log->logged('the indices are not ones it made'))->toBeTrue();
});

it('uploads a mesh from a span of memory, handing the span to the library untouched', function () {
    $painter = depthPainter();
    $painter->uploads_spans = true;
    $span = new MemorySpan(0x9000, 48);

    $mesh = $painter->mesh($span, vertexLayout());

    expect($mesh->count())->toBe(4)
        ->and($painter->hooks('makeMeshFrom')[0]['data'])->toBe($span)
        ->and($painter->hooks('makeMesh'))->toBe([]);
});

it('refuses a span that starts nowhere or is not whole records, and a library that uploads none', function () {
    $painter = depthPainter();
    $log = test()->app->make('log');
    $painter->uploads_spans = true;

    expect($painter->mesh(new MemorySpan(0, 48), vertexLayout()))->toBeNull()
        ->and($painter->mesh(new MemorySpan(0x9000, 40), vertexLayout()))->toBeNull()
        ->and($log->logged('its span starts nowhere'))->toBeTrue()
        ->and($log->logged('its 40 bytes are not whole records of 12'))->toBeTrue();

    $painter->uploads_spans = false;

    expect($painter->mesh(new MemorySpan(0x9000, 48), vertexLayout()))->toBeNull()
        ->and($log->logged('its library could not upload it from memory'))->toBeTrue();
});

it('writes over a mesh\'s records and an index set\'s indices in place, from the record it is told', function () {
    $painter = depthPainter();
    $painter->makes_indices = true;
    $painter->writes_buffers = true;
    $mesh = $painter->mesh(str_repeat("\0", 48), vertexLayout());
    $indices = $painter->indices(pack('v*', 0, 1, 2, 2, 1, 3), IndexFormat::UINT_16);
    $span = new MemorySpan(0x9000, 24);

    expect($painter->update($mesh, $span, 2))->toBeTrue()
        ->and($painter->update($indices, pack('v*', 3, 2), 4))->toBeTrue();

    [$written] = $painter->hooks('writeMesh');
    [$rewritten] = $painter->hooks('writeIndices');

    expect($written['mesh'])->toBe($mesh->native)
        ->and($written['data'])->toBe($span)
        ->and($written['offset'])->toBe(24)
        ->and($rewritten['indices'])->toBe($indices->native)
        ->and($rewritten['offset'])->toBe(8);
});

it('refuses an update that runs past the end, is not whole records, is of something it did not make, or its library cannot write', function () {
    $painter = depthPainter();
    $painter->writes_buffers = true;
    $log = test()->app->make('log');
    $mesh = $painter->mesh(str_repeat("\0", 48), vertexLayout());
    $foreign = depthPainter()->mesh(str_repeat("\0", 48), vertexLayout());

    expect($painter->update($mesh, str_repeat("\0", 24), 3))->toBeFalse()
        ->and($painter->update($mesh, str_repeat("\0", 10)))->toBeFalse()
        ->and($painter->update($mesh, str_repeat("\0", 12), -1))->toBeFalse()
        ->and($painter->update($foreign, str_repeat("\0", 12)))->toBeFalse()
        ->and($painter->hooks('writeMesh'))->toBe([])
        ->and($log->logged('records 3 to 5 run past the 4 it holds'))->toBeTrue()
        ->and($log->logged('its 10 bytes are not whole records of 12'))->toBeTrue()
        ->and($log->logged('the mesh is not one it made'))->toBeTrue();

    $painter->writes_buffers = false;

    expect($painter->update($mesh, str_repeat("\0", 12)))->toBeFalse()
        ->and($log->logged('its library could not write the mesh'))->toBeTrue();
});

it('ends the open pass to write a mesh inside a frame, and the next draw opens it again without clearing', function () {
    $painter = depthPainter();
    $painter->writes_buffers = true;
    $mesh = $painter->mesh(str_repeat("\0", 48), vertexLayout());

    $painter->begin();
    $painter->draw('glow', $mesh, 3);
    $painter->update($mesh, str_repeat("\0", 12), 1);
    $painter->draw('glow', $mesh, 3);
    $painter->end();

    $order = array_values(array_filter(
        array_column($painter->calls, 'hook'),
        fn (string $hook) => in_array($hook, ['beginPass', 'drawMesh', 'endPass', 'writeMesh'], true),
    ));

    expect($order)->toBe(['beginPass', 'drawMesh', 'endPass', 'writeMesh', 'beginPass', 'drawMesh', 'endPass'])
        ->and($painter->hooks('beginPass')[1]['clear'])->toBe([]);
});

it('binds a texture with the filter and the spread it is given', function () {
    $painter = depthPainter();
    $image = new MemoryImage(4, 4, PixelFormat::ARGB8888, new PixelMemory(0x9000, 16));

    $painter->begin();
    expect($painter->draw('glow', null, 4, textures: [2 => new TextureBinding($image, ImageFilter::NEAREST, Spread::REPEAT)]))->toBeTrue();
    $painter->end();

    [$draw] = $painter->draws();

    expect($draw->textures[2][1])->toBe(ImageFilter::NEAREST)
        ->and($draw->textures[2][2])->toBe(Spread::REPEAT);
});

it('tells a caller the space its library clips in', function () {
    $painter = depthPainter();

    expect($painter->clipSpace())->toEqual(new ClipSpace(false, true));

    $painter->y_down = true;
    $painter->depth_from_zero = false;

    expect($painter->clipSpace())->toEqual(new ClipSpace(true, false));
});

it('frees index data when the painter is released, and once nothing holds it', function () {
    $painter = depthPainter();
    $painter->makes_indices = true;
    $kept = $painter->indices(pack('v*', 0, 1, 2), IndexFormat::UINT_16);
    $gone = $painter->indices(pack('v*', 2, 1, 0), IndexFormat::UINT_16);
    $gone_native = $gone->native;
    unset($gone);

    $painter->begin();
    $painter->end();

    expect(array_column($painter->hooks('freeIndices'), 'indices'))->toBe([$gone_native]);

    $painter->release();

    expect(array_column($painter->hooks('freeIndices'), 'indices'))->toBe([$gone_native, $kept->native]);
});
