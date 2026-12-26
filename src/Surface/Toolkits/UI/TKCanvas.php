<?php

namespace Surface\Toolkits\UI;

use Closure;
use InvalidArgumentException;
use Surface\Contracts\Input\Key;
use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Input\PointerButton;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\OutputsPixels;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Drawing\SurfaceBacking;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Toolkits\ToolkitLibraryConnectionBridge;
use Surface\Contracts\Toolkits\UI\TextMotion;
use Surface\Contracts\Toolkits\UI\TextCommand;
use Surface\Contracts\Toolkits\UI\CanvasEvent;
use Surface\Contracts\Toolkits\UI\CanvasCursor;
use Surface\Contracts\Toolkits\UI\CanvasTooltip;
use Surface\Contracts\Toolkits\Mail\Views\CanvasLeft;
use Surface\Contracts\Toolkits\Mail\Views\CanvasMoved;
use Surface\Contracts\Toolkits\Mail\Views\CanvasBlurred;
use Surface\Contracts\Toolkits\Mail\Views\CanvasFocused;
use Surface\Contracts\Toolkits\Mail\Views\CanvasEntered;
use Surface\Contracts\Toolkits\Mail\Views\CanvasPressed;
use Surface\Contracts\Toolkits\Mail\Views\CanvasResized;
use Surface\Contracts\Toolkits\Mail\Views\CanvasReleased;
use Surface\Contracts\Toolkits\Mail\Views\CanvasScrolled;
use Surface\Contracts\Toolkits\Mail\Views\CanvasAttached;
use Surface\Contracts\Toolkits\Mail\Views\CanvasCommanded;
use Surface\Contracts\Toolkits\Mail\Views\CanvasKeyPressed;
use Surface\Contracts\Toolkits\Mail\Views\CanvasKeyReleased;
use Surface\Contracts\Toolkits\Mail\Views\CanvasTextEntered;
use Surface\Contracts\Toolkits\UI\TKCanvas as CanvasContract;
use Surface\Contracts\Drawing\StateMachines\AttachmentStatus;

/**
 * A widget that hosts a drawing surface. This class keeps the books, as Surface\Windowing\Window does
 * for a stage: the surface claimed when the canvas is built, attached once the widget is in a window,
 * kept in line with the widget every turn, and let go when the canvas is removed. A toolkit's canvas
 * makes the widget to suit the surface, and answers unsuited(), realized(), measure() and back() from
 * its library.
 *
 * It also keeps what a pointer does on the canvas in order: a toolkit's canvas hands each event its
 * library reports to pointerPressed() and the calls beside it, and takes up applyListening(),
 * applyCursors() and applyTooltips() where its library can.
 *
 * The keyboard is kept the same way: a toolkit's canvas says when its widget takes or gives up the focus
 * with focusChanged(), hands on keys, text and commands with keyPressed() and the calls beside it, and takes
 * up applyFocusable() and applyFocus() where its library can.
 */
abstract class TKCanvas extends TKPrimitive implements CanvasContract
{
    /**
     * The surface this canvas hosts. While the widget is being made it is the surface asked for, which
     * the canvas has not claimed yet.
     */
    protected ?DrawingSurface $surface = null;

    /**
     * Whether the library, asked once the widget was in a window, had nothing to back the surface with.
     * The surface then stays claimed and detached, and the library is not asked again.
     */
    private bool $unbacked = false;

    private ?Closure $settleHook = null;

    /** @var list<CanvasEvent> */
    private array $listening = [];

    /** @var array<string, array{button: PointerButton, clicks: int}> the buttons that went down on the canvas and are not up yet, with the click count of each press */
    private array $held = [];

    /** @var array{float, float}|null where the last pointer mail said the pointer was */
    private ?array $pointer = null;

    /** The runs of moves so far: a move replaces only a waiting move of its own run. */
    private int $moveRun = 0;

    /** @var list<CanvasCursor> the areas in force */
    private array $cursors = [];

