<?php

namespace Surface\Contracts\Drawing;

/**
 * What a native handle's address points at. These are the handles window libraries hand out on macOS
 * and Linux.
 */
enum NativeHandleKind
{
    /** an NSWindow */
    case COCOA_WINDOW;

    /** an NSView */
    case COCOA_VIEW;

    /** a CALayer */
    case COCOA_LAYER;

    /** an X11 Window id; the display is the Display* */
    case X11_WINDOW;

    /** a wl_surface*; the display is the wl_display* */
    case WAYLAND_SURFACE;
}
