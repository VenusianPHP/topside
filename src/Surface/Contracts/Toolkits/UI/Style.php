<?php

namespace Surface\Contracts\Toolkits\UI;

use Surface\NutsAndBolts\Color;

final readonly class Style
{
    public function __construct(
        public ?Fill $fill = null,
        public ?Alignment $align = null,
        public ?Size $minSize = null,
        public ?Size $maxSize = null,
        public ?Insets $margin = null,
        public ?Insets $padding = null,
        public ?Color $background = null,
        public ?Corners $cornerRadius = null,
        public ?Border $border = null,
        public ?bool $clip = null,
        public ?Cursor $cursor = null,
        public ?string $tooltip = null,
        public ?Transition $appear = null,
        public ?Transition $disappear = null,
        public ?FontSpec $font = null,
        public ?Color $color = null,
        public ?TextAlign $textAlign = null,
        public ?bool $wrap = null,
        public ?float $aspectRatio = null,
    ) {}

    public static function empty(): self
    {
        return new self();
    }

    public function withFill(?Fill $fill): self
    {
        return new self($fill, $this->align, $this->minSize, $this->maxSize, $this->margin, $this->padding, $this->background, $this->cornerRadius, $this->border, $this->clip, $this->cursor, $this->tooltip, $this->appear, $this->disappear, $this->font, $this->color, $this->textAlign, $this->wrap, $this->aspectRatio);
    }

    public function withAlign(?Alignment $align): self
    {
        return new self($this->fill, $align, $this->minSize, $this->maxSize, $this->margin, $this->padding, $this->background, $this->cornerRadius, $this->border, $this->clip, $this->cursor, $this->tooltip, $this->appear, $this->disappear, $this->font, $this->color, $this->textAlign, $this->wrap, $this->aspectRatio);
    }

    public function withMinSize(?Size $minSize): self
    {
        return new self($this->fill, $this->align, $minSize, $this->maxSize, $this->margin, $this->padding, $this->background, $this->cornerRadius, $this->border, $this->clip, $this->cursor, $this->tooltip, $this->appear, $this->disappear, $this->font, $this->color, $this->textAlign, $this->wrap, $this->aspectRatio);
    }

    public function withMaxSize(?Size $maxSize): self
    {
        return new self($this->fill, $this->align, $this->minSize, $maxSize, $this->margin, $this->padding, $this->background, $this->cornerRadius, $this->border, $this->clip, $this->cursor, $this->tooltip, $this->appear, $this->disappear, $this->font, $this->color, $this->textAlign, $this->wrap, $this->aspectRatio);
    }

    public function withMargin(?Insets $margin): self
    {
        return new self($this->fill, $this->align, $this->minSize, $this->maxSize, $margin, $this->padding, $this->background, $this->cornerRadius, $this->border, $this->clip, $this->cursor, $this->tooltip, $this->appear, $this->disappear, $this->font, $this->color, $this->textAlign, $this->wrap, $this->aspectRatio);
    }

    public function withPadding(?Insets $padding): self
    {
        return new self($this->fill, $this->align, $this->minSize, $this->maxSize, $this->margin, $padding, $this->background, $this->cornerRadius, $this->border, $this->clip, $this->cursor, $this->tooltip, $this->appear, $this->disappear, $this->font, $this->color, $this->textAlign, $this->wrap, $this->aspectRatio);
    }

    public function withBackground(?Color $background): self
    {
        return new self($this->fill, $this->align, $this->minSize, $this->maxSize, $this->margin, $this->padding, $background, $this->cornerRadius, $this->border, $this->clip, $this->cursor, $this->tooltip, $this->appear, $this->disappear, $this->font, $this->color, $this->textAlign, $this->wrap, $this->aspectRatio);
    }

    public function withCornerRadius(?Corners $cornerRadius): self
    {
        return new self($this->fill, $this->align, $this->minSize, $this->maxSize, $this->margin, $this->padding, $this->background, $cornerRadius, $this->border, $this->clip, $this->cursor, $this->tooltip, $this->appear, $this->disappear, $this->font, $this->color, $this->textAlign, $this->wrap, $this->aspectRatio);
    }

    public function withBorder(?Border $border): self
    {
        return new self($this->fill, $this->align, $this->minSize, $this->maxSize, $this->margin, $this->padding, $this->background, $this->cornerRadius, $border, $this->clip, $this->cursor, $this->tooltip, $this->appear, $this->disappear, $this->font, $this->color, $this->textAlign, $this->wrap, $this->aspectRatio);
    }

    public function withClip(?bool $clip): self
    {
        return new self($this->fill, $this->align, $this->minSize, $this->maxSize, $this->margin, $this->padding, $this->background, $this->cornerRadius, $this->border, $clip, $this->cursor, $this->tooltip, $this->appear, $this->disappear, $this->font, $this->color, $this->textAlign, $this->wrap, $this->aspectRatio);
    }

    public function withCursor(?Cursor $cursor): self
    {
        return new self($this->fill, $this->align, $this->minSize, $this->maxSize, $this->margin, $this->padding, $this->background, $this->cornerRadius, $this->border, $this->clip, $cursor, $this->tooltip, $this->appear, $this->disappear, $this->font, $this->color, $this->textAlign, $this->wrap, $this->aspectRatio);
    }

    public function withTooltip(?string $tooltip): self
    {
        return new self($this->fill, $this->align, $this->minSize, $this->maxSize, $this->margin, $this->padding, $this->background, $this->cornerRadius, $this->border, $this->clip, $this->cursor, $tooltip, $this->appear, $this->disappear, $this->font, $this->color, $this->textAlign, $this->wrap, $this->aspectRatio);
    }

    public function withAppear(?Transition $appear): self
    {
        return new self($this->fill, $this->align, $this->minSize, $this->maxSize, $this->margin, $this->padding, $this->background, $this->cornerRadius, $this->border, $this->clip, $this->cursor, $this->tooltip, $appear, $this->disappear, $this->font, $this->color, $this->textAlign, $this->wrap, $this->aspectRatio);
    }

    public function withDisappear(?Transition $disappear): self
    {
        return new self($this->fill, $this->align, $this->minSize, $this->maxSize, $this->margin, $this->padding, $this->background, $this->cornerRadius, $this->border, $this->clip, $this->cursor, $this->tooltip, $this->appear, $disappear, $this->font, $this->color, $this->textAlign, $this->wrap, $this->aspectRatio);
    }

    public function withFont(?FontSpec $font): self
    {
        return new self($this->fill, $this->align, $this->minSize, $this->maxSize, $this->margin, $this->padding, $this->background, $this->cornerRadius, $this->border, $this->clip, $this->cursor, $this->tooltip, $this->appear, $this->disappear, $font, $this->color, $this->textAlign, $this->wrap, $this->aspectRatio);
    }

    public function withColor(?Color $color): self
    {
        return new self($this->fill, $this->align, $this->minSize, $this->maxSize, $this->margin, $this->padding, $this->background, $this->cornerRadius, $this->border, $this->clip, $this->cursor, $this->tooltip, $this->appear, $this->disappear, $this->font, $color, $this->textAlign, $this->wrap, $this->aspectRatio);
    }

    public function withTextAlign(?TextAlign $textAlign): self
    {
        return new self($this->fill, $this->align, $this->minSize, $this->maxSize, $this->margin, $this->padding, $this->background, $this->cornerRadius, $this->border, $this->clip, $this->cursor, $this->tooltip, $this->appear, $this->disappear, $this->font, $this->color, $textAlign, $this->wrap, $this->aspectRatio);
    }

    public function withWrap(?bool $wrap): self
    {
        return new self($this->fill, $this->align, $this->minSize, $this->maxSize, $this->margin, $this->padding, $this->background, $this->cornerRadius, $this->border, $this->clip, $this->cursor, $this->tooltip, $this->appear, $this->disappear, $this->font, $this->color, $this->textAlign, $wrap, $this->aspectRatio);
    }

    /**
     * The view's width over its height, kept by the toolkit's own layout as the view is sized:
     * 16 / 9 is a wide picture, 1 a square. Least and most sizes win where they disagree with it.
     */
    public function withAspectRatio(?float $aspectRatio): self
    {
        return new self($this->fill, $this->align, $this->minSize, $this->maxSize, $this->margin, $this->padding, $this->background, $this->cornerRadius, $this->border, $this->clip, $this->cursor, $this->tooltip, $this->appear, $this->disappear, $this->font, $this->color, $this->textAlign, $this->wrap, $aspectRatio);
    }

    /**
     * Overlays non-null fields from $override onto this style (tag value wins on inherit).
     */
    public function overlay(self $override): self
    {
        return new self(
            $override->fill ?? $this->fill,
            $override->align ?? $this->align,
            $override->minSize ?? $this->minSize,
            $override->maxSize ?? $this->maxSize,
            $override->margin ?? $this->margin,
            $override->padding ?? $this->padding,
            $override->background ?? $this->background,
            $override->cornerRadius ?? $this->cornerRadius,
            $override->border ?? $this->border,
            $override->clip ?? $this->clip,
            $override->cursor ?? $this->cursor,
            $override->tooltip ?? $this->tooltip,
            $override->appear ?? $this->appear,
            $override->disappear ?? $this->disappear,
            $override->font ?? $this->font,
            $override->color ?? $this->color,
            $override->textAlign ?? $this->textAlign,
            $override->wrap ?? $this->wrap,
            $override->aspectRatio ?? $this->aspectRatio,
        );
    }

    public function equals(self $other): bool
    {
        return $this->fill === $other->fill
            && self::eq($this->align, $other->align)
            && self::eq($this->minSize, $other->minSize)
            && self::eq($this->maxSize, $other->maxSize)
            && self::eq($this->margin, $other->margin)
            && self::eq($this->padding, $other->padding)
            && self::eq($this->background, $other->background)
            && self::eq($this->cornerRadius, $other->cornerRadius)
            && self::eq($this->border, $other->border)
            && $this->clip === $other->clip
            && $this->cursor === $other->cursor
            && $this->tooltip === $other->tooltip
            && self::eq($this->appear, $other->appear)
            && self::eq($this->disappear, $other->disappear)
            && self::eq($this->font, $other->font)
            && self::eq($this->color, $other->color)
            && $this->textAlign === $other->textAlign
            && $this->wrap === $other->wrap
            && $this->aspectRatio === $other->aspectRatio;
    }

    private static function eq(?object $a, ?object $b): bool
    {
        if (is_null($a) && is_null($b)) {
            return true;
        }
        if (is_null($a) || is_null($b)) {
            return false;
        }

        return $a->equals($b);
    }
}
