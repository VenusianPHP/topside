<?php

namespace Venusian\Topside\Tests\Fakes\Typography;

use Surface\Contracts\Typography\FontCatalog;
use Surface\Contracts\Typography\FontSlant;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FontRequest;
use Surface\NutsAndBolts\FontSource;

/**
 * A catalog with two faces, one for each family: 'Sans', weight 400 upright, which has the printable ASCII characters,
 * and 'Han', weight 700 italic, which has U+6F22 and U+5B57. Both faces scale, so they have every size and a size
 * ranks neither before the other. The files are names only: nothing is opened, so a test that needs a file on disk
 * gives the paths.
 */
class FakeCatalog implements FontCatalog
{
    /** @var array<string, array{FontSource, list<array{int, int}>, FontRequest}> family => its face, the codepoint ranges it has, what it declares */
    public array $faces;

    public function __construct(string $sans = '/fonts/sans.otf', string $han = '/fonts/han.otf')
    {
        $this->faces = [
            'Sans' => [new FontSource($sans), [[0x20, 0x7E]], new FontRequest(['Sans'], 400, FontSlant::UPRIGHT)],
            'Han' => [new FontSource($han), [[0x5B57, 0x5B57], [0x6F22, 0x6F22]], new FontRequest(['Han'], 700, FontSlant::ITALIC)],
        ];
    }

    public function match(FontRequest $request, float $size): FontSource
    {
        foreach ($request->families as $family) {
            if (isset($this->faces[$family])) {
                return $this->faces[$family][0];
            }
        }

        throw new TypographyException('The fake catalog has none of '.implode(', ', $request->families).'. It has '.implode(', ', array_keys($this->faces)).'.');
    }

    /** The request's families first, then the catalog's others, in their order; $skip of those that have it passed over. */
    public function covering(FontRequest $request, float $size, int $codepoint, int $skip = 0): ?FontSource
    {
        $order = array_unique([...array_intersect($request->families, array_keys($this->faces)), ...array_keys($this->faces)]);
        foreach ($order as $family) {
            foreach ($this->faces[$family][1] as [$first, $last]) {
                if ($codepoint >= $first && $codepoint <= $last) {
                    if ($skip === 0) {
                        return $this->faces[$family][0];
                    }
                    $skip--;
                }
            }
        }

        return null;
    }

    public function describe(FontSource $source): FontRequest
    {
        foreach ($this->faces as [$face, , $declared]) {
            if ($face->key() === $source->key()) {
                return $declared;
            }
        }

        throw new TypographyException("The fake catalog cannot read {$source->key()}.");
    }
}
