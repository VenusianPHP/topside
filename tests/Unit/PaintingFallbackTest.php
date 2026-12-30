<?php

use Surface\Painting\Painting;
use Surface\Core\Bootstrap\CheckPainting;
use Surface\Contracts\Painting\StatesItsNeeds;
use Surface\Contracts\Painting\Exceptions\PaintingException;
use Venusian\Topside\Tests\Fixtures\Painting\TestPaintingBridge;

it('checks a library before opening a window and only switches once', function () {
    $app = test()->app;
    Painting::make($app);
    $bridge = new class($app) extends TestPaintingBridge implements StatesItsNeeds {
        public ?string $why = null;
        public function needs(): array { return ['device']; }
        public function unmet(): ?string { return $this->why; }
    };
    $app->registerInstance('painting-bridge:first', $bridge);
    $app->registerInstance('painting-bridge:other', new TestPaintingBridge($app));
    $app->registerInstance('event-loop', $loop = testLoop());
    $app->registerInstance('signals', $signals = new class {
        public array $events = [];
        public function dispatch(object $mail): void { $this->events[] = $mail; }
    });
    $app['config']->set('painting.default', 'first');
    $check = new CheckPainting();
    $check->bootstrap($app);
    expect(Painting::fellBack())->toBeNull();
    $bridge->why = 'No device';
    expect(fn () => $check->bootstrap($app))->toThrow(PaintingException::class, 'No device');
    $app['config']->set('painting.fallback', 'other');
    $check->bootstrap($app);
    $check->bootstrap($app);
    expect($app['config']->get('painting.default'))->toBe('other')->and($signals->events)->toBeEmpty();
    $loop->at(0.0, fn () => $loop->stop());
    $loop->run();
    expect($signals->events)->toBe([Painting::fellBack()])->and(Painting::fellBack()->reason)->toBe('No device');
});
