<?php

use Surface\NutsAndBolts\Color;
use Surface\Contracts\Toolkits\UI\Align;
use Surface\Contracts\Toolkits\UI\Alignment;
use Surface\Contracts\Toolkits\UI\Border;
use Surface\Contracts\Toolkits\UI\Corners;
use Surface\Contracts\Toolkits\UI\Cursor;
use Surface\Contracts\Toolkits\UI\Fill;
use Surface\Contracts\Toolkits\UI\FontSpec;
use Surface\Contracts\Toolkits\UI\FontWeight;
use Surface\Contracts\Toolkits\UI\Insets;
use Surface\Contracts\Toolkits\UI\Size;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Contracts\Toolkits\UI\TextAlign;
use Surface\Contracts\Toolkits\UI\TKTransition;
use Surface\Contracts\Toolkits\UI\Transition;

it('parses Color hex #RRGGBB, #RRGGBBAA, rgba(), and rejects invalid colors', function () {
    $rgb = Color::hex('#FFFFFF');
    expect([$rgb->r, $rgb->g, $rgb->b, $rgb->a])->toBe([255, 255, 255, 255])
        ->and($rgb->toHex())->toBe('#FFFFFF');

    $rgba = Color::hex('#FFFFFF14');
    expect([$rgba->r, $rgba->g, $rgba->b, $rgba->a])->toBe([255, 255, 255, 20])
        ->and($rgba->toHex())->toBe('#FFFFFF14');

    expect(fn() => Color::hex('#FFF'))->toThrow(InvalidArgumentException::class);
    expect(fn() => Color::rgba(256, 0, 0))->toThrow(InvalidArgumentException::class);
});

it('parses Fill values and rejects invalid ones', function () {
    expect(Fill::parse(true))->toBe(Fill::BOTH)
        ->and(Fill::parse('horizontal'))->toBe(Fill::HORIZONTAL)
        ->and(Fill::parse('vertical'))->toBe(Fill::VERTICAL)
        ->and(Fill::parse(false))->toBe(Fill::NONE);

    expect(fn() => Fill::parse('diagonal'))->toThrow(InvalidArgumentException::class);
});

it('parses Alignment with 1 or 2 axes and rejects invalid tokens', function () {
    $one = Alignment::parse('center');
    expect($one->horizontal)->toBe(Align::CENTER)
        ->and($one->vertical)->toBeNull();

    $two = Alignment::parse('end start');
    expect($two->horizontal)->toBe(Align::END)
        ->and($two->vertical)->toBe(Align::START);

    expect(fn() => Alignment::parse('top'))->toThrow(InvalidArgumentException::class);
    expect(fn() => Alignment::parse('start center end'))->toThrow(InvalidArgumentException::class);
});

it('parses Size from string and array and rejects invalid forms', function () {
    expect(Size::parse('160 0'))->toEqual(new Size(160, 0))
        ->and(Size::parse([0, 296]))->toEqual(new Size(0, 296));

    expect(fn() => Size::parse('100'))->toThrow(InvalidArgumentException::class);
    expect(fn() => Size::parse([-1, 10]))->toThrow(InvalidArgumentException::class);
});

it('parses Insets and Corners in CSS 1-4 number order and rejects invalid forms', function () {
    expect(Insets::parse(10))->toEqual(new Insets(10, 10, 10, 10))
        ->and(Insets::parse('20 21'))->toEqual(new Insets(20, 21, 20, 21))
        ->and(Insets::parse('24 0 12'))->toEqual(new Insets(24, 0, 12, 0))
        ->and(Insets::parse('0 24 24 24'))->toEqual(new Insets(0, 24, 24, 24));

    expect(Corners::parse('8'))->toEqual(new Corners(8, 8, 8, 8))
        ->and(Corners::parse('0 0 14 14'))->toEqual(new Corners(0, 0, 14, 14));

    expect(fn() => Insets::parse('1 2 3 4 5'))->toThrow(InvalidArgumentException::class);
    expect(fn() => Corners::parse('-2'))->toThrow(InvalidArgumentException::class);
});

it('parses Border, FontSpec, TextAlign, Cursor, and Transition and rejects invalid forms', function () {
    $border = Border::parse('1 #3A3A3C');
    expect($border->width)->toBe(1)
        ->and($border->color->equals(Color::hex('#3A3A3C')))->toBeTrue();

    expect(FontSpec::parse('13'))->toEqual(new FontSpec(13.0, FontWeight::REGULAR))
        ->and(FontSpec::parse('28 bold'))->toEqual(new FontSpec(28.0, FontWeight::BOLD))
        ->and(FontSpec::parse('15 semibold'))->toEqual(new FontSpec(15.0, FontWeight::SEMIBOLD));

    expect(TextAlign::parse('right'))->toBe(TextAlign::RIGHT)
        ->and(Cursor::parse('pointer'))->toBe(Cursor::POINTER)
        ->and(Cursor::parse('text'))->toBe(Cursor::TEXT)
        ->and(Cursor::parse('resize-horizontal'))->toBe(Cursor::RESIZE_HORIZONTAL)
        ->and(Cursor::parse('resize-vertical'))->toBe(Cursor::RESIZE_VERTICAL)
        ->and(Cursor::parse('not-allowed'))->toBe(Cursor::NOT_ALLOWED);

    expect(Transition::parse('slide-down'))->toEqual(new Transition(TKTransition::SLIDE_DOWN, 0.25))
        ->and(Transition::parse('fade 0.5'))->toEqual(new Transition(TKTransition::FADE, 0.5))
        ->and(Transition::parse([TKTransition::MOVE_RIGHT, 0.3]))->toEqual(new Transition(TKTransition::MOVE_RIGHT, 0.3));

    expect(fn() => Border::parse('bad'))->toThrow(InvalidArgumentException::class);
    expect(fn() => FontSpec::parse('14 ultra'))->toThrow(InvalidArgumentException::class);
    expect(fn() => TextAlign::parse('justify'))->toThrow(InvalidArgumentException::class);
    expect(fn() => Cursor::parse('crosshair'))->toThrow(InvalidArgumentException::class, 'expected default, pointer, text, resize-horizontal, resize-vertical or not-allowed');
    expect(fn() => Transition::parse('spin'))->toThrow(InvalidArgumentException::class);
});

it('compares and overlays Style immutably', function () {
    $a = Style::empty()->withFill(Fill::HORIZONTAL)->withBackground(Color::hex('#111111'));
    $b = Style::empty()->withFill(Fill::HORIZONTAL)->withBackground(Color::hex('#111111'));
    $c = $a->overlay(Style::empty()->withBackground(Color::hex('#3A3A3C')));

    expect($a->equals($b))->toBeTrue()
        ->and($a->equals($c))->toBeFalse()
        ->and($c->fill)->toBe(Fill::HORIZONTAL)
        ->and($c->background->toHex())->toBe('#3A3A3C');
});
