<?php

namespace Surface\Contracts\Toolkits\Dialogs;

final readonly class Alert
{
    /**
     * @param list<string> $buttons
     */
    public function __construct(
        public string $message,
        public string $detail = '',
        public array $buttons = ['OK'],
        public int $default = 0,
        public int $cancel = -1,
        public AlertStyle $style = AlertStyle::INFORMATION,
    ) {}
}
