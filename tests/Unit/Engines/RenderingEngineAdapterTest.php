<?php

declare(strict_types=1);

use Surface\Contracts\Engines\Capability;
use Surface\Contracts\Engines\EngineException;
use Venusian\Topside\Tests\Fakes\Engines\FakeEngine;
use Surface\Contracts\Engines\Mail\CapabilityMissing;

afterEach(function (): void {
    FakeEngine::$installed = true;
});

it('sends CapabilityMissing once for each capability, named with the driver name', function (): void {
    $mail = [];
    app('signals')->listen(CapabilityMissing::class, function (CapabilityMissing $missing) use (&$mail): void {
        $mail[] = $missing;
    });
    $engine = new FakeEngine();

    $engine->miss(Capability::STROKE_DASHES);
    $engine->miss(Capability::STROKE_DASHES);
    $engine->miss(Capability::CLIP_TO_PATH);

    expect(array_map(static fn (CapabilityMissing $m): array => [$m->name(), $m->capability], $mail))->toBe([
        ['engine.capability.missing.fake', Capability::STROKE_DASHES],
        ['engine.capability.missing.fake', Capability::CLIP_TO_PATH],
    ]);
});

it('refuses to make a driver whose installation is not valid', function (): void {
    FakeEngine::$installed = false;

    expect(fn () => new FakeEngine())->toThrow(EngineException::class, 'The fake engine is not installed.');
});
