<?php

namespace Surface\Contracts\Toolkits\Mail\Windows;

/**
 * A dialog that holds a view was answered: with what its view gave, or as cancelled, and then $answer is
 * null. A view may also answer null, so $cancelled is what tells.
 */
final readonly class DialogAnswered
{
    public function __construct(
        public string $window,
        public bool $cancelled,
        public mixed $answer = null,
    ) {}
}
