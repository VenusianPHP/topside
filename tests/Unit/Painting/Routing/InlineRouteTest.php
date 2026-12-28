<?php

use Surface\Painting\Testing\PaintingScenes;

/*
 * The inline route. Each scenario runs in a child process under a deadline: see routeScenario().
 */

it('answers every shared scene as painted', function () {
    $result = routeScenario('inline', 'scenes');

    expect($result['scenes'])->toBe(count(PaintingScenes::all()))
        ->and($result['failed'])->toBe([]);
});

it('paints on the spot, so submit() returns once the frame is painted', function () {
    $result = routeScenario('inline', 'timing');

    expect($result['answer']['ok'])->toBeTrue()
        ->and($result['painted_at_return'])->toBeTrue();
});

it('keeps one frame waiting until the loop turns, and answers the one it replaced as dropped', function () {
    $result = routeScenario('inline', 'drops');

    expect($result['waiting_after_three'])->toBeTrue()
        ->and($result['answers'][0])->toBe(['ok' => true, 'dropped' => false, 'error' => null])
        ->and($result['answers'][1])->toBe(['ok' => false, 'dropped' => true, 'error' => null])
        ->and($result['answers'][2])->toBe(['ok' => true, 'dropped' => false, 'error' => null])
        ->and($result['in_flight_after'])->toBeFalse();
});

it('holds no recordings of its own after 2,000 one-off frames', function () {
    $result = routeScenario('inline', 'memory');

    expect($result['failed'])->toBe(0)
        ->and($result['held'])->toBe(0);
});

it('answers a painter that throws as a failed frame', function () {
    $result = routeScenario('inline', 'throws');

    expect($result['thrown']['ok'])->toBeFalse()
        ->and($result['thrown']['error'])->toContain('The probe painter threw.')
        ->and($result['after']['ok'])->toBeTrue();
});

it('answers the calls that do not wait on the spot', function () {
    $result = routeScenario('inline', 'unheld');

    expect($result['prepared_at_return'])->toBeTrue()
        ->and($result['task_ran'])->toBeTrue()
        ->and($result['prepared'])->toBeTrue()
        ->and($result['answer'])->toBe(['ok' => true, 'dropped' => false, 'error' => null])
        ->and($result['released'])->toBeTrue()
        ->and($result['memory_after_release'])->toBeFalse();
});
