<?php

namespace Surface\Images\Converters;

use ReflectionClass;
use ReflectionMethod;
use Surface\Contracts\Images\ImageException;
use Surface\Contracts\Images\PixelConverter;
use Voyager\NutsAndBolts\Manager;

/**
 * The pixel converters, topside's own: 'c' over the drawlist extension, 'php' over ffi for development, and 'auto',
 * which gives 'c' where the extension is loaded and 'php' where only ffi is. images.converter names the one in use.
 */
class PixelConverterManager extends Manager
{
    /** @throws ImageException When the drawlist extension is not loaded. */
    public function createCDriver(): CPixelConverter
    {
        if (! extension_loaded('drawlist')) {
            throw new ImageException('The c pixel converter needs the drawlist extension, which is not loaded.');
        }

        return new CPixelConverter();
    }

    /** @throws ImageException When the ffi extension is not loaded. */
    public function createPHPDriver(): PHPPixelConverter
    {
        if (! extension_loaded('ffi')) {
            throw new ImageException('The php pixel converter needs the ffi extension, which is not loaded.');
        }

        return new PHPPixelConverter();
    }

    /** @throws ImageException When neither extension is loaded. */
    public function createAutoDriver(): PixelConverter
    {
        if (extension_loaded('drawlist')) {
            return new CPixelConverter();
        }
        if (extension_loaded('ffi')) {
            return new PHPPixelConverter();
        }

        throw new ImageException('The pixel converter needs the drawlist extension, or ffi for the php driver; neither is loaded.');
    }

    /** @throws ImageException When the config names no driver. */
    public function getDefaultDriver(): string
    {
        return config('images.converter') ?? throw ImageException::noDriverNamed('pixel converter', 'images.converter', $this->registered());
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
            throw ImageException::notRegistered('pixel converter', $driver, $this->registered());
        }

        return parent::createDriver($driver);
    }
}
