<?php

namespace Venusian\Topside\Tests\Fakes\Typography;

use Surface\Contracts\Typography\FontFace;
use Surface\NutsAndBolts\FontSource;
use Surface\Typography\Faces\FontFaceDriver;

/** 'blank': opens a source as the face given for its key, else as the face it is given, else as a BlankFace of it. */
class BlankFaceDriver extends FontFaceDriver
{
    /** @var list<string> The keys of the sources opened, in order. */
    public array $opened = [];

    /** @param array<string, BlankFace> $faces by source key */
    public function __construct(private readonly ?BlankFace $face = null, private readonly array $faces = []) {}

    public function driver(): string
    {
        return 'blank';
    }

    public function face(FontSource $source): FontFace
    {
        $this->opened[] = $source->key();

        return $this->faces[$source->key()] ?? $this->face ?? new BlankFace($source);
    }
}
