<?php

use Surface\Painting\Testing\PaintingScenes;

/*
 * The process route. Each scenario runs in a child process under a deadline: see routeScenario().
 */

it('answers every shared scene as painted', function () {
    $result = routeScenario('process', 'scenes');

    expect($result['scenes'])->toBe(count(PaintingScenes::all()))
        ->and($result['failed'])->toBe([]);
});

it('returns from submit() before the frame is painted', function () {
    $result = routeScenario('process', 'timing');

    expect($result['answer']['ok'])->toBeTrue()
        ->and($result['handed_over_ms'])->toBeLessThan(50.0)
        ->and($result['finished_ms'])->toBeGreaterThanOrEqual(300.0);
});

it('keeps one frame waiting and answers the one it replaced as dropped', function () {
    $result = routeScenario('process', 'drops');

    expect($result['waiting_after_three'])->toBeTrue()
        ->and($result['answers'][0])->toBe(['ok' => true, 'dropped' => false, 'error' => null])
        ->and($result['answers'][1])->toBe(['ok' => false, 'dropped' => true, 'error' => null])
        ->and($result['answers'][2])->toBe(['ok' => true, 'dropped' => false, 'error' => null])
        ->and($result['in_flight_after'])->toBeFalse();
});

it('forgets the recordings of 2,000 one-off frames on the worker', function () {
    $result = routeScenario('process', 'memory');

    expect($result['failed'])->toBe(0)
        ->and($result['held'])->toBeLessThanOrEqual(2);
});

it('answers a painter that throws as a failed frame and keeps the worker running', function () {
    $result = routeScenario('process', 'throws');

    expect($result['thrown']['ok'])->toBeFalse()
        ->and($result['thrown']['error'])->toContain('The probe painter threw.')
        ->and($result['same_worker'])->toBeTrue()
        ->and($result['after']['ok'])->toBeTrue();
});

it('paints through a PHP warning printed in the worker', function () {
    $result = routeScenario('process', 'warns');

    expect($result['first']['ok'])->toBeTrue()
        ->and($result['second']['ok'])->toBeTrue();
});

it('answers frames owed by a killed worker as failed, and a new prepare() starts another', function () {
    $result = routeScenario('process', 'killed');

    expect($result['prepared'])->toBeTrue()
        ->and($result['before']['ok'])->toBeTrue()
        ->and($result['killed'])->toBe(['ok' => false, 'dropped' => false, 'error' => 'worker died'])
        ->and($result['prepared_again'])->toBeTrue()
        ->and($result['new_process'])->toBeTrue()
        ->and($result['after']['ok'])->toBeTrue()
        ->and($result['logged'])->toBeTrue();
});
