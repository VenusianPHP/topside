<?php

namespace Surface\Media\Decoding;

use Throwable;
use parallel\Future;
use parallel\Runtime;
use Surface\Contracts\Media\DecodesMedia;

/**
 * Runs the decoder on an ext-parallel thread of its own, which is made there and stays there. The
 * player is turned every few milliseconds while it plays, so it asks whether the thread is done and
 * the thread has nobody to wake.
 */
class ThreadDecodingWorker implements DecodingWorker
{
    /** The decoder this thread works with; only ever set on the thread. */
    private static ?DecodingSide $side = null;

    /** @var list<array{Runtime, Future, list<object>}> threads let go of, with the memory they may be writing to */
    private static array $retired = [];

    private readonly Runtime $runtime;

    private ?Future $future = null;

    /**
     * @param class-string<DecodesMedia> $decoder
     */
    public function __construct(
        private readonly string $decoder,
        string $autoload_path,
    ) {
        self::sweep();
        $this->runtime = new Runtime($autoload_path);
    }

    /**
     * Runs on the thread.
     *
     * @param class-string<DecodesMedia> $decoder
     * @param array<string, mixed> $command
     * @return array<string, mixed>
     */
    public static function serve(string $decoder, array $command): array
    {
        self::$side ??= new DecodingSide(new $decoder());

        return self::$side->handle($command);
    }

    /**
     * Lets go of the threads that are done since they were retired.
     *
     * @param bool $wait whether to wait for those that are not
     */
    public static function sweep(bool $wait = false): void
    {
        foreach (self::$retired as $key => [$runtime, $future]) {
            if ($wait || $future->done()) {
                unset(self::$retired[$key]);
                $runtime->close();
            }
        }
    }

    public function send(array $command): void
    {
        $this->future = $this->runtime->run(
            static fn(string $decoder, array $command): array => ThreadDecodingWorker::serve($decoder, $command),
            [$this->decoder, $command],
        );
    }

    public function answer(): ?array
    {
        $results = null;

        if ($this->future?->done()) {
            try {
                $results = $this->future->value();
            } catch (Throwable $e) {
                $results = ['error' => "The decoding thread failed: {$e->getMessage()}"];
            }

            $this->future = null;
        }

        return $results;
    }

    public function busy(): bool
    {
        return !is_null($this->future);
    }

    public function pictures(): int
    {
        return 4;
    }

    public function retire(array $held): void
    {
        // The thread does one thing at a time, so this one is done after whatever it is doing.
        $this->send(['do' => 'close']);
        self::$retired[] = [$this->runtime, $this->future, $held];
        $this->future = null;
        self::sweep();
    }
}
