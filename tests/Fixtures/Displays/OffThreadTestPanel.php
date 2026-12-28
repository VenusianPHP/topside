<?php

namespace Venusian\Topside\Tests\Fixtures\Displays;

use Throwable;
use GuzzleHttp\Promise\Utils;
use Voyager\Contracts\IOPools\Loop;
use Voyager\Contracts\IOPools\Promise;
use GeneralPurposeIO\Contracts\IntegratedCircuits\PanelLayout;
use GeneralPurposeIO\Contracts\IntegratedCircuits\TransmitsOffThread;

/**
 * A panel on no bus that is sent pixels off the calling thread: each send is kept with the bytes its
 * spans held when it was queued, and waits until the test has its worker deliver or refuse it.
 */
class OffThreadTestPanel extends TestPanel implements TransmitsOffThread
{
    /** @var list<array{window: array{int, int, int, int}, spans: list<array{int, int}>, bytes: string}> */
    public array $queued = [];

    /** @var list<Promise> the sends no worker has finished, oldest first */
    public array $owed = [];

    public bool $can = true;

    public function __construct(
        private readonly Loop $loop,
        int $width = 8,
        int $height = 16,
        PanelLayout $layout = PanelLayout::RGB565_HIGH_BYTE_FIRST,
    ) {
        parent::__construct($width, $height, $layout);
    }

    public function transmitsOffThread(): bool
    {
        return $this->can;
    }

    public function transmitFromOffThread(int $origin_x, int $origin_y, array $spans, ?int $frame_width = null, ?int $frame_height = null): Promise
    {
        $this->queued[] = [
            'window' => [$origin_x, $origin_y, $frame_width, $frame_height],
            'spans' => $spans,
            'bytes' => implode('', array_map(fn (array $span): string => $this->bytesAt($span[0], $span[1]), $spans)),
        ];

        return $this->owed[] = $this->loop->promise();
    }

    /** The worker delivers the oldest send, and whoever waited on it hears at once. */
    public function deliver(): void
    {
        array_shift($this->owed)->resolve(null);
        Utils::queue()->run();
    }

    /** The worker could not deliver the oldest send. */
    public function refuse(Throwable $why): void
    {
        array_shift($this->owed)->reject($why);
        Utils::queue()->run();
    }

    /** The bytes at an address anywhere in this process: copied to memory ext-posi made, which it reads. */
    private function bytesAt(int $address, int $length): string
    {
        $copy = posi_mem_alloc($length);
        memcpy($copy, $address, $length);
        $bytes = posi_mem_read($copy, $length);
        posi_mem_free($copy);

        return $bytes;
    }
}
