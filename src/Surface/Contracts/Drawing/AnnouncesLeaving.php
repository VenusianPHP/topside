<?php

namespace Surface\Contracts\Drawing;

use Closure;
use Voyager\Contracts\IOPools\Promise;

/**
 * A surface that tells whoever draws on it that it is about to lose what backs it: its window is
 * closing. A painter prepared on the surface by its native handle holds something made on that
 * handle, and has to let it go before the host destroys it.
 */
interface AnnouncesLeaving
{
    /**
     * Registers what to do when the surface is about to lose its backing.
     *
     * @param Closure(): ?Promise $leave lets go of what was made on the surface's handle; answers a
     *                                   promise that settles when that is done, or null when it is
     *                                   done as the closure returns
     * @return Closure(): void takes the registration back
     */
    public function onLeaving(Closure $leave): Closure;

    /**
     * Tells everyone registered, once each, in the order they registered, and forgets them. From
     * this call until the surface is next attached, reshaped or detached, drawable() is false.
     *
     * @return list<Promise> the promises of those not done yet; empty when everyone is
     */
    public function leaving(): array;
}
