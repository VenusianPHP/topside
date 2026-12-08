<?php

namespace Surface\Images\Decoders;

use ReflectionClass;
use ReflectionMethod;
use Surface\Contracts\Images\ImageException;
use Voyager\NutsAndBolts\Manager;

/**
 * The image decoders: topside's own, 'gd' over PHP's gd, and those packages register with extend(). images.decoder names
 * the one in use.
 */
class ImageDecoderManager extends Manager
{
    /** @throws ImageException When gd is not loaded, or no drawlist extension that reads its images is. */
    public function createGdDriver(): GdImageDecoder
    {
        if (! extension_loaded('gd')) {
            throw new ImageException('The gd image decoder needs the gd extension, which is not loaded.');
        }
        if (! extension_loaded('drawlist')) {
            throw new ImageException('The gd image decoder needs the drawlist extension, which is not loaded.');
        }
        if (! function_exists('mux_gd')) {
            throw new ImageException('The gd image decoder needs a drawlist extension built with gd.h, and the one loaded was not.');
        }

        return new GdImageDecoder();
    }

    /** @throws ImageException When the config names no driver. */
    public function getDefaultDriver(): string
    {
        return config('images.decoder') ?? throw ImageException::noDriverNamed('image decoder', 'images.decoder', $this->registered());
    }

    /**
     * The names it can give: those packages registered with extend(), and those it makes itself.
     *
     * @return list<string>
     */
    public function registered(): array
    {
        $names = array_keys($this->customCreators);
        foreach ((new ReflectionClass($this))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if (preg_match('/^create(\w+)Driver$/', $method->getName(), $match) === 1) {
                $names[] = strtolower($match[1]);
            }
        }

        return array_values(array_unique($names));
    }

    /** @throws ImageException When no package registered the name. */
    protected function createDriver(string $driver): mixed
    {
        if (! in_array($driver, $this->registered(), true)) {
            throw ImageException::notRegistered('image decoder', $driver, $this->registered());
        }

        return parent::createDriver($driver);
    }
}
