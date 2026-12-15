<?php

namespace Surface\Input;

use Closure;
use Surface\Contracts\Input\Key;
use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Input\KeyboardSink;
use Surface\Contracts\Input\Mail\KeyPressed;
use Surface\Contracts\Input\Mail\KeyReleased;
use Surface\Contracts\Input\Mail\TextEntered;
use Surface\Contracts\Windowing\NativeWindow;

/**
 * The keys held on one watched window, or on the machine. A driver hands it what its library
 * reported; it keeps what is held and posts each change as mail.
 */
class Keyboard implements KeyboardSink
{
    /** @var array<string, Key> by Key value */
    private array $held = [];

    /**
     * @param bool $gated true when the driver reads the machine's keyboard for a window, so the window
     *                    hears its keys only while it is focused, as it would from its own library
     * @param Closure(object): void $post
     */
    public function __construct(
        private readonly ?NativeWindow $window,
        private readonly bool $gated,
        private readonly Closure $post,
    ) {}

    /**
     * The watched window's name; null for the machine's keyboard.
     */
    public function window(): ?string
    {
        return $this->window?->name();
    }

    public function held(Key $key): bool
    {
        return isset($this->held[$key->value]);
    }

    /**
     * @return list<Key> the keys held now, in the order they went down
     */
    public function heldKeys(): array
    {
        return array_values($this->held);
    }

    public function key(Key $key, bool $down, Modifiers $modifiers, ?bool $repeat = null): void
    {
        if($this->heard())
        {
            $was = $this->held($key);
            $modifiers = $this->ownModifier($key, $down, $modifiers);

            if($down)
            {
                // A press is a repeat only of a key seen going down: the library's word otherwise
                // repeats a press this keyboard never heard, which is the first it hears.
                $this->held[$key->value] = $key;
                ($this->post)(new KeyPressed($this->window(), $key, $modifiers, $was && ($repeat ?? true)));
            }
            elseif($was)
            {
                // A key let go that was never seen going down went down before this keyboard was
                // watched or focused, and is nothing to it.
                unset($this->held[$key->value]);
                ($this->post)(new KeyReleased($this->window(), $key, $modifiers));
            }
        }
    }

    /**
     * Text a person typed. Control characters a library hands over as a key's text, a carriage return
     * for Enter or a delete for Backspace, are no text: they are keys, reported as keys. So are the C1
     * controls, U+0080 to U+009F.
     */
    public function text(string $text): void
    {
        $text = (string) preg_replace('/[\x{00}-\x{1F}\x{7F}-\x{9F}]/u', '', $text);

        if(($text !== '') && $this->heard())
        {
            ($this->post)(new TextEntered($this->window(), $text));
        }
    }

    /**
     * Lets go of every key held and posts each release: the window lost focus or stops being watched,
     * and its library will not report the keys let go after that.
     */
    public function releaseAll(): void
    {
        foreach($this->heldKeys() as $key)
        {
            unset($this->held[$key->value]);
            ($this->post)(new KeyReleased($this->window(), $key, new Modifiers()));
        }
    }

    /**
     * A modifier key's own modifier as the key goes down or up: on as it goes down, and as it comes up
     * on only while the key on the other side is still held. Libraries differ on whether they report
     * the modifiers from before the key or after it, so one rule is kept here.
     */
    private function ownModifier(Key $key, bool $down, Modifiers $modifiers): Modifiers
    {
        $own = fn(Key $left, Key $right, bool $reported): bool => match($key) {
            $left => $down || $this->held($right),
            $right => $down || $this->held($left),
            default => $reported,
        };

        return new Modifiers(
            $own(Key::SHIFT_LEFT, Key::SHIFT_RIGHT, $modifiers->shift),
            $own(Key::CONTROL_LEFT, Key::CONTROL_RIGHT, $modifiers->control),
            $own(Key::ALT_LEFT, Key::ALT_RIGHT, $modifiers->alt),
            $own(Key::META_LEFT, Key::META_RIGHT, $modifiers->meta),
        );
    }

    private function heard(): bool
    {
        return !$this->gated || ($this->window?->focused() ?? true);
    }
}
