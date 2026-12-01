<?php

namespace Venusian\Topside\Tests\Fakes\Graphics;

use Surface\Contracts\Graphics\Group;
use Surface\Contracts\Graphics\Picture;
use Surface\Contracts\Graphics\SceneReader;
use Surface\Contracts\NutsAndBolts\Matrix;
use Surface\Contracts\NutsAndBolts\Outline;

/** A scene reader that writes down what it is given: 'enter', 'leave' or 'picture', and the node. */
class LogSceneReader implements SceneReader
{
    /** @var list<array{string, Group|Picture}> */
    public array $log = [];

    /** @var list<array{Group, ?Matrix, ?Outline, float}> What each group entered said of itself, through the contract. */
    public array $settings = [];

    public function enter(Group $group): void
    {
        $this->settings[] = [$group, $group->transform(), $group->clip(), $group->opacity()];
        $this->log[] = ['enter', $group];
    }

    public function leave(Group $group): void
    {
        $this->log[] = ['leave', $group];
    }

    public function picture(Picture $picture): void
    {
        $this->log[] = ['picture', $picture];
    }
}
