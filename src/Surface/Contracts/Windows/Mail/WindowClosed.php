<?php

namespace Surface\Contracts\Windows\Mail;

use Voyager\Contracts\Signals\NamedSignal;

/** A staged window is gone: closed by the application or by its library. */
readonly class WindowClosed implements NamedSignal
{
    public function __construct(
        public string $title
    ) {}

    public function name(): string
    {
        return "windows.closed.{$this->title}";
    }
}
