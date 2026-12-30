<?php

use Surface\Painting\PaintingServiceProvider;
use Surface\Contracts\Drawing\MemorySpan;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Spread;
use Surface\Contracts\Drawing\Commands\ImageFilter;
use Surface\Contracts\Painting\Shading\DataFormat;
use Surface\Contracts\Painting\Shading\TextureBinding;
use Venusian\Topside\Tests\Fixtures\Painting\Shading\TestShaderSets;
use Venusian\Topside\Tests\Fixtures\Painting\Shading\TestShaderPainter;
use Venusian\Topside\Tests\Fixtures\Painting\Shading\TestShaderPaintingBridge;

/*
 * Whole numbers a shader reads by element. The painter calls no graphics language: each test reads
 * what the package's hooks were handed, and what was refused.
 */

function dataPainter(int $side = 64): TestShaderPainter
{
    (new PaintingServiceProvider(test()->app))->register();
    $bridge = new TestShaderPaintingBridge(test()->app);
    $bridge->bringOnline();

    /** @var TestShaderPainter $painter */
    $painter = $bridge->painter('shaded');
    $painter->data_side = $side;
    $painter->writes_buffers = true;
    $painter->load(TestShaderSets::everyRole());
    $painter->prepare(new SurfaceGeometry(100, 80));
    $painter->calls = [];

    return $painter;
}

it('hands its package the bytes, their format and their size, from a string or by address', function () {
    $painter = dataPainter();
    $table = $painter->data("\1\2\3\4\5\6", DataFormat::UBYTE, 3, 2);
    $colors = $painter->data(new MemorySpan(4096, 16), DataFormat::UBYTE_4, 2, 2);
    $heights = $painter->data(pack('v3', 1, 2, 3), DataFormat::SHORT, 3, 1);
    $made = $painter->hooks('makeData');

    expect([$table->format(), $table->width(), $table->height()])->toBe([DataFormat::UBYTE, 3, 2])
        ->and([$made[0]['bytes'], $made[0]['format'], $made[0]['width'], $made[0]['height']])->toBe(["\1\2\3\4\5\6", DataFormat::UBYTE, 3, 2])
        ->and($made[1]['bytes']->address)->toBe(4096)
        ->and($colors->format())->toBe(DataFormat::UBYTE_4)
        ->and($heights->width())->toBe(3);
});

it('binds data to be fetched by element, whatever filter and spread it is given with', function () {
    $painter = dataPainter();
    $data = $painter->data("\1\2", DataFormat::UBYTE, 2, 1);
    $painter->begin();

    expect($painter->draw('glow', null, 4, textures: [1 => $data, 2 => new TextureBinding($data, ImageFilter::BILINEAR, Spread::REPEAT)]))->toBeTrue();

    $painter->end();
    $textures = $painter->draws()[0]->textures;

    expect($textures)->toBe([
        1 => [$data->native, ImageFilter::NEAREST, Spread::PAD],
        2 => [$data->native, ImageFilter::NEAREST, Spread::PAD],
    ]);
});

it('writes over whole rows in place, in a frame and between frames', function () {
    $painter = dataPainter();
    $data = $painter->data("\1\2\3\4\5\6", DataFormat::UBYTE, 2, 3);

    expect($painter->update($data, "\7\10\11\12", 1))->toBeTrue();

    $painter->begin();
    $painter->draw('glow', null, 4, textures: [1 => $data]);

    expect($painter->update($data, new MemorySpan(4096, 2)))->toBeTrue()
        ->and($painter->draw('glow', null, 4, textures: [1 => $data]))->toBeTrue();

    $painter->end();
    $written = $painter->hooks('writeData');
    $order = array_values(array_intersect(array_column($painter->calls, 'hook'), ['drawMesh', 'endPass', 'writeData']));

    expect([$written[0]['native'], $written[0]['bytes'], $written[0]['width'], $written[0]['row'], $written[0]['rows']])->toBe([$data->native, "\7\10\11\12", 2, 1, 2])
        ->and([$written[1]['row'], $written[1]['rows']])->toBe([0, 1])
        // The pass that is open is ended before the write, and the next draw opens it again.
        ->and(array_slice($order, 0, 5))->toBe(['writeData', 'drawMesh', 'endPass', 'writeData', 'drawMesh']);
});

it('refuses data it cannot hold, each reason said once', function (Closure $ask, string $why) {
    $painter = dataPainter();

    expect($ask($painter))->toBeNull()
        ->and($ask($painter))->toBeNull()
        ->and($painter->hooks('makeData'))->toBeEmpty()
        ->and(array_filter(test()->app['log']->warnings, fn (array $line) => str_contains($line['message'], $why)))->toHaveCount(1);
})->with([
    'no width' => [fn ($painter) => $painter->data('', DataFormat::UBYTE, 0, 1), 'at least one element a side, not 0 x 1'],
    'past the side' => [fn ($painter) => $painter->data(str_repeat("\0", 65), DataFormat::UBYTE, 65, 1), 'at most 64 elements a side, not 65 x 1'],
    'a last row not filled' => [fn ($painter) => $painter->data("\0\0\0", DataFormat::UBYTE, 2, 2), 'its 3 bytes are not 2 whole rows of 2'],
    'rows left over' => [fn ($painter) => $painter->data("\0\0\0\0\0\0", DataFormat::SHORT, 1, 2), 'its 6 bytes are not 2 whole rows of 2'],
    'a span that starts nowhere' => [fn ($painter) => $painter->data(new MemorySpan(0, 4), DataFormat::UBYTE_4, 1, 1), 'its span starts nowhere'],
]);

it('refuses to write what is not whole rows, what runs past the end, and data of another painter', function () {
    $painter = dataPainter();
    $data = $painter->data("\1\2\3\4", DataFormat::UBYTE, 2, 2);
    $foreign = dataPainter()->data("\1\2", DataFormat::UBYTE, 2, 1);

    expect($painter->update($data, "\1\2\3"))->toBeFalse()
        ->and($painter->update($data, "\1\2\3\4", 1))->toBeFalse()
        ->and($painter->update($data, "\1\2", -1))->toBeFalse()
        ->and($painter->update($foreign, "\1\2"))->toBeFalse()
        ->and($painter->hooks('writeData'))->toBeEmpty();

    $painter->begin();

    expect($painter->draw('glow', null, 4, textures: [1 => $foreign]))->toBeFalse();
    $painter->end();
});

it('refuses all data for a package that has not written the hooks', function () {
    $painter = dataPainter(0);

    expect($painter->data("\1", DataFormat::UBYTE, 1, 1))->toBeNull()
        ->and(test()->app['log']->logged('its library reads no data'))->toBeTrue();
});

it('keeps data through a second prepare, frees what nothing holds, and the rest at release', function () {
    $painter = dataPainter();
    $kept = $painter->data("\1", DataFormat::UBYTE, 1, 1);
    $dropped = $painter->data("\2", DataFormat::UBYTE, 1, 1);
    $native = $dropped->native;
    unset($dropped);
    $painter->prepare(new SurfaceGeometry(40, 30));
    $painter->begin();

    expect($painter->hooks('freeData'))->toHaveCount(1)
        ->and($painter->hooks('freeData')[0]['native'])->toBe($native)
        ->and($painter->draw('glow', null, 4, textures: [1 => $kept]))->toBeTrue();

    $painter->end();
    $painter->release();

    expect(array_column($painter->hooks('freeData'), 'native'))->toBe([$native, $kept->native]);
});
