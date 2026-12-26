<?php

use Surface\Drawing\PathBuilder;
use Surface\Drawing\CommandBuffer;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\Commands\Matrix;
use Surface\Contracts\Drawing\Commands\Stroke;
use Surface\Contracts\Drawing\Commands\Command;
use Surface\Contracts\Drawing\Commands\FillRule;
use Surface\Contracts\Drawing\Commands\BlendMode;
use Surface\Contracts\Drawing\Commands\ColorStop;
use Surface\Contracts\Drawing\Commands\ImageFilter;
use Surface\Contracts\Drawing\Commands\BufferStatus;
use Surface\Contracts\Drawing\Commands\LinearGradient;
use Surface\Contracts\Drawing\Exceptions\CommandBufferException;
use Venusian\Topside\Tests\Fixtures\Drawing\CommandBufferFixtures;

function readInternalProperty(CommandBuffer $buffer, string $name): mixed
{
    $property = new ReflectionProperty($buffer, $name);

    return $property->getValue($buffer);
}

it('records and plays every command one by one with the exact same objects', function() {
    $path = (new PathBuilder())->moveTo(0.0, 0.0)->lineTo(10.0, 10.0)->path();
    $stroke = new Stroke(2.0);
    $image = CommandBufferFixtures::image();
    $mask = CommandBufferFixtures::image(8, 8, 0x5000);
    $run = CommandBufferFixtures::glyphRun($path);
    $gradient = new LinearGradient(0.0, 0.0, 10.0, 10.0, [new ColorStop(0.0, 0xFF << 24)]);
    $child = new CommandBuffer();
    $child->paint(0xFF << 24);
    $child->finish();

    $cases = [
        [fn(CommandBuffer $b) => $b->paint(0xFF << 24 | 0x123456, BlendMode::MULTIPLY), ['paint', [0xFF << 24 | 0x123456, BlendMode::MULTIPLY]]],
        [fn(CommandBuffer $b) => $b->fillRect(1.0, 2.0, 3.0, 4.0, $gradient, BlendMode::SCREEN), ['fillRect', [1.0, 2.0, 3.0, 4.0, $gradient, BlendMode::SCREEN]]],
        [fn(CommandBuffer $b) => $b->fill($path, 0xFF << 24 | 0xABCDEF, FillRule::EVEN_ODD, BlendMode::OVERLAY), ['fill', [$path, 0xFF << 24 | 0xABCDEF, FillRule::EVEN_ODD, BlendMode::OVERLAY]]],
        [fn(CommandBuffer $b) => $b->stroke($path, $stroke, $gradient, BlendMode::DARKEN), ['stroke', [$path, $stroke, $gradient, BlendMode::DARKEN]]],
        [fn(CommandBuffer $b) => $b->glyphs($run, 5.0, 6.0, 0xFF << 24, BlendMode::LIGHTEN), ['glyphs', [$run, 5.0, 6.0, 0xFF << 24, BlendMode::LIGHTEN]]],
        [fn(CommandBuffer $b) => $b->drawImage($image, new Rect(1.0, 2.0, 3.0, 4.0), new Rect(5.0, 6.0, 7.0, 8.0), 0.5, ImageFilter::NEAREST, BlendMode::COLOR_DODGE), ['drawImage', [$image, new Rect(1.0, 2.0, 3.0, 4.0), new Rect(5.0, 6.0, 7.0, 8.0), 0.5, ImageFilter::NEAREST, BlendMode::COLOR_DODGE]]],
        [fn(CommandBuffer $b) => $b->mask($mask, 7.0, 8.0, $gradient, BlendMode::COLOR_BURN), ['mask', [$mask, 7.0, 8.0, $gradient, BlendMode::COLOR_BURN]]],
        [fn(CommandBuffer $b) => $b->drawBuffer($child), ['drawBuffer', [$child]]],
        [fn(CommandBuffer $b) => $b->transform(new Matrix(2.0, 0.0, 0.0, 3.0, 4.0, 5.0)), ['transform', [new Matrix(2.0, 0.0, 0.0, 3.0, 4.0, 5.0)]]],
        [fn(CommandBuffer $b) => $b->clipRect(1.0, 2.0, 3.0, 4.0), ['clipRect', [1.0, 2.0, 3.0, 4.0]]],
        [fn(CommandBuffer $b) => $b->clipPath($path, FillRule::EVEN_ODD), ['clipPath', [$path, FillRule::EVEN_ODD]]],
    ];

    foreach ($cases as [$record, $expected]) {
        $buffer = new CommandBuffer();
        $record($buffer);
        $buffer->finish();

        $receiver = CommandBufferFixtures::recorder();
        $buffer->play($receiver);

        expect($receiver->calls)->toHaveCount(1)
            ->and($receiver->calls[0][0])->toBe($expected[0])
            ->and($receiver->calls[0][1])->toEqual($expected[1]);

        foreach ($expected[1] as $index => $arg) {
            if (is_object($arg) && !($arg instanceof Rect) && !($arg instanceof Matrix)) {
                expect($receiver->calls[0][1][$index])->toBe($arg);
            }
        }
    }

    $scoped = new CommandBuffer();
    $scoped->save();
    $scoped->beginLayer(0.4, BlendMode::HARD_LIGHT);
    $scoped->endLayer();
    $scoped->restore();
    $scoped->finish();

    $receiver = CommandBufferFixtures::recorder();
    $scoped->play($receiver);

    expect($receiver->calls)->toEqual([
        ['save', []],
        ['beginLayer', [0.4, BlendMode::HARD_LIGHT]],
        ['endLayer', []],
        ['restore', []],
    ]);
});

