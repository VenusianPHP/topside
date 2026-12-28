<?php

use Surface\Contracts\Windowing\WindowPlace;
use Surface\Contracts\Windowing\WindowOptions;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindow;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

beforeEach(function () {
    $bridge = new TestWindowBridge(test()->app);
    $bridge->bringOnline();
    $this->window = new TestWindow('main', $bridge);
    $this->heard = [];
    $this->window->onMoved(function (WindowPlace $place): void {
        $this->heard[] = [$place->x, $place->y];
    });
    $this->at = function (?WindowPlace $place): void {
        $this->window->at = $place;
        $this->window->refresh();
    };
});

it('has no place until it is open, and none after it is closed', function () {
    $this->window->at = new WindowPlace(40, 60);
    expect($this->window->place())->toBeNull();

    $this->window->open(new WindowOptions(place: new WindowPlace(40, 60)));
    expect($this->window->place())->toEqual(new WindowPlace(40, 60))
        ->and($this->window->options->place)->toEqual(new WindowPlace(40, 60));

    $this->window->close();
    expect($this->window->place())->toBeNull();
});

it('tells of each move, and not of where it opened or of a time when its library says nothing', function () {
    $this->window->open();
    ($this->at)(new WindowPlace(40, 60));
    ($this->at)(null);
    ($this->at)(new WindowPlace(40, 60));
    expect($this->heard)->toBe([]);

    ($this->at)(new WindowPlace(-300, 10));
    ($this->at)(new WindowPlace(-300, 10));
    ($this->at)(new WindowPlace(-280, 12));
    expect($this->heard)->toBe([[-300, 10], [-280, 12]]);
});

it('starts anew at the place it is opened at again', function () {
    $this->window->open();
    ($this->at)(new WindowPlace(40, 60));
    $this->window->close();
    $this->window->open();
    ($this->at)(new WindowPlace(500, 500));

    expect($this->heard)->toBe([]);
});
