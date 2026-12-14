<?php

namespace Surface\Contracts\Toolkits\Menus;

enum StandardKind: string
{
    case ABOUT = 'about';
    case PREFERENCES = 'preferences';
    case QUIT = 'quit';

    case HIDE = 'hide';
    case HIDE_OTHERS = 'hide-others';
    case SHOW_ALL = 'show-all';

    case MINIMIZE = 'minimize';
    case ZOOM = 'zoom';
    case CLOSE_WINDOW = 'close-window';
    case FULLSCREEN = 'fullscreen';

    case UNDO = 'undo';
    case REDO = 'redo';
    case CUT = 'cut';
    case COPY = 'copy';
    case PASTE = 'paste';
    case PASTE_AND_MATCH_STYLE = 'paste-and-match-style';
    case SELECT_ALL = 'select-all';

    public function isMacOnly(): bool
    {
        return in_array($this, [
            self::HIDE,
            self::HIDE_OTHERS,
            self::SHOW_ALL,
            self::ZOOM,
            self::PASTE_AND_MATCH_STYLE,
        ], true);
    }

    /**
     * The shortcut an item of this kind has unless it is given another, as a Shortcut spec; null for none.
     *
     * Only Quit has one. An item here posts mail when chosen and does nothing natively, so a default
     * on Cut, Copy or Paste would take those keys away from the text fields that already answer them.
     */
    public function defaultShortcut(): ?string
    {
        return match ($this) {
            self::QUIT => 'Primary+Q',
            default => null,
        };
    }

    public function defaultLabel(): string
    {
        return match ($this) {
            self::ABOUT => 'About',
            self::PREFERENCES => 'Settings',
            self::QUIT => 'Quit',
            self::HIDE => 'Hide',
            self::HIDE_OTHERS => 'Hide Others',
            self::SHOW_ALL => 'Show All',
            self::MINIMIZE => 'Minimize',
            self::ZOOM => 'Zoom',
            self::CLOSE_WINDOW => 'Close Window',
            self::FULLSCREEN => 'Toggle Full Screen',
            self::UNDO => 'Undo',
            self::REDO => 'Redo',
            self::CUT => 'Cut',
            self::COPY => 'Copy',
            self::PASTE => 'Paste',
            self::PASTE_AND_MATCH_STYLE => 'Paste and Match Style',
            self::SELECT_ALL => 'Select All',
        };
    }
}
