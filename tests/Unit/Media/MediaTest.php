<?php

use Surface\Media\Media;
use Surface\Drawing\CommandBuffer;
use Surface\Media\MediaPlayerManager;
use Surface\Media\SoundEngineManager;
use Surface\Media\MediaServiceProvider;
use Surface\Contracts\Media\MediaStatus;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\Commands\Image;
use Venusian\Topside\Tests\Fixtures\Media\TestMediaPlayer;
use Venusian\Topside\Tests\Fixtures\Media\TestSoundEngine;
use Venusian\Topside\Tests\Fixtures\Painting\TestPaintingBridge;

/*
 * Each test does what an application does: drivers are registered and named in config, a source is
 * opened and played on the loop. The drivers are the test's own, so nothing is shown and nothing heard.
 */

beforeEach(function () {
    $app = test()->app;
    $app->registerInstance('event-loop', testLoop());
    (new MediaServiceProvider($app))->register();

    $made = test()->made = new ArrayObject();
    $app->get(MediaPlayerManager::class)->extend('test', function () use ($made): TestMediaPlayer {
        $made->append($player = new TestMediaPlayer());

        return $player;
    });
    $app->get(SoundEngineManager::class)->extend('test', fn () => test()->engine = new TestSoundEngine());
    $app['config']['media.player'] = 'test';
    $app['config']['media.sounds'] = 'test';
});

afterEach(fn () => Media::close());

/**
 * One turn of the loop as media sees it.
 */
function mediaTurn(int $turns = 1): void
{
    for ($turn = 0; $turn < $turns; $turn++) {
        test()->app['event-loop']->registry->tick();
    }
}

/**
 * The mail posted since the last call, by class name.
 *
 * @return list<string>
 */
function mediaMail(): array
{
    test()->mail = test()->app['event-loop']->registry->mail();

    return array_map(fn (object $mail): string => (new ReflectionClass($mail))->getShortName(), test()->mail);
}

it('opens a source, plays it to its end and says so, and the loop ends with it', function () {
    $player = Media::player();

    expect($player->setVolume(0.5)->open('launch.mp4'))->toBeTrue();
    $player->play();

    expect($player->status())->toBe(MediaStatus::OPENING);

    // Nothing else is on the loop, so it runs for as long as the source is opening or playing.
    $heard = [];
    $loop = test()->app['event-loop'];
    $loop->resource('test:mail', new class(function () use (&$heard): void { array_push($heard, ...mediaMail()); }) extends \Surface\Media\IdleMediaPoller {});
    $loop->run();
    array_push($heard, ...mediaMail());

    expect($heard)->toBe(['MediaReady', 'MediaPlaying', 'MediaEnded'])
        ->and($player->status())->toBe(MediaStatus::ENDED)
        ->and($player->duration())->toBe(3.0)
        ->and($player->size())->toBe([64, 48])
        ->and(test()->made[0]->volume)->toBe(0.5);

    // Played again, it starts over.
    $player->play();
    expect($player->position())->toBe(0.0)
        ->and(mediaMail())->toBe(['MediaPlaying']);
});

it('pauses, shows the picture it is moved to, and plays on', function () {
    $player = Media::player();
    $player->open('launch.mp4');
    $player->play();
    mediaTurn(2);
    mediaMail();

    $player->pause()->seek(2.0);
    mediaTurn();

    expect(mediaMail())->toBe(['MediaPaused'])
        ->and($player->frame()->time())->toBe(2.0)
        ->and($player->frame())->toBeNull()
        ->and(test()->app['event-loop']->registry->hasWork())->toBeFalse();

    $player->play();
    expect(mediaMail())->toBe(['MediaPlaying'])
        ->and(test()->app['event-loop']->registry->hasWork())->toBeTrue();
});

it('says why a source cannot be played', function () {
    $player = Media::player();
    $player->open('missing.mp4');
    $player->play();
    mediaTurn();

    expect(mediaMail())->toBe(['MediaFailed'])
        ->and(test()->mail[0]->player())->toBe($player)
        ->and(test()->mail[0]->error)->toBe('No such file.')
        ->and($player->status())->toBe(MediaStatus::FAILED);
});

it('has a painter draw a picture, whose memory is given back once the painter has the next one', function () {
    $player = Media::player();
    $player->open('launch.mp4');
    $player->play();
    mediaTurn();

    $bridge = new TestPaintingBridge(test()->app);
    $bridge->bringOnline();
    $painter = $bridge->painter('video');
    $painter->prepare(new SurfaceGeometry(320, 240, 1.0, PixelFormat::ARGB8888));

    $paint = function () use ($player, $painter): void {
        mediaTurn();
        $painter->calls = [];
        $picture = $player->frame();
        expect($picture)->toBeInstanceOf(Image::class);

        $buffer = new CommandBuffer();
        $buffer->drawImage($picture, new Rect(0.0, 0.0, 64.0, 48.0), new Rect(0.0, 0.0, 320.0, 240.0));
        $buffer->finish();
        expect($painter->render($buffer))->toBeTrue()
            ->and(array_column($painter->calls, 'op'))->toContain('drawImage');
    };

    $paint();
    expect(test()->made[0]->given_back)->toBe([]);

    $paint();
    expect(test()->made[0]->given_back)->toBe([1]);
});

it('plays two sources at once, and stops one the application lets go of', function () {
    $first = Media::player();
    $second = Media::player();
    $first->open('launch.mp4');
    $second->open('landing.mp4');
    $first->play();
    $second->play();
    mediaTurn();
    mediaMail();
    test()->mail = [];

    expect(test()->made)->toHaveCount(2);

    unset($first);

    expect(test()->made[0]->closed)->toBeTrue()
        ->and(test()->made[1]->closed)->toBeFalse()
        ->and($second->status())->toBe(MediaStatus::PLAYING);
});

it('plays a sound over itself, loaded once, and the loop ends when both have', function () {
    $click = Media::sound('click.wav');
    $first = $click->play();
    mediaTurn();
    $second = Media::sound('click.wav')->play();

    expect(Media::sound('click.wav'))->toBe($click)
        ->and(test()->engine->loaded)->toBe(['click.wav'])
        ->and($first)->not->toBe($second);

    mediaTurn();
    expect($first->playing())->toBeFalse()
        ->and($second->playing())->toBeTrue()
        ->and(test()->app['event-loop']->registry->hasWork())->toBeTrue();

    mediaTurn();
    expect($second->playing())->toBeFalse()
        ->and(test()->app['event-loop']->registry->hasWork())->toBeFalse();

    Media::close();
    expect(test()->engine->released)->toBeTrue();
});

it('logs what config lacks, and a file the sound engine cannot play', function () {
    test()->app['config']['media.player'] = null;
    $log = test()->app->make('log');

    expect(Media::player())->toBeNull()
        ->and($log->logged('config names no driver in [media.player]'))->toBeTrue()
        ->and(Media::sound('missing.wav'))->toBeNull()
        ->and($log->logged('cannot play [missing.wav]'))->toBeTrue();
});
