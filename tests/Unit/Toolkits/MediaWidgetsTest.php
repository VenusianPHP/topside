<?php

use Surface\Toolkits\Views\Mount;
use Surface\Toolkits\Views\Sharp;
use Surface\Toolkits\Views\Component;
use Surface\Toolkits\Views\MountedView;
use Surface\Contracts\Toolkits\UI\TKMedia;
use Surface\Contracts\Toolkits\UI\TKAudio;
use Surface\Contracts\Toolkits\UI\TKVideo;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestAudio;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestVideo;
use Venusian\Topside\Tests\Fixtures\Toolkits\FakeHybridWindow;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestToolkitBridge;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

/**
 * Mounts a view with a video and a recording on a toolkit that plays both. No window comes on screen,
 * and nothing is played.
 *
 * @return array{Component, MountedView, TKPrimitiveGroup, Closure(): void} the last hands the view its mail
 */
function mediaView(string $source): array
{
    $tmp = sys_get_temp_dir().'/topside-media-'.bin2hex(random_bytes(4));
    mkdir("{$tmp}/views", 0777, true);
    file_put_contents("{$tmp}/views/player.sharp.php", <<<'SHARP'
@template
<Column name="page">
    <Video name="film" :source="$source" controls autoplay loop :muted="$muted" volume="0.5"
           @playing="tell('playing')" @paused="tell('paused')" @failed="failed" />
    <Audio name="talk" source="talk.m4a" controls :paused="$held" @playing="tell('talk playing')" @ended="tell('talk ended')" />
</Column>
@endtemplate

@script
public ?string $source = null;
public bool $muted = true;
public bool $held = false;
public array $heard = [];

public function tell(string $what): void { $this->heard[] = $what; }
public function failed(string $error): void { $this->heard[] = $error; }
@endscript
SHARP);

    $class = (new Sharp("{$tmp}/views", "{$tmp}/cache"))->view('player');
    array_map(unlink(...), [...glob("{$tmp}/cache/*"), ...glob("{$tmp}/views/*")]);
    array_map(rmdir(...), ["{$tmp}/cache", "{$tmp}/views", $tmp]);

    $windows = new TestWindowBridge(test()->app);
    $windows->bringOnline();
    $toolkit = new TestToolkitBridge(test()->app);
    $kit = $toolkit->kit(new FakeHybridWindow('main', $windows));
    $toolkit->registerPrimitive(TKVideo::class, TestVideo::class)->registerPrimitive(TKAudio::class, TestAudio::class);

    $component = new $class();
    $component->source = $source;
    $root = $kit->column('root');
    $view = new MountedView($component, $root, new Mount(kit: $kit), test()->app);
    $view->render();

    return [$component, $view, $root, function () use ($toolkit, $view): void {
        foreach ($toolkit->mailbox()->drain() as $mail) {
            $view->dispatch($mail);
        }
    }];
}

it('plays a <Video> and an <Audio> from a view, and hands the view what they tell', function () {
    [$component, $view, $root, $deliver] = mediaView('launch.mp4');
    /** @var TestVideo $film */
    $film = $root->find('page.film');
    /** @var TestAudio $talk */
    $talk = $root->find('page.talk');

    expect($film)->toBeInstanceOf(TKMedia::class)
        ->and($film->native())->toMatchObject(['source' => 'launch.mp4', 'controls' => true, 'loop' => true, 'muted' => true, 'volume' => 0.5])
        ->and($film->isPlaying())->toBeTrue()
        ->and($talk->controls())->toBeTrue()
        ->and($talk->isPlaying())->toBeFalse();

    $film->seek(12.5)->pause();
    $talk->play();
    $talk->simulateEnd();
    $deliver();

    // Each handler rendered the view again, which left the paused video as it was.
    expect($component->heard)->toBe(['playing', 'paused', 'talk playing', 'talk ended'])
        ->and($film->isPlaying())->toBeFalse()
        ->and($film->position())->toBe(12.5)
        ->and($film->native()->plays)->toBe(1);

    $component->source = 'landing.mp4';
    $component->muted = false;
    $view->render();

    expect($film->native())->toMatchObject(['source' => 'landing.mp4', 'muted' => false, 'plays' => 2])
        ->and($film->isPlaying())->toBeTrue();

    $view->unmount();

    expect($film->native()->destroyed)->toBeTrue();
});

it('tells the view why a source cannot be played', function () {
    [$component, , $root, $deliver] = mediaView('missing.mp4');
    $deliver();

    expect($component->heard)->toBe(['there is no such file'])
        ->and($root->find('page.film')->isPlaying())->toBeFalse();
});

it('pauses and plays a media view as its paused option turns on and off', function () {
    [$component, $view, $root, $deliver] = mediaView('launch.mp4');
    /** @var TestAudio $talk */
    $talk = $root->find('page.talk');
    $talk->play();
    $deliver();
    expect($talk->isPlaying())->toBeTrue();

    $component->held = true;
    $view->render();
    expect($talk->isPlaying())->toBeFalse();

    $component->held = false;
    $view->render();
    expect($talk->isPlaying())->toBeTrue();
});
