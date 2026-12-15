<?php

namespace Surface\Media;

use Voyager\Contracts\IOPools\LoopResources\Background;

/**
 * The poller while nothing is opening or playing. What is open is still turned, so a paused video shows
 * the picture it is moved to, and the loop is free to end.
 */
class IdleMediaPoller extends MediaPoller implements Background
{
}
