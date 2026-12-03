<?php

namespace Venusian\Topside\Tests\Fakes\Windows;

use stdClass;
use ArrayObject;

/**
 * A staged window with a place to lend: in two forms, each its own object made once. It records the form asked for at
 * every lend, as a window whose library has to hear each one would.
 */
class FakeLendingWindow extends FakeStagedWindow
{
    /** @var list<class-string> every form it was asked for, in order */
    public array $asked = [];

    /** @var array<class-string, object> */
    private array $places = [];

    protected function readLends(): array
    {
        return [stdClass::class, ArrayObject::class];
    }

    protected function lendPlace(string $form): object
    {
        $this->asked[] = $form;

        return $this->places[$form] ??= new $form();
    }
}
