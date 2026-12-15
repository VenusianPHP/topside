<?php

use Surface\Media\Media;
use Surface\Media\SoundOutputManager;
use Surface\Media\MediaDecoderManager;
use Surface\Media\MediaServiceProvider;
use Surface\Contracts\Media\MediaPlayer;
use Surface\Contracts\Media\MediaStatus;
use Venusian\Topside\Tests\Fixtures\Media\TestSoundOutput;
use Venusian\Topside\Tests\Fixtures\Media\TestMediaDecoder;

/*
 * A decoder and an output that know nothing of each other, named in config and played as one player.
 * Both are the test's own, so nothing is shown and nothing heard.
 */

beforeEach(function () {
    $app = test()->app;
    $app->registerInstance('event-loop', testLoop());
    (new MediaServiceProvider($app))->register();
    $app->get(MediaDecoderManager::class)->extend('test', fn () => test()->decoder = new TestMediaDecoder());
    $app->get(SoundOutputManager::class)->extend('test', fn () => test()->output = new TestSoundOutput());
    $app['config']['media.decoder'] = 'test';
    $app['config']['media.output'] = 'test';
});

afterEach(fn () => Media::close());

/**
 * Has the sound heard a twentieth of a second at a time until the player is in a status.
 *
 * @return array{list<string>, list<array{float, float}>} the mail, and each picture's time with the
 *                                                        position it was shown at
 */
function hearUntil(MediaPlayer $player, MediaStatus $status): array
{
    $mail = $pictures = [];

    for ($turn = 0; ($turn < 100) && ($player->status() !== $status); $turn++) {
        test()->output->hear(0.05);
        test()->app['event-loop']->registry->tick();

        foreach (test()->app['event-loop']->registry->mail() as $posted) {
            $mail[] = (new ReflectionClass($posted))->getShortName();
        }

        if ($picture = $player->frame()) {
            $pictures[] = [$picture->time(), round($player->position(), 3)];
        }
    }

    expect($player->status())->toBe($status);

    return [$mail, $pictures];
}

it('gives the output the sound in order, and shows each picture when the sound has come to it', function () {
    $player = Media::player()->setVolume(0.5);
    $player->open('launch.mp4');
    $player->play();
    [$mail, $pictures] = hearUntil($player, MediaStatus::ENDED);

    $sounded = test()->decoder->sounded;
    $in_order = $sounded;
    sort($in_order);

    expect($mail)->toBe(['MediaReady', 'MediaPlaying', 'MediaEnded'])
        ->and(array_column($pictures, 0))->toBe([0.0, 0.25, 0.5, 0.75])
        ->and($sounded)->toBe($in_order)
        ->and($player->position())->toEqualWithDelta(1.0, 0.001)
        ->and($player->size())->toBe([64, 48])
        ->and(test()->output->volume)->toBe(0.5)
        ->and(test()->output->playing)->toBeFalse();

    foreach ($pictures as [$time, $position]) {
        expect($position)->toBeBetween($time, $time + 0.051);
    }
});

it('pauses, shows the picture it is moved to, and plays on from there', function () {
    $player = Media::player();
    $player->open('launch.mp4');
    $player->play();
    hearUntil($player, MediaStatus::PLAYING);

    $player->pause()->seek(0.6);
    test()->decoder->sounded = [];
    test()->app['event-loop']->registry->tick();
    test()->app['event-loop']->registry->tick();

    expect(test()->output->playing)->toBeFalse()
        ->and($player->position())->toBe(0.6)
        ->and($player->frame()?->time())->toBe(0.75);

    $player->play();
    hearUntil($player, MediaStatus::ENDED);

    expect($player->position())->toEqualWithDelta(1.0, 0.001);
});

it('says why a source cannot be decoded, and which half of the pair config lacks', function () {
    $player = Media::player();
    $player->open('missing.mp4');
    hearUntil($player, MediaStatus::FAILED);
    expect($player->error())->toBe('No such file.');

    test()->app['config']['media.output'] = null;
    expect(Media::player())->toBeNull()
        ->and(test()->app->make('log')->logged('nor both a [media.decoder] and a [media.output]'))->toBeTrue();
});
