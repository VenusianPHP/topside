<?php

namespace Surface\Contracts\Input;

use RuntimeException;

/**
 * A fault in the code calling Input, never a refusal of a library or a device: those are logged.
 */
class InputException extends RuntimeException
{
}
