<?php

namespace Surface\Contracts\Toolkits\Dialogs;

/**
 * What an open dialog is asked for: one file the user picks, unless $choose asks for folders or either,
 * or $several for as many as they like. $title is said in the dialog, $folder is where it starts, and
 * $extensions are the kinds of file that can be picked, without their dots ("json", "csv"); with none,
 * any file can be. Extensions say nothing of folders.
 */
final readonly class OpenRequest
{
    /**
     * @param list<string> $extensions
     */
    public function __construct(
        public ?string $title = null,
        public ?string $folder = null,
        public array $extensions = [],
        public OpenKind $choose = OpenKind::FILES,
        public bool $several = false,
    ) {}
}
