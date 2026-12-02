<?php

declare(strict_types=1);

use Surface\Contracts\Engines\FrameHolds;
use Surface\Contracts\Engines\FrameOutcome;
use Surface\Engines\FrameRequest;
use Surface\Engines\FrameResponse;
use Surface\Engines\PixelMemory;
use Surface\Graphics\DrawList;
use Surface\NutsAndBolts\Affine;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Toolkits\Views\Elements\Canvas;
use Venusian\Topside\Tests\Fakes\Engines\FakeEngine;
use Venusian\Topside\Tests\Fakes\Engines\FakeFrame;
use Venusian\Topside\Tests\Fakes\FakeExceptionHandler;
use Voyager\Contracts\Debug\ExceptionHandler;

/*
| A canvas in a view: the element gives the canvas a draw list and an engine, and the canvas draws the list itself. A list
| is drawn again only when it changed since the render before, and another list is drawn into the same frame over nothing.
*/
beforeEach(function (): void {
    FakeEngine::$installed = true;
    app()->registerInstance(ExceptionHandler::class, new FakeExceptionHandler());
    openViewWindow();
    sharpApp();

    $this->frames = [];
    $this->engine = fakeEngine(new FakeEngine(execute: function (FrameRequest $request): FrameResponse {
        $this->frames[] = $request->frame;

        return new FrameResponse(new FakeFrame([PixelMemory::class], 8, 4, memory: new PixelMemory(4096, 8, 4, 32, FormatSpec::bgra8Premultiplied(), new stdClass())), FrameOutcome::DRAWN, [[0, 0, 8, 4]], []);
    }));
    $this->group = recorder('php')->group();
    $this->list = recorder('php')->list($this->group);
});
afterEach(fn () => dropSharpApp());

/** The markup and script of a view with one canvas and a button that changes what the view says. */
function canvasView(string $canvas): array
{
    return [<<<S
        <Column>
            {$canvas}
            <Button @click="touch">go</Button>
        </Column>
        S, <<<'S'
        public ?\Surface\Graphics\DrawList $sky = null;
        public ?\Surface\Graphics\DrawList $other = null;
        public string $name = 'fake';
        public int $n = 0;

        public function touch(): void
        {
            $this->n++;
        }

        public function swap(): void
        {
            $this->sky = $this->other;
        }

        public function rename(): void
        {
            $this->name = 'other';
        }

        public function clear(): void
        {
            $this->sky = null;
        }
        S];
}

it('is the tag <Canvas>: a canvas that shows the list it is given, with the engine it is told', function (): void {
    [$markup, $script] = canvasView('<Canvas :shows="$sky" engine="fake" fill />');
    sharp($markup, $script, ['sky' => $this->list]);
    $canvas = at('column1.canvas1');

    expect($canvas->shown())->toBe($this->list)
        ->and($canvas->engine())->toBe('fake')
        ->and($canvas->shown_memories)->toHaveCount(1)
        ->and(Canvas::make()->kind())->toBe('canvas');
});

it('is an empty view with no list', function (): void {
    [$markup, $script] = canvasView('<Canvas engine="fake" />');
    sharp($markup, $script);
    $canvas = at('column1.canvas1');

    expect($canvas->shown())->toBeNull()
        ->and($this->engine->executed)->toBe(0)
        ->and($canvas->shown_memories)->toBe([]);
});

it('draws nothing again for the same list at the same revision across renders', function (): void {
    [$markup, $script] = canvasView('<Canvas :shows="$sky" engine="fake" />');
    sharp($markup, $script, ['sky' => $this->list]);
    click(at('column1.button2'));
    click(at('column1.button2'));

    expect($this->engine->executed)->toBe(1)
        ->and(at('column1.canvas1')->shown_memories)->toHaveCount(1);
});

it('draws again, once, over its last draw when a handler changes the tree and the list changed', function (): void {
    [$markup, $script] = canvasView('<Canvas :shows="$sky" engine="fake" />');
    sharp($markup, $script, ['sky' => $this->list]);
    $this->group->setTransform(Affine::translation(5.0, 0.0));
    click(at('column1.button2'));

    expect($this->engine->executed)->toBe(2)
        ->and($this->engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::LAST_DRAW])
        ->and($this->frames[1])->toBe($this->frames[0])
        ->and(at('column1.canvas1')->shown())->toBe($this->list);
});

it('shows another list into the same frame over nothing, even when the two lists are of one shape', function (): void {
    $other = recorder('php')->list(recorder('php')->group());
    [$markup, $script] = canvasView('<Canvas :shows="$sky" engine="fake" />');
    $component = sharp($markup, $script, ['sky' => $this->list, 'other' => $other]);
    $component->swap();
    click(at('column1.button2'));

    expect(at('column1.canvas1')->shown())->toBe($other)
        ->and($this->engine->executed)->toBe(2)
        ->and($this->frames[1])->toBe($this->frames[0])
        ->and($this->engine->holds)->toBe([FrameHolds::NOTHING, FrameHolds::NOTHING]);
});

it('compares the lists without walking them: two renders over lists of other recorders raise nothing', function (): void {
    $others = [recorder('php')->list(recorder('php')->group()), recorder('php')->list(recorder('php')->group())];
    [$markup, $script] = canvasView('<Canvas :shows="$sky" engine="fake" />');
    $component = sharp($markup, $script, ['sky' => $this->list, 'other' => $others[0]]);
    $component->swap();
    click(at('column1.button2'));
    $component->other = $others[1];
    $component->swap();
    click(at('column1.button2'));

    expect(at('column1.canvas1')->shown())->toBe($others[1]);
});

it('takes another engine when the name changes', function (): void {
    $other = new FakeEngine();
    app('engines')->extend('other', fn () => $other);
    [$markup, $script] = canvasView('<Canvas :shows="$sky" :engine="$name" />');
    $component = sharp($markup, $script, ['sky' => $this->list]);
    $component->rename();
    click(at('column1.button2'));

    expect(at('column1.canvas1')->engine())->toBe('other')
        ->and($this->engine->executed)->toBe(1)
        ->and($other->executed)->toBe(1);
});

it('shows nothing once the view stops giving it a list', function (): void {
    [$markup, $script] = canvasView('<Canvas :shows="$sky" engine="fake" />');
    $component = sharp($markup, $script, ['sky' => $this->list]);
    $component->clear();
    click(at('column1.button2'));

    expect(at('column1.canvas1')->shown())->toBeNull()
        ->and($this->frames[0]->released)->toBeTrue()
        ->and($this->engine->executed)->toBe(1);
});