    /** @var list<CanvasCursor> the areas as they were asked for, the ones left out among them */
    private array $askedCursors = [];

    /** @var list<CanvasTooltip> the areas in force */
    private array $tooltips = [];

    /** @var list<CanvasTooltip> the areas as they were asked for, the ones left out among them */
    private array $askedTooltips = [];

    private bool $focusable = false;

    private bool $takesTab = false;

    private bool $focused = false;

    /** The focus was asked for before the canvas was attached, and is taken as it is. */
    private bool $focusWanted = false;

    /** @var array<string, Key> the keys that went down on the canvas and are not up yet, by Key value */
    private array $heldKeys = [];

    private ?Closure $focusLostHook = null;

    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        ?DrawingSurface $surface = null,
    ) {
        $this->surface = $surface;

        parent::__construct($name, $kit, $parent);

        $this->surface = null;

        if ($surface) {
            $this->take($surface);
        }
    }

    /**
     * Why this toolkit cannot make a canvas to suit the surface, or null when it can.
     */
    abstract protected function unsuited(DrawingSurface $surface): ?string;

    /**
     * Whether the widget is in a window, so that it can be measured and its surface backed.
     */
    abstract protected function realized(): bool;

    /**
     * The widget's size in pixels and its pixels per point, read from the library.
     */
    abstract protected function measure(): SurfaceGeometry;

    /**
     * What the library gives the surface to draw through: a native handle, pixel memory, both or
     * neither. Called only once the widget is realized.
     *
     * @return SurfaceBacking|null null when the library cannot give the surface what it asks for
     */
    abstract protected function back(DrawingSurface $surface): ?SurfaceBacking;

    /**
     * Has the library report these events and no others: called each time what the canvas listens for
     * changes. A toolkit whose library reports a widget's pointer events overrides it. While a button
     * that went down on the canvas is held, its moves and its release are reported wherever the pointer
     * is: a press, a release or a move listened for needs all three from the library. So with keys: a
     * press or a release listened for needs both.
     *
     * @param list<CanvasEvent> $events
     */
    protected function applyListening(array $events): void {}

    /**
     * Gives the library the cursor areas in place of the ones before: called once the surface is
     * attached, when they change, and after a resize. A toolkit whose library has cursors overrides it,
     * cuts the areas to what shows of the canvas, and gives the inner of two nested areas its way.
     *
     * @param list<CanvasCursor> $cursors
     */
    protected function applyCursors(array $cursors): void {}

    /**
     * Gives the library the tooltip areas in place of the ones before, when applyCursors() is called. A
     * toolkit whose library has tooltips overrides it, and shows the style's tooltip only with no area.
     *
     * @param list<CanvasTooltip> $tooltips
     */
    protected function applyTooltips(array $tooltips): void {}

    /**
     * Tells the library whether the widget takes the keyboard focus from a click and from Tab: called once
     * the surface is attached, for a canvas that does, and when it changes. takesFocus() says at any moment
     * whether it takes it now.
     */
    protected function applyFocusable(bool $focusable): void {}

    /**
     * Has the library give the widget its window's keyboard focus, or take it back. A toolkit whose library
     * can overrides it.
     *
     * @return bool whether the library did
     */
    protected function applyFocus(bool $focus): bool
    {
        return false;
    }

    /**
     * A canvas takes its surface when it is built, so any other surface is refused.
     */
    public function queueSurface(DrawingSurface $surface): static
    {
        if ($surface !== $this->surface) {
            $this->logFailure("Canvas [{$this->path()}] did not queue a surface: a canvas takes its surface when it is built.");
        }

        return $this;
    }

    /**
     * A canvas holds its surface until it is removed, so this is refused while it has one.
     */
    public function unqueueSurface(): static
    {
        if ($this->surface) {
            $this->logFailure("Canvas [{$this->path()}] did not unqueue its surface: it holds it until it is removed.");
        }

        return $this;
    }

    public function drawingSurface(): ?DrawingSurface
    {
        return $this->surface;
    }

    public function drawable(): bool
    {
        return !$this->isRemoved() && ($this->surface?->drawable() ?? false);
    }

    public function showPixels(DrawingSurface $surface, PixelMemory $pixels, Rect ...$changed): bool
    {
        $refusal = match (true) {
            $this->isRemoved() => 'it has been removed',
            $surface !== $this->surface => 'the surface is not the one it hosts',
            !($this instanceof OutputsPixels) => 'its library shows no pixel memory',
            !$this->output($pixels, ...$changed) => 'its library showed nothing',
            default => null,
        };

        if ($refusal) {
            $this->logFailure("Canvas [{$this->path()}] did not show its surface's pixels: {$refusal}.");
        }

        return is_null($refusal);
    }

    public function refresh(): void
    {
        $surface = $this->surface;

        if ($this->isRemoved() || is_null($surface) || $this->unbacked || !$this->realized()) {
            return;
        }

        if ($surface->status() == AttachmentStatus::DETACHED) {
            $this->attach($surface);

            return;
        }

        $geometry = $this->measure();

        if ($geometry != $surface->geometry()) {
            $backing = $this->back($surface);

            if (is_null($backing)) {
                $this->logFailure("Canvas [{$this->path()}] lost its surface's backing on a resize: the surface keeps its geometry and has nothing to draw through.");
            }

            $surface->reshape($this, $geometry, $backing ?? new SurfaceBacking());

            $this->kit->postLatest($this->uuid(), new CanvasResized(
                $this->kit->name(), $this->path(), $this->uuid(), $geometry->width, $geometry->height, $geometry->scale,
            ));

            $this->applyAreas(cursors: $this->cursors !== [], tooltips: $this->tooltips !== []);
        }
    }

    public function listen(CanvasEvent ...$events): static
    {
        $this->guardLive();

        $events = array_values(array_filter(
            CanvasEvent::cases(),
            static fn (CanvasEvent $event): bool => in_array($event, $events, true),
        ));

        if ($events !== $this->listening) {
            $this->listening = $events;

            if (!$this->followsButtons()) {
                $this->held = [];
            }

            if (!$this->followsKeys()) {
                $this->heldKeys = [];
            }

            $this->quietly(fn () => $this->applyListening($events));
        }

        return $this;
    }

    public function listening(): array
    {
        return $this->listening;
    }

    public function setCursors(array $cursors): static
    {
        $this->guardLive();
        $this->guardAreas($cursors, CanvasCursor::class);

        // Compared with what was asked for, so a list with an area left out is not refused every render.
        if ($cursors != $this->askedCursors) {
            $this->askedCursors = $cursors;
            $this->cursors = $this->admitted($cursors, 'cursor', 'it partly overlaps another', nests: true);
            $this->applyAreas(cursors: true);
        }

        return $this;
    }

    public function cursors(): array
    {
        return $this->cursors;
    }

    public function setTooltips(array $tooltips): static
    {
        $this->guardLive();
        $this->guardAreas($tooltips, CanvasTooltip::class);

        // Areas are compared by value, their texts strictly: '1' and '1.0' are equal to PHP and read differently.
        if (($tooltips != $this->askedTooltips) || (array_column($tooltips, 'text') !== array_column($this->askedTooltips, 'text'))) {
            $this->askedTooltips = $tooltips;
            $this->tooltips = $this->admitted($tooltips, 'tooltip', 'it overlaps another', nests: false);
            $this->applyAreas(tooltips: true);
        }

        return $this;
    }

    public function tooltips(): array
    {
        return $this->tooltips;
    }

    public function setFocusable(bool $focusable): static
    {
        $this->guardLive();

        if ($focusable !== $this->focusable) {
            if (!$focusable) {
                $this->giveUpFocus();
            }

            $this->focusable = $focusable;
            $this->followWindowFocus($focusable);

            if ($this->attached()) {
                $this->quietly(fn () => $this->applyFocusable($focusable));
            }
        }

        return $this;
    }

    public function focusable(): bool
    {
        return $this->focusable;
    }

    public function setTakesTab(bool $takes): static
    {
        $this->guardLive();
        $this->takesTab = $takes;

        return $this;
    }

    public function takesTab(): bool
    {
        return $this->takesTab;
    }

    public function focus(): bool
    {
        $this->guardLive();

        $refusal = match (true) {
            $this->focused => null,
            is_null($this->surface) => 'it has no surface',
            !$this->focusable => 'it is not focusable',
            !$this->isEnabled() => 'it is disabled',
            !$this->isVisible() => 'it is hidden',
            $this->attached() && !$this->applyFocus(true) => 'its library did not give it',
            default => null,
        };

        if ($refusal) {
            $this->logFailure("Canvas [{$this->path()}] did not take the focus: {$refusal}.");
        } elseif ($this->attached()) {
            $this->focusChanged(true);
        } else {
            $this->focusWanted = true;
        }

        return is_null($refusal);
    }

    public function focused(): bool
    {
        return $this->focused;
    }

    /**
     * A disabled canvas gives up the focus and lets go of the buttons held on it. The program did it and
     * not a person, so of a pointer nothing is posted; a change of the focus always is.
     */
    public function setEnabled(bool $enabled): static
    {
        $this->guardLive();

        if (!$enabled) {
            $this->giveUpFocus();
        }

        parent::setEnabled($enabled);

        if (!$enabled) {
            $this->held = [];
        }

        return $this;
    }

    /**
     * A hidden canvas gives up the focus and lets go of the buttons held on it, as a disabled one does.
     */
    public function setVisible(bool $visible): static
    {
        $this->guardLive();

        if (!$visible) {
            $this->giveUpFocus();
        }

        parent::setVisible($visible);

        if (!$visible) {
            $this->held = [];
        }

        return $this;
    }

    public function hideAtOnce(): static
    {
        $this->guardLive();
        $this->giveUpFocus();
        parent::hideAtOnce();
        $this->held = [];

        return $this;
    }

    /**
     * Lets the surface go before the widget is destroyed, so whoever draws never holds an attached
     * surface whose handle is gone, and the next canvas can claim it.
     */
    public function remove(): void
    {
        $this->guardLive();
        $this->letGo();
        $this->held = [];
        $this->heldKeys = [];
        $this->focusWanted = false;
        $this->followWindowFocus(false);

        parent::remove();
        $this->focused = false;
    }

    /**
     * The library reports a button gone down on the canvas. Positions here and in the calls below are in
     * points from the canvas's upper-left corner, and each answers whether the canvas took the event: one
     * it did not take is the toolkit's to pass on.
     *
     * @param int $clicks 1 for a single click, 2 for the second press of a double click, and on
     */
    protected function pointerPressed(PointerButton $button, float $x, float $y, int $clicks, Modifiers $modifiers): bool
    {
        $taken = $this->takesInput() && $this->followsButtons();

        if ($taken) {
            // The library missed this button's release: it is let go of before it goes down again.
            $this->pointerReleased($button, $x, $y, $modifiers);
            $this->held[$button->value] = ['button' => $button, 'clicks' => $clicks];
            $this->report(CanvasEvent::PRESS, $x, $y, new CanvasPressed(
                $this->kit->name(), $this->path(), $this->uuid(), $x, $y, $button, $clicks, $modifiers,
            ));
        }

        return $taken;
    }

    /**
     * The library reports a button come up, anywhere. One whose press was not the canvas's is not taken.
     */
    protected function pointerReleased(PointerButton $button, float $x, float $y, Modifiers $modifiers): bool
    {
        $press = $this->held[$button->value] ?? null;

        if ($press) {
            unset($this->held[$button->value]);
            $this->report(CanvasEvent::RELEASE, $x, $y, new CanvasReleased(
                $this->kit->name(), $this->path(), $this->uuid(), $x, $y, $button, $press['clicks'], $modifiers,
            ));
        }

        return !is_null($press);
    }

    /**
     * The menu took the release of the press that opened it, so each button still held is let go of, where
     * the menu was opened.
     */
    public function contextMenuEnded(float $x, float $y): void
    {
        foreach (array_column($this->held, 'button') as $button) {
            $this->pointerReleased($button, $x, $y, new Modifiers());
        }
    }

    /**
     * The library reports the pointer moved: over the canvas, or anywhere while a button is held on it.
     */
    protected function pointerMoved(float $x, float $y, Modifiers $modifiers): bool
    {
        $listened = $this->takesInput() && $this->listensFor(CanvasEvent::MOVE);

        if ($listened && ($this->pointer !== [$x, $y])) {
            $this->pointer = [$x, $y];
            $this->postLatest("{$this->uuid()}:move:{$this->moveRun}", new CanvasMoved(
                $this->kit->name(), $this->path(), $this->uuid(), $x, $y, array_column($this->held, 'button'), $modifiers,
            ));
        }

        return $listened || ($this->held !== []);
    }

    /**
     * The library reports the pointer come over the part of the canvas that shows.
     */
    protected function pointerEntered(float $x, float $y, Modifiers $modifiers): bool
    {
        return $this->report(CanvasEvent::ENTER, $x, $y, new CanvasEntered(
            $this->kit->name(), $this->path(), $this->uuid(), $x, $y, $modifiers,
        ));
    }

    /**
     * The library reports the pointer gone off the part of the canvas that shows, a button held or not.
     */
    protected function pointerLeft(float $x, float $y, Modifiers $modifiers): bool
    {
        return $this->report(CanvasEvent::LEAVE, $x, $y, new CanvasLeft(
            $this->kit->name(), $this->path(), $this->uuid(), $x, $y, $modifiers,
        ));
    }

    /**
     * The library reports a wheel or a touchpad over the canvas. A touchpad's start and end come with no
     * distance: they are taken as the rest of the scroll is, and nothing is posted.
     *
     * @param bool $precise false for wheel notches, +y away from the person; true for points, from a
     *                      device that reports them
     */
    protected function pointerScrolled(float $dx, float $dy, bool $precise, float $x, float $y, Modifiers $modifiers): bool
    {
        if (($dx == 0.0) && ($dy == 0.0)) {
            return $this->takesInput() && $this->listensFor(CanvasEvent::SCROLL);
        }

        return $this->report(CanvasEvent::SCROLL, $x, $y, new CanvasScrolled(
            $this->kit->name(), $this->path(), $this->uuid(), $dx, $dy, $precise, $x, $y, $modifiers,
        ));
    }

    /**
     * The library reports that the widget took or gave up its window's keyboard focus. Each change is posted
     * once, whoever made it: a view draws by it, and one that heard of a change only sometimes would draw
     * the wrong state. The keys held are let go of before the focus goes.
     */
    protected function focusChanged(bool $focused): void
    {
        if (!$this->isRemoved() && ($focused !== $this->focused)) {
            if (!$focused) {
                $this->releaseKeys();
            }

            $this->focused = $focused;
            $mail = $focused ? CanvasFocused::class : CanvasBlurred::class;
            $this->reportKeyboard($focused ? CanvasEvent::FOCUS : CanvasEvent::BLUR, new $mail(
                $this->kit->name(), $this->path(), $this->uuid(),
            ));
        }
    }

    /**
     * The library reports a key gone down. As in the calls below, the answer is whether the canvas took it.
     * A library that translates keys itself is asked what the key meant after this, so that the key is
     * posted before its text or its command.
     *
     * @param bool|null $repeat whether the library says the press repeats a key held down; null from a
     *                          library that does not say, and then a press of a key already held is one
     */
    protected function keyPressed(Key $key, Modifiers $modifiers, ?bool $repeat = null): bool
    {
        $taken = $this->hearsKeyboard() && $this->followsKeys();

        if ($taken) {
            // A press is a repeat only of a key seen going down on the canvas.
            $repeated = $this->holdsKey($key) && ($repeat ?? true);
            $modifiers = $this->ownModifier($key, true, $modifiers);
            $this->heldKeys[$key->value] = $key;
            $this->reportKeyboard(CanvasEvent::KEY_PRESS, new CanvasKeyPressed(
                $this->kit->name(), $this->path(), $this->uuid(), $key, $modifiers, $repeated,
            ));
        }

        return $taken;
    }

    /**
     * The library reports a key come up. One that did not go down on the canvas is not taken.
     */
    protected function keyReleased(Key $key, Modifiers $modifiers): bool
    {
        $taken = $this->holdsKey($key);

        if ($taken) {
            unset($this->heldKeys[$key->value]);
            $this->reportKeyboard(CanvasEvent::KEY_RELEASE, new CanvasKeyReleased(
                $this->kit->name(), $this->path(), $this->uuid(), $key, $this->ownModifier($key, false, $modifiers),
            ));
        }

        return $taken;
    }

    /**
     * The library reports text a person entered, once it is finished with it. The control characters a
     * library may hand over as a key's text are no text and are left out.
     */
    protected function textCommitted(string $text): bool
    {
        $taken = $this->hearsKeyboard() && $this->listensFor(CanvasEvent::TEXT);
        $text = (string) preg_replace('/[\x{00}-\x{1F}\x{7F}-\x{9F}]/u', '', $text);

        if ($taken && ($text !== '')) {
            $this->reportKeyboard(CanvasEvent::TEXT, new CanvasTextEntered(
                $this->kit->name(), $this->path(), $this->uuid(), $text,
            ));
        }

        return $taken;
    }

    /**
     * The library reports what the system made of a key. Tab and Shift-Tab are the canvas's only while it
     * takesTab(): until then a toolkit moves the focus on and reports nothing.
     */
    protected function textCommanded(TextCommand $command, ?TextMotion $motion = null): bool
    {
        $taken = $this->hearsKeyboard() && $this->listensFor(CanvasEvent::COMMAND);

        if ($taken) {
            $this->reportKeyboard(CanvasEvent::COMMAND, new CanvasCommanded(
                $this->kit->name(), $this->path(), $this->uuid(), $command, $motion,
            ));
        }

        return $taken;
    }

    /**
     * Whether the canvas takes the focus now, were it clicked or tabbed to.
     */
    protected function takesFocus(): bool
    {
        return $this->focusable && $this->takesInput() && $this->isVisible();
    }

    /**
     * Whether a key went down on the canvas and is not up yet: for a library that says only that the
     * modifiers changed.
     */
    protected function holdsKey(Key $key): bool
    {
        return isset($this->heldKeys[$key->value]);
    }

    protected function listensFor(CanvasEvent $event): bool
    {
        return in_array($event, $this->listening, true);
    }

    /**
     * Posts what the keyboard did, when the canvas listens for it, and ends the run of moves before it, as
     * report() does for a pointer.
     */
    private function reportKeyboard(CanvasEvent $event, object $mail): void
    {
        $this->moveRun++;

        if ($this->listensFor($event)) {
            $this->post($mail);
        }
    }

    private function hearsKeyboard(): bool
    {
        return $this->focused && $this->takesFocus();
    }

    /**
     * Whether the canvas keeps the keys held on it, for whoever hears a press or a release.
     */
    private function followsKeys(): bool
    {
        return $this->listensFor(CanvasEvent::KEY_PRESS) || $this->listensFor(CanvasEvent::KEY_RELEASE);
    }

    /**
     * Lets go of every key held: the library will not report the ones that come up from here on.
     */
    private function releaseKeys(): void
    {
        foreach ($this->heldKeys as $key) {
            $this->keyReleased($key, new Modifiers());
        }
    }

    /**
     * A modifier key's own modifier is on as the key goes down, and as it comes up on only while the key on
     * the other side is held: libraries differ on whether they report the modifiers from before the key or
     * after it.
     */
    private function ownModifier(Key $key, bool $down, Modifiers $modifiers): Modifiers
    {
        $own = fn (Key $left, Key $right, bool $reported): bool => match ($key) {
            $left => $down || $this->holdsKey($right),
            $right => $down || $this->holdsKey($left),
            default => $reported,
        };

        return new Modifiers(
            $own(Key::SHIFT_LEFT, Key::SHIFT_RIGHT, $modifiers->shift),
            $own(Key::CONTROL_LEFT, Key::CONTROL_RIGHT, $modifiers->control),
            $own(Key::ALT_LEFT, Key::ALT_RIGHT, $modifiers->alt),
            $own(Key::META_LEFT, Key::META_RIGHT, $modifiers->meta),
        );
    }

    /**
     * The canvas can no longer have the focus: it gives it up while it still can say so.
     */
    private function giveUpFocus(): void
    {
        $this->focusWanted = false;

        if ($this->focused) {
            $this->applyFocus(false);
            $this->focusChanged(false);
        }
    }

    /**
     * Has a canvas that takes the focus let go of its keys each time the window loses the keyboard.
     */
    private function followWindowFocus(bool $follow): void
    {
        if ($follow) {
            $this->focusLostHook = fn () => $this->releaseKeys();
            $this->kit->onFocusLost($this->focusLostHook);
        } elseif ($this->focusLostHook) {
            $this->kit->forgetFocusLost($this->focusLostHook);
            $this->focusLostHook = null;
        }
    }

    private function attached(): bool
    {
        return $this->surface?->status() == AttachmentStatus::ATTACHED;
    }

    /**
     * Posts an event that is not a move, when the canvas listens for it, and ends the run of moves before
     * it whether it is posted or not, so that no later move is put ahead of it.
     */
    private function report(CanvasEvent $event, float $x, float $y, object $mail): bool
    {
        $listened = $this->takesInput() && $this->listensFor($event);
        $this->moveRun++;

        if ($listened) {
            $this->pointer = [$x, $y];
            $this->post($mail);
        }

        return $listened;
    }

    private function takesInput(): bool
    {
        return !$this->isRemoved() && $this->isEnabled();
    }

    /**
     * Whether the canvas keeps the buttons held on it: a press starts a drag for whoever hears the press,
     * the moves or the release.
     */
    private function followsButtons(): bool
    {
        return $this->listensFor(CanvasEvent::PRESS)
            || $this->listensFor(CanvasEvent::RELEASE)
            || $this->listensFor(CanvasEvent::MOVE);
    }

    /**
     * Gives the library the areas named, once it has a widget with a size to put them on.
     */
    private function applyAreas(bool $cursors = false, bool $tooltips = false): void
    {
        if ($this->attached()) {
            $this->quietly(function () use ($cursors, $tooltips): void {
                if ($cursors) {
                    $this->applyCursors($this->cursors);
                }

                if ($tooltips) {
                    $this->applyTooltips($this->tooltips);
                }
            });
        }
    }

    /**
     * @param array<mixed> $areas
     * @param class-string $class
     */
    private function guardAreas(array $areas, string $class): void
    {
        foreach ($areas as $area) {
            if (!$area instanceof $class) {
                throw new InvalidArgumentException("Canvas [{$this->path()}] takes a list of {$class}, not [".get_debug_type($area).'].');
            }
        }
    }

    /**
     * The areas that can be in force together, in order. One that cannot is logged and left out.
     *
     * @template T of CanvasCursor|CanvasTooltip
     * @param array<T> $areas
     * @param bool $nests whether one area may lie wholly inside another
     * @return list<T>
     */
    private function admitted(array $areas, string $kind, string $conflict, bool $nests): array
    {
        $admitted = [];

        foreach ($areas as $area) {
            $refusal = match (true) {
                !($area->rect->width > 0.0) || !($area->rect->height > 0.0) => 'it is empty',
                ($area instanceof CanvasTooltip) && ($area->text === '') => 'it is empty',
                array_any($admitted, fn (object $other): bool => $this->conflicts($area->rect, $other->rect, $nests)) => $conflict,
                default => null,
            };

            if ($refusal) {
                $this->logFailure("Canvas [{$this->path()}] left out a {$kind} area: {$refusal}.");
            } else {
                $admitted[] = $area;
            }
        }

        return $admitted;
    }

    private function conflicts(Rect $one, Rect $other, bool $nests): bool
    {
        $apart = ($one->x >= $other->x + $other->width) || ($other->x >= $one->x + $one->width)
            || ($one->y >= $other->y + $other->height) || ($other->y >= $one->y + $one->height);
        $nested = ($one != $other) && ($this->holds($one, $other) || $this->holds($other, $one));

        return !$apart && !($nests && $nested);
    }

    private function holds(Rect $outer, Rect $inner): bool
    {
        return ($inner->x >= $outer->x) && ($inner->x + $inner->width <= $outer->x + $outer->width)
            && ($inner->y >= $outer->y) && ($inner->y + $inner->height <= $outer->y + $outer->height);
    }

    /**
     * The surface the widget is to be made for: the one asked for when the toolkit can suit it, the one
     * held afterwards, and null for a canvas with nothing to host.
     */
    protected function hosted(): ?DrawingSurface
    {
        return ($this->surface && is_null($this->unsuited($this->surface))) ? $this->surface : null;
    }

    /**
     * Claims the surface asked for. A refusal is logged and leaves the canvas with nothing to host.
     */
    private function take(DrawingSurface $surface): void
    {
        $refusal = $this->unsuited($surface);

        if (is_null($refusal) && !$surface->claim($this)) {
            $refusal = 'another host has it';
        }

        if ($refusal) {
            $this->logFailure("Canvas [{$this->path()}] did not take its surface: {$refusal}.", ['surface' => $surface::class]);

            return;
        }

        $this->surface = $surface;
        $this->settleHook = fn () => $this->refresh();
        $this->kit->onSettle($this->settleHook);
    }

    private function attach(DrawingSurface $surface): void
    {
        $backing = $this->back($surface);

        if (is_null($backing)) {
            $this->unbacked = true;
            $this->logFailure("Canvas [{$this->path()}] did not attach its surface: its library cannot give the surface what it asks for.", ['surface' => $surface::class]);

            return;
        }

        $geometry = $this->measure();

        if ($surface->attach($this, $geometry, $backing)) {
            $this->post(new CanvasAttached(
                $this->kit->name(), $this->path(), $this->uuid(), $geometry->width, $geometry->height, $geometry->scale,
            ));

            $this->applyAreas(cursors: $this->cursors !== [], tooltips: $this->tooltips !== []);
            $this->takeWantedFocus();
        }
    }

    private function takeWantedFocus(): void
    {
        if ($this->focusable) {
            $this->quietly(fn () => $this->applyFocusable(true));
        }

        if ($this->focusWanted) {
            $this->focusWanted = false;
            $this->focus();
        }
    }

    private function letGo(): void
    {
        if ($this->settleHook) {
            $this->kit->forgetSettle($this->settleHook);
            $this->settleHook = null;
        }

        if ($this->surface) {
            $this->surface->detach($this);
            $this->surface->release($this);
            $this->surface = null;
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    public function logFailure(string $message, array $context = []): void
    {
        $bridge = $this->kit->bridge();

        if ($bridge instanceof ToolkitLibraryConnectionBridge) {
            $bridge->logFailure($message, $context);
        }
    }
}
