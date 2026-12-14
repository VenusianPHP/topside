<?php

namespace Surface\Painting\Concerns;

use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\Commands\FillRule;
use Surface\Contracts\Drawing\Commands\BlendMode;
use Surface\Contracts\Painting\SecondTargetKind;

/**
 * Manages a stack of offscreen second targets for libraries that lack a native layer call or a
 * native path clip.
 */
trait PaintsThroughSecondTarget
{
    /**
     * @var list<array{
     *     kind: SecondTargetKind,
     *     target: mixed,
     *     bounds: Rect,
     *     opacity: float,
     *     blend: BlendMode,
     *     clip_path: mixed,
     *     clip_rule: ?FillRule,
     *     save_depth: int,
     * }>
     */
    protected array $second_targets = [];

    protected int $second_target_save_depth = 0;

    protected function resetSecondTargets(): void
    {
        while (!empty($this->second_targets)) {
            $entry = array_pop($this->second_targets);
            $this->closeSecondTarget($entry['target']);
        }

        $this->second_target_save_depth = 0;
    }

    /**
     * Composites and closes every target still open, innermost first. A frame ends with this, so what
     * was drawn through a path clip that no restore() closed still reaches the frame.
     */
    protected function finishSecondTargets(): void
    {
        while (!empty($this->second_targets)) {
            $entry = array_pop($this->second_targets);
            $this->compositeSecondTarget(
                $entry['target'],
                $entry['bounds'],
                $entry['opacity'],
                $entry['blend'],
                $entry['clip_path'],
                $entry['clip_rule'],
            );
            $this->closeSecondTarget($entry['target']);
        }

        $this->second_target_save_depth = 0;
    }

    protected function recordSecondTargetSave(): void
    {
        $this->second_target_save_depth++;
    }

    /**
     * Composites and closes any path-clip second targets opened at the save level being restored.
     */
    protected function restoreSecondTargetsForSave(): void
    {
        while (!empty($this->second_targets)) {
            $top = $this->second_targets[count($this->second_targets) - 1];

            if ($top['kind'] !== SecondTargetKind::PATH_CLIP || $top['save_depth'] < $this->second_target_save_depth) {
                break;
            }

            $entry = array_pop($this->second_targets);
            $this->compositeSecondTarget(
                $entry['target'],
                $entry['bounds'],
                $entry['opacity'],
                $entry['blend'],
                $entry['clip_path'],
                $entry['clip_rule'],
            );
            $this->closeSecondTarget($entry['target']);
        }

        if ($this->second_target_save_depth > 0) {
            $this->second_target_save_depth--;
        }
    }

    protected function pushLayerTarget(Rect $bounds, float $opacity, BlendMode $blend): void
    {
        $target = $this->openSecondTarget($bounds);

        $this->second_targets[] = [
            'kind' => SecondTargetKind::LAYER,
            'target' => $target,
            'bounds' => $bounds,
            'opacity' => $opacity,
            'blend' => $blend,
            'clip_path' => null,
            'clip_rule' => null,
            'save_depth' => $this->second_target_save_depth,
        ];
    }

    protected function popLayerTarget(): void
    {
        if (empty($this->second_targets)) {
            return;
        }

        $top = $this->second_targets[count($this->second_targets) - 1];

        if ($top['kind'] !== SecondTargetKind::LAYER) {
            return;
        }

        $entry = array_pop($this->second_targets);

        $this->compositeSecondTarget(
            $entry['target'],
            $entry['bounds'],
            $entry['opacity'],
            $entry['blend'],
            null,
            null,
        );
        $this->closeSecondTarget($entry['target']);
    }

    protected function pushPathClipTarget(Rect $bounds, mixed $clip_path, FillRule $rule): void
    {
        $target = $this->openSecondTarget($bounds);

        $this->second_targets[] = [
            'kind' => SecondTargetKind::PATH_CLIP,
            'target' => $target,
            'bounds' => $bounds,
            'opacity' => 1.0,
            'blend' => BlendMode::NORMAL,
            'clip_path' => $clip_path,
            'clip_rule' => $rule,
            'save_depth' => $this->second_target_save_depth,
        ];
    }

    protected function activeSecondTarget(): mixed
    {
        if (empty($this->second_targets)) {
            return null;
        }

        return $this->second_targets[count($this->second_targets) - 1]['target'];
    }

    public function secondTargetDepth(): int
    {
        return count($this->second_targets);
    }

    abstract protected function openSecondTarget(Rect $bounds): mixed;

    abstract protected function compositeSecondTarget(
        mixed $target,
        Rect $bounds,
        float $opacity,
        BlendMode $blend,
        mixed $clip_path,
        ?FillRule $clip_rule,
    ): void;

    abstract protected function closeSecondTarget(mixed $target): void;
}
