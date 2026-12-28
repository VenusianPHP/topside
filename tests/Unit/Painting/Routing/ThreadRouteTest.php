<?php

use Surface\Painting\Testing\PaintingScenes;
use Voyager\IOPools\WorkerPools\Thread\ThreadSupport;

/*
 * The thread route. Each scenario runs in a child process under a deadline: see routeScenario().
 */

beforeEach(function () {
    if (!extension_loaded('parallel') || !ThreadSupport::probe()->supported) {
        $this->markTestSkipped('The thread route needs ext-parallel on a thread-safe PHP.');
    }
});

it('answers every shared scene as painted', function () {
    $result = routeScenario('thread', 'scenes');

    expect($result['scenes'])->toBe(count(PaintingScenes::all()))
        ->and($result['failed'])->toBe([]);
});

it('returns from submit() before the frame is painted', function () {
    $result = routeScenario('thread', 'timing');

    expect($result['answer']['ok'])->toBeTrue()
        ->and($result['painted_at_return'])->toBeFalse()
        ->and($result['painted_at_answer'])->toBeTrue();
});

it('keeps one frame waiting and answers the one it replaced as dropped', function () {
    $result = routeScenario('thread', 'drops');

    expect($result['waiting_after_three'])->toBeTrue()
        ->and($result['answers'][0])->toBe(['ok' => true, 'dropped' => false, 'error' => null])
        ->and($result['answers'][1])->toBe(['ok' => false, 'dropped' => true, 'error' => null])
        ->and($result['answers'][2])->toBe(['ok' => true, 'dropped' => false, 'error' => null])
        ->and($result['in_flight_after'])->toBeFalse();
});

it('forgets the recordings of 2,000 one-off frames on the thread', function () {
    $result = routeScenario('thread', 'memory');

    expect($result['failed'])->toBe(0)
        ->and($result['held'])->toBeLessThanOrEqual(2);
});

it('answers thousands of refused prepares with no frame owed, and shuts the thread down after them', function () {
    $result = routeScenario('thread', 'refused');

    expect($result['refused'])->toBe(3000)
        ->and($result['prepared_after'])->toBeTrue();
});

it('answers a painter that throws as a failed frame and keeps the thread running', function () {
    $result = routeScenario('thread', 'throws');

    expect($result['thrown']['ok'])->toBeFalse()
        ->and($result['thrown']['error'])->toContain('The probe painter threw.')
        ->and($result['same_worker'])->toBeTrue()
        ->and($result['after']['ok'])->toBeTrue();
});

it('paints through a PHP warning printed on the thread', function () {
    $result = routeScenario('thread', 'warns');

    expect($result['first']['ok'])->toBeTrue()
        ->and($result['second']['ok'])->toBeTrue();
});

it('prepares by promise without holding the loop, and paints a frame submitted meanwhile after it', function () {
    $result = routeScenario('thread', 'unheld');

    expect($result['settled_at_return'])->toBeFalse()
        ->and($result['prepared_at_return'])->toBeFalse()
        ->and($result['task_ran'])->toBeTrue()
        ->and($result['settled_after_task'])->toBeFalse()
        ->and($result['frame_settled_while_held'])->toBeFalse()
        ->and($result['memory_while_held'])->toBeFalse()
        ->and($result['prepared'])->toBeTrue()
        ->and($result['answer'])->toBe(['ok' => true, 'dropped' => false, 'error' => null])
        ->and($result['released'])->toBeTrue()
        ->and($result['memory_after_release'])->toBeFalse();
});
