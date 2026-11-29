<?php

namespace Surface\Toolkits\Views\Elements;

use Surface\Toolkits\ToolkitException;
use Surface\Toolkits\UI\TKImage as TKImageBase;
use Surface\Contracts\Toolkits\UI\TKImage;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\ImageScaling;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

/**
 * A picture from a file: an absolute path, or one under assets/ (asset_path()).
 *
 *     <Image src="images/logo.png" scaling="fill" />
 *
 * A path inside the app's phar is refused: a toolkit's image loader cannot open phar://, so a
 * packaged app's pictures are real files under assets/.
 */
class Image extends Element
{
    final public function __construct(
        protected readonly ?string $src = null,
    ) {}

    /**
     * @param string|null $src a path, absolute or under assets/; null or '': no picture
     */
    public static function make(?string $src = null): static
    {
        return new static($src);
    }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive
    {
        return $parent->image($name, self::path($this->src));
    }

    public function kind(): string
    {
        return 'image';
    }

    /**
     * How it meets its place: fit (unless told), fill, center or stretch.
     */
    public function scaling(ImageScaling $scaling): static
    {
        return $this->set('scaling', $scaling);
    }

    protected function made(): array
    {
        return ['src' => $this->src];
    }

    protected function defaults(): array
    {
        return parent::defaults() + ['scaling' => ImageScaling::FIT];
    }

    protected function setters(): array
    {
        return parent::setters() + [
            'src' => fn (TKImage $p, ?string $v) => $p->setFile(self::path($v)),
            'scaling' => fn (TKImage $p, ImageScaling $v) => $p->setScaling($v),
        ];
    }

    /**
     * @internal An image's path as the lists, buttons and dropdowns take it too.
     *
     * @throws ToolkitException When the path is inside the app's phar.
     */
    public static function path(?string $src): ?string
    {
        if (is_null($src) || $src === '') {
            return null;
        }

        if (str_starts_with($src, 'phar://')) {
            throw new ToolkitException(TKImageBase::inPhar($src));
        }

        return preg_match('~^(/|[A-Za-z]:[\\\\/])~', $src) === 1 ? $src : app()->assetPath($src);
    }
}
