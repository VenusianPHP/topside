<?php

namespace Surface\Toolkits\Navigation;

final readonly class Visit
{
    /**
     * @param array<array-key, mixed> $args
     */
    public function __construct(
        public string $name,
        public array $args,
        public Navigator $navigator,
    ) {}
}
