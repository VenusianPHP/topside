<?php

namespace Surface\Core\Console;

use Voyager\Console\GeneratorCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'make:middleware')]
class MiddlewareMakeCommand extends GeneratorCommand
{
    protected ?string $name = 'make:middleware';

    protected string $description = 'Create a new navigation route middleware class';

    protected ?string $type = 'Middleware';

    protected function getStub(): string
    {
        return $this->resolveStubPath('/stubs/middleware.stub');
    }

    protected function resolveStubPath(string $stub): string
    {
        return file_exists($customPath = $this->venusian->basePath(trim($stub, '/')))
            ? $customPath
            : __DIR__.$stub;
    }

    protected function getDefaultNamespace(string $rootNamespace): string
    {
        return $rootNamespace.'\Main\Middleware';
    }

    protected function getOptions(): array
    {
        return [
            ['force', 'f', InputOption::VALUE_NONE, 'Create the class even if the middleware already exists'],
        ];
    }
}
