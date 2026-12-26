<?php

namespace Surface\Contracts\Toolkits\UI;

/**
 * What a person asked of text with the keyboard, as the system's own key bindings translated it. The first
 * four come with a TextMotion that says where to; the rest stand alone.
 */
enum TextCommand: string
{
    /** Move the caret there and drop the selection. */
    case MOVE = 'move';

    /** Move the caret's end of the selection there. */
    case SELECT = 'select';

    /** Delete the selection, or, with none, from the caret to there. */
    case DELETE = 'delete';

    /** Scroll there and leave the caret where it is. */
    case SCROLL = 'scroll';

    /** Return: a new line, or whatever Return means where the text is. */
    case NEW_LINE = 'new-line';

    /** A break in the text, even where Return means something else. */
    case LINE_BREAK = 'line-break';

    case TAB = 'tab';
    case BACK_TAB = 'back-tab';

    /** Escape, or the system's equal. */
    case CANCEL = 'cancel';

    case SELECT_ALL = 'select-all';
    case CUT = 'cut';
    case COPY = 'copy';
    case PASTE = 'paste';
    case UNDO = 'undo';
    case REDO = 'redo';

    /** Swap the characters on either side of the caret. */
    case TRANSPOSE = 'transpose';
}
