<?php

namespace Surface\Contracts\Toolkits\Exceptions;

final class UnregisteredPrimitiveException extends ToolkitException
{
    public function __construct(
        public readonly string $toolkit,
        public readonly string $contract,
    ) {
        parent::__construct("Toolkit [{$toolkit}] has no primitive registered for [{$contract}].");
    }
}
