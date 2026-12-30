<?php

namespace Surface\Painting\Shading;

use Closure;
use Throwable;
use Voyager\Contracts\IOPools\Promise;

/**
 * A promise a painter's library settles, on a painting side that has no event loop. Asked whether it
 * settled, it looks at the library and returns. wait() waits for the library, where the painter runs.
 */
final class ReadBack implements Promise
{
    private bool $settled = false;

    private bool $fulfilled = false;

    private mixed $value = null;

    private ?Throwable $reason = null;

    /** @var list<Closure(): void> */
    private array $after = [];

    /**
     * @param Closure(bool): void $look asks the library whether its work is done, waiting for it when
     *        handed true, and settles what is
     */
    public function __construct(
        private readonly Closure $look,
    ) {}

    public static function of(mixed $value): self
    {
        $results = new self(static function (bool $waits): void {});
        $results->resolve($value);

        return $results;
    }

    public function then(callable $callable, ?callable $on_rejected = null): Promise
    {
        $results = new self($this->look);
        $settle = function () use ($results, $callable, $on_rejected): void {
            $chosen = $this->fulfilled ? $callable : $on_rejected;

            if (is_null($chosen)) {
                $results->reject($this->reason);

                return;
            }

            try {
                $results->resolve($chosen($this->fulfilled ? $this->value : $this->reason));
            } catch (Throwable $e) {
                $results->reject($e);
            }
        };

        if ($this->settled) {
            $settle();
        } else {
            $this->after[] = $settle;
        }

        return $results;
    }

    public function error(callable $callable): Promise
    {
        return $this->then(static fn (mixed $value) => $value, $callable);
    }

    public function finally(callable $callable): Promise
    {
        return $this->then(
            static function (mixed $value) use ($callable): mixed {
                $callable();

                return $value;
            },
            static function (Throwable $reason) use ($callable): never {
                $callable();

                throw $reason;
            },
        );
    }

    public function wait(): mixed
    {
        if (!$this->settled) {
            ($this->look)(true);
        }

        if (!$this->fulfilled) {
            throw $this->reason ?? new \LogicException('Nothing the painter was asked for settles this promise.');
        }

        return $this->value;
    }

    public function resolve(mixed $value): void
    {
        if ($value instanceof Promise) {
            $value->then($this->resolve(...), $this->reject(...));
        } elseif (!$this->settled) {
            [$this->settled, $this->fulfilled, $this->value] = [true, true, $value];
            $this->tell();
        }
    }

    public function reject(Throwable $reason): void
    {
        if (!$this->settled) {
            [$this->settled, $this->reason] = [true, $reason];
            $this->tell();
        }
    }

    public function settled(): bool
    {
        if (!$this->settled) {
            ($this->look)(false);
        }

        return $this->settled;
    }

    public function fulfilled(): bool
    {
        return $this->settled() && $this->fulfilled;
    }

    public function rejected(): bool
    {
        return $this->settled() && !$this->fulfilled;
    }

    private function tell(): void
    {
        [$after, $this->after] = [$this->after, []];

        foreach ($after as $settle) {
            $settle();
        }
    }
}
