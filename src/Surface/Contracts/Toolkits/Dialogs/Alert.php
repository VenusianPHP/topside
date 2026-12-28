<?php

namespace Surface\Contracts\Toolkits\Dialogs;

final readonly class Alert
{
    /**
     * @param list<string> $buttons
     * @param int $destructive the button whose answer loses something, by its place, or -1 for none. A toolkit
     *                         that shows such a button apart does so.
     */
    public function __construct(
        public string $message,
        public string $detail = '',
        public array $buttons = ['OK'],
        public int $default = 0,
        public int $cancel = -1,
        public AlertStyle $style = AlertStyle::INFORMATION,
        public int $destructive = -1,
    ) {}
}
