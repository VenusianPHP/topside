<?php

namespace Surface\NutsAndBolts;

use Surface\Contracts\NutsAndBolts\FormatSpecException;

/**
 * The ordered inks of a format: the planes of a planar format, or the entries of an index format.
 *
 * Each {@see ChannelSpec} is one of them. A black and white format has one channel, black, white and red has two,
 * and so on. The palette lives on a {@see FormatSpec}, so whatever makes pixels and whatever takes them describe
 * their inks the same way.
 */
readonly class ChannelPalette
{
    /** @var list<ChannelSpec> */
    public array $channels;

    /** @throws FormatSpecException When no channel is given. */
    public function __construct(ChannelSpec ...$channels)
    {
        if (count($channels) < 1) {
            throw FormatSpecException::paletteEmpty();
        }

        $this->channels = array_values($channels);
    }

    public function count(): int
    {
        return count($this->channels);
    }

    /**
     * The logical color of every channel, in palette order.
     *
     * @return list<int>
     */
    public function colors(): array
    {
        return array_map(fn (ChannelSpec $channel): int => $channel->color, $this->channels);
    }

    /**
     * The stored code of every channel: the declared code, else the palette position.
     *
     * @return list<int>
     */
    public function codes(): array
    {
        $codes = [];
        foreach ($this->channels as $position => $channel) {
            $codes[] = $channel->code ?? $position;
        }

        return $codes;
    }

    public function indexOf(int $color): ?int
    {
        foreach ($this->channels as $position => $channel) {
            if ($channel->color === $color) {
                return $position;
            }
        }

        return null;
    }

    /** Whether both hold the same colors, in the same order, with the same inversion and the same codes. */
    public function equals(ChannelPalette $other): bool
    {
        if ($this->count() !== $other->count()) {
            return false;
        }
        foreach ($this->channels as $i => $channel) {
            $o = $other->channels[$i];
            if ($channel->color !== $o->color || $channel->inverted !== $o->inverted || ($channel->code ?? $i) !== ($o->code ?? $i)) {
                return false;
            }
        }

        return true;
    }
}
