<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\UI\TKAudio as AudioContract;
use Surface\Contracts\Toolkits\Mail\Views\AudioEnded;
use Surface\Contracts\Toolkits\Mail\Views\AudioFailed;
use Surface\Contracts\Toolkits\Mail\Views\AudioPaused;
use Surface\Contracts\Toolkits\Mail\Views\AudioPlaying;

abstract class TKAudio extends TKMedia implements AudioContract
{
    protected function playingMail(): object
    {
        return new AudioPlaying($this->kit->name(), $this->path(), $this->uuid());
    }

    protected function pausedMail(): object
    {
        return new AudioPaused($this->kit->name(), $this->path(), $this->uuid());
    }

    protected function endedMail(): object
    {
        return new AudioEnded($this->kit->name(), $this->path(), $this->uuid());
    }

    protected function failedMail(string $error): object
    {
        return new AudioFailed($this->kit->name(), $this->path(), $this->uuid(), $error);
    }
}
