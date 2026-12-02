<?php

declare(strict_types=1);

use Surface\Contracts\Targets\Target;
use Surface\Engines\FrameResponse;
use Surface\Contracts\Engines\FrameOutcome;
use Surface\NutsAndBolts\FormatSpec;
use Venusian\Topside\Tests\Fakes\Engines\FakeFrame;
use Venusian\Topside\Tests\Fakes\Targets\FakeTarget;

describe('FakeTarget', function (): void {
    it('hands out a surface of its size, scale and formats that lends nothing', function (): void {
        $format = FormatSpec::named('rgba-straight');
        $target = new FakeTarget(width: 8, height: 5, scale: 2.0, formats: [$format]);

        $surface = $target->surface();

        expect($target)->toBeInstanceOf(Target::class)
            ->and($surface->size())->toBe([8, 5])
            ->and($surface->scale())->toBe(2.0)
            ->and($surface->lends())->toBe([])
            ->and($surface->formats())->toBe([$format]);
    });

    it('records each response it is told to present, in order', function (): void {
        $target = new FakeTarget;
        $first = new FrameResponse(new FakeFrame, FrameOutcome::DRAWN, [[0, 0, 4, 3]], []);
        $second = new FrameResponse(new FakeFrame, FrameOutcome::DRAWN, [[1, 1, 2, 1]], []);

        $target->present($first);
        $target->present($second);

        expect($target->presented)->toBe([$first, $second]);
    });
});
