<?php

namespace Surface\Toolkits\UI\Concerns;

/**
 * For a field a person types in whose view hands its text back as its value. The view hears of a text a turn or
 * more after it was typed, and by then the person may have typed on: what comes back is the text of a few keys
 * ago. Shown, it would take away the keys since and move the caret.
 */
trait RunsAheadOfItsView
{
    /** @var list<string> the texts a person typed that the view has not handed back yet, in order */
    private array $typed = [];

    /**
     * Keeps a text the library reported, when a person typed it, until the view hands it back.
     */
    private function typedOn(string $text): void
    {
        if (!$this->isQuiet()) {
            // A view that hands nothing back is not waited for without end.
            $this->typed = [...array_slice($this->typed, -63), $text];
        }
    }

    /**
     * Whether a value the view gives is a text the person has typed on from. Each is taken so once.
     */
    private function isBehind(string $value): bool
    {
        $at = array_search($value, $this->typed, true);
        $isBehind = $at !== false && $at < count($this->typed) - 1;

        // Those before it come back no more. Any other value is the view's own, and the last is where the field is.
        $this->typed = $isBehind ? array_slice($this->typed, $at + 1) : [];

        return $isBehind;
    }
}
