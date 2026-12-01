<?php

namespace Surface\Core\Kernel;

use Voyager\Core\ApplicationKernel;

abstract class TargetOutputApplication extends ApplicationKernel
{
    protected array $surface_bootstrappers = [];

    public function bootstrappers(): array
    {
        return [
            ...$this->bootstrappers,
            ...$this->surface_bootstrappers,
            ...$this->app_bootstrappers,
        ];
    }

    protected function run(): int
    {
        try {
            return parent::run();
        } finally {
            $this->released();
        }
    }

    protected function startup(): void {}

    protected function released(): void {}

    protected function shutdown(): void {}

    protected function activate(): void {}
}