it('replays a buffer holding every command onto a second buffer and gives an equal buffer', function() {
    $first = new CommandBuffer();
    CommandBufferFixtures::recordEveryCommand($first);
    $first->finish();

    $second = new CommandBuffer();
    $first->play($second);
    $second->finish();

    expect($first->status())->toBe(BufferStatus::FINISHED)
        ->and($second->status())->toBe(BufferStatus::FINISHED)
        ->and($second->count())->toBe($first->count())
        ->and($first->equals($second))->toBeTrue()
        ->and($second->equals($first))->toBeTrue();
});

it('writes the exact number of list elements specified for every command', function() {
    $path = (new PathBuilder())->rect(0.0, 0.0, 10.0, 10.0)->path();
    $stroke = new Stroke(1.0);
    $image = CommandBufferFixtures::image();
    $run = CommandBufferFixtures::glyphRun($path);
    $child = (new CommandBuffer())->finish();

    $expected_elements = [
        'FILL_RECT' => [fn(CommandBuffer $b) => $b->fillRect(0.0, 0.0, 10.0, 10.0, 0xFF << 24), 7],
        'GLYPHS' => [fn(CommandBuffer $b) => $b->glyphs($run, 0.0, 0.0, 0xFF << 24), 6],
        'FILL' => [fn(CommandBuffer $b) => $b->fill($path, 0xFF << 24), 5],
        'STROKE' => [fn(CommandBuffer $b) => $b->stroke($path, $stroke, 0xFF << 24), 5],
        'DRAW_IMAGE' => [fn(CommandBuffer $b) => $b->drawImage($image, new Rect(0.0, 0.0, 1.0, 1.0), new Rect(0.0, 0.0, 1.0, 1.0)), 13],
        'SAVE_AND_RESTORE' => [function(CommandBuffer $b) {
            $b->save();
            $b->restore();
        }, 2],
        'TRANSFORM' => [fn(CommandBuffer $b) => $b->transform(Matrix::identity()), 7],
        'CLIP_RECT' => [fn(CommandBuffer $b) => $b->clipRect(0.0, 0.0, 10.0, 10.0), 5],
        'CLIP_PATH' => [fn(CommandBuffer $b) => $b->clipPath($path), 3],
        'BEGIN_AND_END_LAYER' => [function(CommandBuffer $b) {
            $b->beginLayer(0.5);
            $b->endLayer();
        }, 4],
        'PAINT' => [fn(CommandBuffer $b) => $b->paint(0xFF << 24), 3],
        'MASK' => [fn(CommandBuffer $b) => $b->mask($image, 0.0, 0.0, 0xFF << 24), 6],
        'DRAW_BUFFER' => [fn(CommandBuffer $b) => $b->drawBuffer($child), 2],
    ];

    foreach ($expected_elements as [$record, $count]) {
        $buffer = new CommandBuffer();
        $record($buffer);

        expect(readInternalProperty($buffer, 'list'))->toHaveCount($count);
    }

    expect(Command::FILL_RECT->value)->toBe(0)
        ->and(Command::GLYPHS->value)->toBe(1)
        ->and(Command::FILL->value)->toBe(2)
        ->and(Command::STROKE->value)->toBe(3)
        ->and(Command::DRAW_IMAGE->value)->toBe(4)
        ->and(Command::SAVE->value)->toBe(5)
        ->and(Command::RESTORE->value)->toBe(6)
        ->and(Command::TRANSFORM->value)->toBe(7)
        ->and(Command::CLIP_RECT->value)->toBe(8)
        ->and(Command::CLIP_PATH->value)->toBe(9)
        ->and(Command::BEGIN_LAYER->value)->toBe(10)
        ->and(Command::END_LAYER->value)->toBe(11)
        ->and(Command::PAINT->value)->toBe(12)
        ->and(Command::MASK->value)->toBe(13)
        ->and(Command::DRAW_BUFFER->value)->toBe(14);

    $raw = new CommandBuffer();
    $raw->fillRect(1.0, 2.0, 3.0, 4.0, 0xFF << 24 | 0x008080, BlendMode::MULTIPLY);
    expect(readInternalProperty($raw, 'list'))->toBe([
        0,
        1.0,
        2.0,
        3.0,
        4.0,
        0xFF << 24 | 0x008080,
        BlendMode::MULTIPLY->value,
    ]);
});

