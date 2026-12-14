<?php

namespace Surface\Painting\Testing;

/**
 * A log for a painter under test: it keeps each warning, so a scene's fallback can be checked against
 * what its painter said.
 */
final class SceneLog
{
    /** @var list<string> */
    private array $warnings = [];

    /**
     * @param array<string, mixed> $context
     */
    public function warning(string $message, array $context = []): void
    {
        $this->warnings[] = $message;
    }

    /**
     * @return list<string>
     */
    public function warnings(): array
    {
        return $this->warnings;
    }

    public function logged(string $text): bool
    {
        $results = false;

        foreach ($this->warnings as $warning) {
            if (str_contains($warning, $text)) {
                $results = true;
                break;
            }
        }

        return $results;
    }

    public function clear(): void
    {
        $this->warnings = [];
    }
}
