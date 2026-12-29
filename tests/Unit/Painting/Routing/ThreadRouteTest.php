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

it('hands the painter to a package\'s drawer on the thread, in order, and tells it by promise', function () {
    $result = routeScenario('thread', 'drawer');

    expect($result['kept'])->toBe('kept:4')
        ->and($result['drawn'])->toBe(['ok' => true, 'dropped' => false, 'error' => null])
        // The drawer drew between the painter's own save and restore, and its unrestored save was restored for it.
        ->and($result['calls'])->toBe(['begin', 'fillRect', 'save', 'fillRect', 'save', 'transform', 'restore', 'restore', 'fillRect', 'end'])
        ->and($result['unknown'])->toBe(['ok' => true, 'dropped' => false, 'error' => null])
        ->and($result['thrown']['ok'])->toBeFalse()
        ->and($result['thrown']['error'])->toContain('The probe drawer threw.')
        ->and($result['after'])->toBe(['ok' => true, 'dropped' => false, 'error' => null])
        ->and($result['no_drawer'])->toContain('has no drawer [nobody]')
        ->and($result['told_throw'])->toContain('The probe drawer threw when told.')
        ->and($result['released'])->toBeTrue()
        ->and($result['journal'])->toBe([
            'told:plain:READY:00ff6162',
            'draw:plain:PAINTING:010200',
            'draw:plain:PAINTING:7468726f77',
            'draw:plain:PAINTING:616761696e',
            'told:plain:READY:7468726f77',
            'released:plain',
        ]);
});

it('answers a drawer told while a frame is in flight only once that frame is painted', function () {
    $result = routeScenario('thread', 'drawer-waits');

    expect($result['told_settled_at_return'])->toBeFalse()
        ->and($result['task_ran'])->toBeTrue()
        ->and($result['told_settled_after_task'])->toBeFalse()
        ->and($result['journal'])->toBe(['draw:slow:PAINTING:68656c64'])
        ->and($result['answer'])->toBe(['ok' => true, 'dropped' => false, 'error' => null]);
});