it('round-trips sources of 0, 0xFFFFFFFF, and a Source object without loss', function() {
    $gradient = new LinearGradient(0.0, 0.0, 1.0, 1.0, [new ColorStop(0.0, 0xFF << 24)]);

    $buffer = new CommandBuffer();
    $buffer->paint(0);
    $buffer->paint(0xFF << 24 | 0xFFFFFF);
    $buffer->paint($gradient);
    $buffer->finish();

    $receiver = CommandBufferFixtures::recorder();
    $buffer->play($receiver);

    expect($receiver->calls[0][1][0])->toBe(0)
        ->and($receiver->calls[1][1][0])->toBe(0xFF << 24 | 0xFFFFFF)
        ->and($receiver->calls[2][1][0])->toBe($gradient);
});

it('stores an object recorded twice as one entry in the table', function() {
    $path = (new PathBuilder())->rect(0.0, 0.0, 10.0, 10.0)->path();
    $gradient = new LinearGradient(0.0, 0.0, 10.0, 0.0, [new ColorStop(0.0, 0xFF << 24)]);

    $buffer = new CommandBuffer();
    $buffer->fill($path, $gradient);
    $buffer->fill($path, $gradient);
    $buffer->clipPath($path);
    $buffer->finish();

    expect(readInternalProperty($buffer, 'table'))->toHaveCount(2);
});

it('closes open saves and layers in reverse order when finishing', function() {
    $buffer = new CommandBuffer();
    $buffer->save();
    $buffer->beginLayer(0.8);
    $buffer->save();
    $buffer->paint(0xFF << 24);
    $buffer->finish();

    $receiver = CommandBufferFixtures::recorder();
    $buffer->play($receiver);

    expect($buffer->count())->toBe(7)
        ->and(array_column($receiver->calls, 0))->toBe([
            'save',
            'beginLayer',
            'save',
            'paint',
            'restore',
            'endLayer',
            'restore',
        ]);
});

