<?php

namespace Venusian\Topside\Tests\Fakes\Typography;

use Surface\Contracts\Typography\FontFace;
use Surface\NutsAndBolts\FontSource;
use Surface\Typography\Faces\FontFaceDriver;

/** 'blank': opens every source as the face it is given, or as a BlankFace of that source. */
class BlankFaceDriver extends FontFaceDriver
{
    /** @var list<string> The keys of the sources opened, in order. */
    public array $opened = [];

    public function __construct(private readonly ?BlankFace $face = null) {}

    public function driver(): string
    {
        return 'blank';
    }

    public function face(FontSource $source): FontFace
    {
        $this->opened[] = $source->key();

        return $this->face ?? new BlankFace($source);
    }
}
