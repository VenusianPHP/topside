<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\UI\TKVideo as VideoContract;
use Surface\Contracts\Toolkits\Mail\Views\VideoEnded;
use Surface\Contracts\Toolkits\Mail\Views\VideoFailed;
use Surface\Contracts\Toolkits\Mail\Views\VideoPaused;
use Surface\Contracts\Toolkits\Mail\Views\VideoPlaying;

abstract class TKVideo extends TKMedia implements VideoContract
{
    protected function playingMail(): object
    {
        return new VideoPlaying($this->kit->name(), $this->path(), $this->uuid());
    }

    protected function pausedMail(): object
    {
        return new VideoPaused($this->kit->name(), $this->path(), $this->uuid());
    }

    protected function endedMail(): object
    {
        return new VideoEnded($this->kit->name(), $this->path(), $this->uuid());
    }

    protected function failedMail(string $error): object
    {
        return new VideoFailed($this->kit->name(), $this->path(), $this->uuid(), $error);
    }
}
