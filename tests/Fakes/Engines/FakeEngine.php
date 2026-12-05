<?php

namespace Venusian\Topside\Tests\Fakes\Engines;

use Closure;
use Surface\Engines\FrameRequest;
use Surface\Engines\FrameResponse;
use Surface\Contracts\Engines\Frame;
use Surface\Contracts\Engines\FrameHolds;
use Surface\Contracts\Engines\Capability;
use Surface\Contracts\Engines\EngineCapability;
use Surface\Contracts\Engines\FrameOutcome;
use Surface\Engines\RenderingEngineAdapter;
use Surface\Contracts\Engines\DrawingSurface;
use Surface\Contracts\Engines\EngineException;

/**
 * A driver that draws nothing. It answers each request with its frame, drawn, unless $execute answers instead, counts
 * its calls, and records what each request it was handed said the frame holds.
 */
class FakeEngine extends RenderingEngineAdapter
{
    public static bool $installed = true;

    public int $executed = 0;

    /** @var list<FrameHolds> */
    public array $holds = [];

    /** @var list<class-string> the lent forms it takes; none unless a test says so */
    public array $takes = [];

    /**
     * @param list<class-string> $gives
     * @param Closure(FrameRequest): FrameResponse|null $execute
     */
    public function __construct(
        public array $gives = [FakeFrame::class],
        public ?Closure $execute = null,
    ) {
        $this->validateInstallation();
    }

    public function name(): string
    {
        return 'fake';
    }

    public function supports(Capability $capability): bool
    {
        return false;
    }

    public function gives(): array
    {
        return $this->gives;
    }

    public function takes(): array
    {
        return $this->takes;
    }

    public function draws(): array
    {
        return [];
    }

    public function makes(): array
    {
        return [];
    }

    public function frame(DrawingSurface $surface): Frame
    {
        [$width, $height] = $surface->size();

        return new FakeFrame($this->gives, $width, $height);
    }

    public function execute(FrameRequest $request): FrameResponse
    {
        $this->executed++;
        $this->holds[] = $request->holds;
        if (! is_null($this->execute)) {
            return ($this->execute)($request);
        }

        return new FrameResponse($request->frame, FrameOutcome::DRAWN, [], []);
    }

    /** Misses $capability, as a driver does on a list that uses it. */
    public function miss(EngineCapability $capability): void
    {
        $this->missed($capability);
    }

    protected function validateInstallation(): void
    {
        if (! self::$installed) {
            throw new EngineException('The fake engine is not installed.');
        }
    }
}
