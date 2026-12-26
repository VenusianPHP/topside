<?php

use Surface\Drawing\CommandDump;
use Surface\Drawing\PathBuilder;
use Surface\Drawing\CommandBuffer;
use Surface\Contracts\Drawing\Commands\Matrix;
use Surface\Contracts\Drawing\Commands\FillRule;
use Venusian\Topside\Tests\Fixtures\Drawing\CommandBufferFixtures;

it('matches the design document dump format and indentation', function() {
    $path = (new PathBuilder())->rect(0.0, 0.0, 10.0, 10.0)->path();

    $buffer = new CommandBuffer();
    $buffer->paint(0xFF << 24 | 0xFFFFFF);
    $buffer->save();
    $buffer->transform(new Matrix(1.0, 0.0, 0.0, 1.0, 160.0, 35.0));
    $buffer->clipPath($path, FillRule::NON_ZERO);
    $buffer->fillRect(-20.0, -20.0, 40.0, 20.0, 0xFF << 24 | 0x008080);
    $buffer->restore();
    $buffer->finish();

    $dump = new CommandDump();
    $buffer->play($dump);

    $expected = implode("\n", [
        'paint #FFFFFFFF',
        'save',
        '  transform 1 0 0 1 160 35',
        '  clip-path path:0 non-zero',
        '  fill-rect -20 -20 40 20 #FF008080',
        'restore',
    ]);

    expect($dump->text())->toBe($expected)
        ->and((string) $dump)->toBe($expected);
});

it('dumps a buffer holding every command and gives equal text from equal buffers', function() {
    $first = new CommandBuffer();
    CommandBufferFixtures::recordEveryCommand($first);
    $first->finish();

    $second = new CommandBuffer();
    CommandBufferFixtures::recordEveryCommand($second);
    $second->finish();

    $dump_first = new CommandDump();
    $first->play($dump_first);

    $dump_second = new CommandDump();
    $second->play($dump_second);

    expect($dump_first->lines())->toHaveCount(15)
        ->and($dump_first->text())->toBe($dump_second->text())
        ->and($dump_first->lines())->toBe([
            'paint #FFFFFFFF',
            'save',
            '  transform 1 0 0 1 10 20',
            '  clip-rect 0 0 200 100',
            '  clip-path path:0 even-odd',
            '  fill-rect 5 6 30 40 linear-gradient:0 multiply',
            '  fill path:0 even-odd radial-gradient:0 screen',
            '  stroke path:0 stroke:0 image-pattern:0 overlay',
            '  glyphs run:0 12 24 #FF334455 darken',
            '  draw-image image:0 0 0 32 16 -> 10 10 64 32 0.75 nearest lighten',
            '  mask image:1 3 4 #FF00FF00 add',
            '  begin-layer 0.5 difference',
            '    draw-buffer buffer:0',
            '  end-layer',
            'restore',
        ]);
});
