<?php

namespace Venusian\Topside\Tests\Fixtures\Input;

use Surface\Contracts\Input\Key;
use Surface\Contracts\Input\Modifiers;
use Voyager\IOPools\Waiter\Wakes\Readable;
use Surface\Contracts\Input\WakesOnDescriptors;

/**
 * A driver that reads a device through a descriptor, as evdev does: one end of a socket pair stands in
 * for the device's node. Each byte written to the other end is a letter key going down on the sinks it
 * watches.
 */
class TestWakingInputDriver extends TestInputDriver implements WakesOnDescriptors
{
    /** @var resource the end the driver reads */
    public mixed $device;

    /** @var resource the end a test writes to */
    public mixed $writer;

    public int $rescans = 0;

    public function __construct()
    {
        [$this->device, $this->writer] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        stream_set_blocking($this->device, false);
    }

    public function wakes(): array
    {
        return [new Readable($this->device)];
    }

    public function woke(array $fired): void
    {
        foreach(str_split((string) fread($this->device, 64)) as $letter)
        {
            $key = Key::tryFrom('Key'.strtoupper($letter));

            foreach($key ? $this->keyboards : [] as $sink)
            {
                $sink->key($key, true, new Modifiers());
            }
        }
    }

    public function rescan(): void
    {
        $this->rescans++;
    }
}
