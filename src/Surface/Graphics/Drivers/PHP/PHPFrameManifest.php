<?php

namespace Surface\Graphics\Drivers\PHP;

use Surface\Contracts\Graphics\SceneReader;
use Surface\Graphics\Boxes;
use Surface\NutsAndBolts\Affine;

/**
 * The php recorder's list for one tree: its PHP nodes, walked from the root, and what the tree held the last time
 * it was compared. It implements no contract; a DrawList holds it and asks it.
 */
final class PHPFrameManifest
{
    /** @var list<array{PHPPicture, list<float>, float, list<array{PHPPath, list<float>}>, array{float, float, float, float}|null}> The pictures the tree held when it was last compared, in paint order. */
    private array $seen = [];

    public function __construct(private readonly PHPGroup $root) {}

    public function read(SceneReader $reader): void
    {
        $this->root->read($reader);
    }

    public function revision(): int
    {
        return $this->root->revision();
    }

    /** Whether a picture in the tree recorded a glyph run: each picture is asked, as its painter told it. */
    public function runs(): bool
    {
        return $this->holdsGlyphs($this->root);
    }

    /** Whether a picture in the tree recorded an image: each picture is asked, as its painter told it. */
    public function images(): bool
    {
        return $this->holdsImages($this->root);
    }

    /** @return list<array{float, float, float, float}> x, y, width, height */
    public function changed(): array
    {
        $now = [];
        $this->gather($this->root, Affine::identity(), 1.0, [], $now);
        $before = $this->seen;
        $this->seen = $now;

        return $this->differences($before, $now);
    }

    private function holdsGlyphs(PHPGroup $group): bool
    {
        foreach ($group->children() as $child) {
            if ($child instanceof PHPGroup ? $this->holdsGlyphs($child) : $child->holdsGlyphs()) {
                return true;
            }
        }

        return false;
    }

    private function holdsImages(PHPGroup $group): bool
    {
        foreach ($group->children() as $child) {
            if ($child instanceof PHPGroup ? $this->holdsImages($child) : $child->holdsImages()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Appends the pictures under $group in paint order, each with what applies to it: the transform, opacity and
     * clips of the groups above it, $group's own included, and its box in the root's space.
     *
     * @param  list<array{PHPPath, list<float>}>  $clips  Each clip with the transform it is drawn under. A group keeps
     *                                                 the path it holds while the segments it is set to are the same,
     *                                                 so the same path is the same clip.
     */
    private function gather(PHPGroup $group, Affine $matrix, float $opacity, array $clips, array &$leaves): void
    {
        if ($group->transform() !== null) {
            $matrix = Boxes::product($matrix, $group->transform());
        }
        $opacity *= $group->opacity();
        if ($group->clip() !== null) {
            $clips[] = [$group->clip(), $matrix->toArray()];
        }
        foreach ($group->children() as $child) {
            if ($child instanceof PHPGroup) {
                $this->gather($child, $matrix, $opacity, $clips, $leaves);

                continue;
            }
            $extent = $child->extent();
            $leaves[] = [$child, $matrix->toArray(), $opacity, $clips, $extent === null ? null : Boxes::through($extent, $matrix)];
        }
    }

    /**
     * The boxes of every leaf that was added, removed, or whose entry differs, or that left its place in the paint
     * order: a leaf stays in place when it is in a longest run of leaves that kept their order.
     *
     * @return list<array{float, float, float, float}>
     */
    private function differences(array $before, array $now): array
    {
        $was = [];
        foreach ($before as $at => $leaf) {
            $was[spl_object_id($leaf[0])] = $at;
        }

        $order = [];
        $positions = [];
        foreach ($now as $at => $leaf) {
            $id = spl_object_id($leaf[0]);
            if (isset($was[$id])) {
                $order[] = $was[$id];
                $positions[] = $at;
            }
        }
        $stays = [];
        foreach ($this->longestRun($order) as $run => $_) {
            $stays[$positions[$run]] = true;
        }

        $rects = [];
        $present = [];
        foreach ($now as $at => $leaf) {
            $id = spl_object_id($leaf[0]);
            $old = $was[$id] ?? null;
            if ($old !== null) {
                $present[$old] = true;
                if (isset($stays[$at]) && $before[$old] === $leaf) {
                    continue;
                }
                $this->push($rects, $before[$old][4]);
            }
            $this->push($rects, $leaf[4], $old === null ? null : $before[$old][4]);
        }
        foreach ($before as $at => $leaf) {
            if (! isset($present[$at])) {
                $this->push($rects, $leaf[4]);
            }
        }

        return $rects;
    }

    /**
     * The positions in $sequence, of distinct numbers, that make a longest increasing run (patience sorting).
     *
     * @param  list<int>  $sequence
     * @return array<int, true> keyed by position
     */
    private function longestRun(array $sequence): array
    {
        $tails = [];
        $tailAt = [];
        $previous = [];
        foreach ($sequence as $position => $value) {
            $low = 0;
            $high = count($tails);
            while ($low < $high) {
                $middle = ($low + $high) >> 1;
                if ($tails[$middle] < $value) {
                    $low = $middle + 1;
                } else {
                    $high = $middle;
                }
            }
            $tails[$low] = $value;
            $tailAt[$low] = $position;
            $previous[$position] = $low > 0 ? $tailAt[$low - 1] : null;
        }

        $run = [];
        for ($at = $tailAt === [] ? null : $tailAt[array_key_last($tailAt)]; $at !== null; $at = $previous[$at]) {
            $run[$at] = true;
        }

        return $run;
    }

    /**
     * Adds the box as a rect, unless it is null (nothing drawn) or the same as $unless.
     *
     * @param  list<array{float, float, float, float}>  $rects
     * @param  array{float, float, float, float}|null  $box
     * @param  array{float, float, float, float}|null  $unless
     */
    private function push(array &$rects, ?array $box, ?array $unless = null): void
    {
        if ($box !== null && $box !== $unless) {
            $rects[] = Boxes::rect($box);
        }
    }
}
