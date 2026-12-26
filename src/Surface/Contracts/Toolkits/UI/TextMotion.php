<?php

namespace Surface\Contracts\Toolkits\UI;

/**
 * Where a TextCommand goes from the caret. Left and right are as things are on screen; backward and forward,
 * start and end follow the reading order, which is the other way around in text that runs right to left.
 */
enum TextMotion: string
{
    case LEFT = 'left';
    case RIGHT = 'right';
    case WORD_LEFT = 'word-left';
    case WORD_RIGHT = 'word-right';
    case LINE_LEFT = 'line-left';
    case LINE_RIGHT = 'line-right';

    case BACKWARD = 'backward';
    case FORWARD = 'forward';
    case WORD_BACKWARD = 'word-backward';
    case WORD_FORWARD = 'word-forward';
    case LINE_START = 'line-start';
    case LINE_END = 'line-end';

    case UP = 'up';
    case DOWN = 'down';
    case PAGE_UP = 'page-up';
    case PAGE_DOWN = 'page-down';

    case PARAGRAPH_START = 'paragraph-start';
    case PARAGRAPH_END = 'paragraph-end';

    /** The start of this paragraph, or of the one before when the caret is at it already. */
    case PARAGRAPH_BACKWARD = 'paragraph-backward';

    /** The end of this paragraph, or of the next one when the caret is at it already. */
    case PARAGRAPH_FORWARD = 'paragraph-forward';

    case DOCUMENT_START = 'document-start';
    case DOCUMENT_END = 'document-end';
}
