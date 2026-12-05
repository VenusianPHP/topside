<?php

namespace Surface\Typography;

use Closure;
use Surface\Contracts\Typography\FontCatalog;
use Surface\Contracts\Typography\FontSlant;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FontRequest;
use Surface\NutsAndBolts\FontSource;

/**
 * The fonts an application names, from typography.fonts, each made into a Font on first use. An entry asks by
 * families, weight and slant, or names a file and a face in it:
 *
 *     'body'  => ['families' => ['Inter', 'Han'], 'weight' => 400, 'slant' => 'upright', 'size' => 14],
 *     'title' => ['file' => 'fonts/Inter-Bold.otf', 'index' => 0, 'size' => 28],
 *     'quote' => ['file' => 'fonts/Inter.ttc', 'index' => 1, 'size' => 16, 'slant' => 'oblique'],
 *
 * A family entry is matched by the catalog at its size when it is made, so families the catalog lacks are refused then. A file is
 * under the application's base path unless it is absolute. A file font asks for what the catalog's describe() says its
 * face declares; families, a weight or a slant the entry gives take the place of the face's own, as a CSS @font-face
 * rule's descriptors do. The request chooses the faces a missing character falls back on.
 */
class FontRegistry
{
    /** @var array<string, Font> */
    private array $made = [];

    /**
     * @param array<string, array<string, mixed>> $fonts
     * @param Closure(): array{string, FontCatalog} $catalog the catalog's name and the catalog, asked when a family
     *                                                       entry is first made
     * @param Closure(string): string $basePath
     */
    public function __construct(
        private readonly array $fonts,
        private readonly ?string $default,
        private readonly Closure $catalog,
        private readonly Closure $basePath,
    ) {}

    /**
     * The named font, or the default one.
     *
     * @throws TypographyException When no font is named and there is no default, typography.fonts has no font by that
     *                             name, its entry is neither form, its size is not a number, its file does not exist
     *                             or cannot be read by the catalog, or the catalog has none of its families.
     */
    public function font(?string $name = null): Font
    {
        $name ??= $this->default;
        if (is_null($name)) {
            throw new TypographyException('No font was named, and typography.default names none.');
        }
        if (! isset($this->fonts[$name])) {
            throw new TypographyException("There is no font named '{$name}' in typography.fonts. It has: ".(implode(', ', array_keys($this->fonts)) ?: 'none').'.');
        }

        return $this->made[$name] ??= $this->make($name, $this->fonts[$name]);
    }

    /** @param array<string, mixed> $entry */
    private function make(string $name, array $entry): Font
    {
        if (! isset($entry['families']) && ! isset($entry['file'])) {
            throw new TypographyException("The font '{$name}' names neither families nor a file.");
        }
        if (! isset($entry['size']) || (! is_int($entry['size']) && ! is_float($entry['size']))) {
            throw new TypographyException("The font '{$name}' has no numeric size.");
        }
        $slant = isset($entry['slant']) ? (FontSlant::tryFrom((string) $entry['slant'])
            ?? throw new TypographyException("The font '{$name}' has the slant '{$entry['slant']}': it is upright, italic or oblique.")) : null;

        if (isset($entry['file'])) {
            $file = (string) $entry['file'];
            $path = str_starts_with($file, '/') ? $file : ($this->basePath)($file);
            if (! is_file($path)) {
                throw new TypographyException("The font '{$name}' names the file {$path}, which does not exist.");
            }
            $source = new FontSource($path, (int) ($entry['index'] ?? 0));
            [, $catalog] = ($this->catalog)();
            $declared = $catalog->describe($source);
            $request = new FontRequest(
                isset($entry['families']) ? (array) $entry['families'] : $declared->families,
                isset($entry['weight']) ? (int) $entry['weight'] : $declared->weight,
                $slant ?? $declared->slant,
            );

            return new Font($request, (float) $entry['size'], $source);
        }

        $given = ['families' => (array) $entry['families']];
        if (isset($entry['weight'])) {
            $given['weight'] = (int) $entry['weight'];
        }
        if (! is_null($slant)) {
            $given['slant'] = $slant;
        }
        $font = new Font(new FontRequest(...$given), (float) $entry['size']);
        [$catalogName, $catalog] = ($this->catalog)();
        try {
            $catalog->match($font->request, $font->size);
        } catch (TypographyException $e) {
            throw new TypographyException("The font '{$name}' asks for families the '{$catalogName}' catalog does not have. {$e->getMessage()}", previous: $e);
        }

        return $font;
    }
}
