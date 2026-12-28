<?php

namespace Surface\Toolkits;

use Surface\Contracts\Toolkits\Trash;

/**
 * The trash a view is given: its toolkit's, with what cannot be done refused and logged. A path is never
 * logged, since it can name anything a person keeps.
 */
class ToolkitTrash implements Trash
{
    public function __construct(
        protected ToolkitLibraryConnectionBridge $bridge,
    ) {}

    public function available(): bool
    {
        return !is_null($this->bridge->api()->trash());
    }

    public function put(string $path): ?string
    {
        $trash = $this->bridge->api()->trash();

        if (is_null($trash)) {
            $this->bridge->logFailureOnce("Toolkit [{$this->bridge->toolkit()}] has no trash: nothing is moved there.");

            return 'There is no trash to move it to.';
        }

        // Checked first: a relative path would be taken from wherever the process happens to stand.
        if (!str_starts_with($path, '/')) {
            $this->bridge->logFailure("Toolkit [{$this->bridge->toolkit()}] moved nothing to the trash: the path is not an absolute one.");

            return 'Its path is not an absolute one.';
        }

        return $trash->put($path);
    }
}
