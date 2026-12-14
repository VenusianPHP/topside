<?php

namespace Venusian\Topside\Tests\Fixtures\Images;

use Surface\Images\DecodedImage;
use Surface\Images\ImagesLibraryConnectionBridge;

class TestImageBridge extends ImagesLibraryConnectionBridge
{
    public function bringOnline(): bool
    {
        return $this->occupy(true);
    }

    public function takeOffline(): bool
    {
        if ($this->imagesLoaded()) {
            $this->logFailure('Test image library refused to go offline: an image still holds its pixels.');

            return false;
        }

        $this->occupy(false);

        return true;
    }

    public function reset(): void
    {
        foreach ($this->images as $image) {
            $image->release();
        }

        $this->images = [];
        $this->occupy(false);
    }

    protected function wireAPILibrary(): void
    {
        $this->api = new TestImagesAPI();
    }

    protected function factoryImage(string $path): ?DecodedImage
    {
        return new TestDecodedImage($path, $this);
    }
}
