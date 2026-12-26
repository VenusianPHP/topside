<?php

namespace Surface\Toolkits;

use Surface\Contracts\Toolkits\Clipboard;

/**
 * The clipboard a view is given: its toolkit's, with what cannot be done refused and logged. The text
 * itself is never logged, since it can be anything a person copies.
 */
class ToolkitClipboard implements Clipboard
{
    public function __construct(
        protected ToolkitLibraryConnectionBridge $bridge,
    ) {}

    public function writeText(string $text): bool
    {
        // Checked first, so that what the person had on the clipboard is not lost to a write that fails.
        if (preg_match('//u', $text) !== 1) {
            $this->bridge->logFailure("Toolkit [{$this->bridge->toolkit()}] put no text on the clipboard: it is not UTF-8.");

            return false;
        }

        $clipboard = $this->clipboard();

        if (is_null($clipboard)) {
            return false;
        }

        if (!$clipboard->writeText($text)) {
            $this->bridge->logFailure("Toolkit [{$this->bridge->toolkit()}] put no text on the clipboard: its library refused it.");

            return false;
        }

        return true;
    }

    public function readText(): ?string
    {
        return $this->clipboard()?->readText();
    }

    protected function clipboard(): ?Clipboard
    {
        $clipboard = $this->bridge->api()->clipboard();

        if (is_null($clipboard)) {
            $this->bridge->logFailureOnce("Toolkit [{$this->bridge->toolkit()}] has no clipboard: nothing is copied or pasted.");
        }

        return $clipboard;
    }
}