it('takes any 32 bits as a color, and refuses an int outside them where an int is wider', function() {
    $buffer = new CommandBuffer();
    $path = (new PathBuilder())->rect(0.0, 0.0, 5.0, 5.0)->path();

    // Opaque white is the same 32 bits on both sizes of int: 0xFFFFFFFF where an int is 64 bits,
    // and -1 where it is 32.
    $buffer->fill($path, 0xFF << 24 | 0xFFFFFF);
    expect($buffer->count())->toBe(1);

    $table_before = count(readInternalProperty($buffer, 'table'));

    if (PHP_INT_SIZE > 4) {
        // Wider than 32 bits, an int can lie outside a color: it adds no command and interns nothing.
        expect(fn() => $buffer->fill($path, -1))->toThrow(CommandBufferException::class);
        expect(fn() => $buffer->fill($path, 0x100000000))->toThrow(CommandBufferException::class);
        expect($buffer->count())->toBe(1)
            ->and(readInternalProperty($buffer, 'table'))->toHaveCount($table_before);
    } else {
        // In 32 bits every int is a color, and -1 is the white recorded above.
        $buffer->fill($path, -1);
        expect($buffer->count())->toBe(2);
    }
});

it('refuses invalid operations and leaves the buffer unchanged', function() {
    $recording = new CommandBuffer();
    $recording->paint(0xFF << 24);

    // play() while recording
    expect(fn() => $recording->play(CommandBufferFixtures::recorder()))->toThrow(CommandBufferException::class);

    // drawBuffer() of a recording buffer
    $parent = new CommandBuffer();
    $parent->paint(0xFF << 24 | 0x111111);
    expect(fn() => $parent->drawBuffer($recording))->toThrow(CommandBufferException::class);
    expect($parent->count())->toBe(1);

    // restore() with nothing saved
    expect(fn() => $parent->restore())->toThrow(CommandBufferException::class);

    // endLayer() with no layer open
    expect(fn() => $parent->endLayer())->toThrow(CommandBufferException::class);

    // restore() when innermost open scope is a layer
    $parent->save();
    $parent->beginLayer(0.5);
    expect(fn() => $parent->restore())->toThrow(CommandBufferException::class);

    // endLayer() when innermost open scope is a save
    $parent->save();
    expect(fn() => $parent->endLayer())->toThrow(CommandBufferException::class);

    $parent->finish();

    // drawing calls after finish()
    expect(fn() => $parent->paint(0xFF << 24))->toThrow(CommandBufferException::class);
    expect(fn() => $parent->save())->toThrow(CommandBufferException::class);
    expect(fn() => $parent->clipRect(0.0, 0.0, 1.0, 1.0))->toThrow(CommandBufferException::class);

    // buffer still plays the exact commands recorded before refusals
    $receiver = CommandBufferFixtures::recorder();
    $parent->play($receiver);

    expect(array_column($receiver->calls, 0))->toBe([
        'paint',
        'save',
        'beginLayer',
        'save',
        'restore',
        'endLayer',
        'restore',
    ]);
});

it('receives a nested child buffer as one drawBuffer call', function() {
    $child = new CommandBuffer();
    $child->fillRect(0.0, 0.0, 10.0, 10.0, 0xFF << 24 | 0x00FF00);
    $child->finish();

    $parent = new CommandBuffer();
    $parent->paint(0xFF << 24 | 0xFFFFFF);
    $parent->drawBuffer($child);
    $parent->finish();

    $receiver = CommandBufferFixtures::recorder();
    $parent->play($receiver);

    expect($receiver->calls)->toHaveCount(2)
        ->and($receiver->calls[1][0])->toBe('drawBuffer')
        ->and($receiver->calls[1][1][0])->toBe($child);
});
