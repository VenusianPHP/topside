<?php

namespace Surface\Contracts\Drawing\Commands;

/**
 * Whether a command buffer is still accepting commands or is sealed for replay.
 */
enum BufferStatus: string
{
    case RECORDING = 'recording';
    case FINISHED = 'finished';
}
