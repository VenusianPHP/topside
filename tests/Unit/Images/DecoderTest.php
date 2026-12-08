<?php

declare(strict_types=1);

use Surface\Contracts\Images\ImageException;
use Surface\Contracts\NutsAndBolts\BitDepth;
use Surface\Contracts\NutsAndBolts\PixelFormat;
use Surface\Engines\PixelMemory;
use Surface\Images\Decoders\GdImageDecoder;
use Surface\Images\Decoders\ImageDecoderManager;
use Surface\Images\HeldImage;
use Surface\Images\Images;
use Surface\NutsAndBolts\FormatSpec;
use Venusian\Topside\Tests\Fakes\HeldMemory;
use Venusian\Topside\Tests\Fakes\Images\FakeDecoder;

/*
| Opening files: the gd driver over files gd itself writes here, the manager, and Images::open(). Pixels are premultiplied
| BGRA, written as hex, two digits a byte in memory order.
*/

beforeEach(function (): void {
    $this->files = sys_get_temp_dir().'/topside-images-'.bin2hex(random_bytes(6));
    mkdir($this->files);
});

afterEach(function (): void {
    array_map(unlink(...), glob("{$this->files}/*"));
    rmdir($this->files);
});

/** The gd driver, or the test skipped when it cannot be had. */
function gdDecoder(): GdImageDecoder
{
    if (! function_exists('mux_gd')) {
        test()->markTestSkipped('gd is not loaded, or no drawlist extension that reads its images is.');
    }

    return app('images.decoders')->driver('gd');
}

/** Memory no test reads. */
function decodedPixels(int $width = 3, int $height = 2, ?FormatSpec $format = null): PixelMemory
{
    return new PixelMemory(4096, $width, $height, $width * 4, $format ?? FormatSpec::bgra8Premultiplied(), new stdClass());
}

/** A file of this name that holds these bytes. */
function imageFile(string $name, string $bytes): string
{
    file_put_contents($path = test()->files.'/'.$name, $bytes);

    return $path;
}

/** Three truecolor pixels: red 200, green 100, blue 50, opaque; the same half see-through, gd's alpha 64; and clear. */
function threePixels(): GdImage
{
    $gd = imagecreatetruecolor(3, 1);
    imagealphablending($gd, false);
    imagesavealpha($gd, true);
    foreach ([0, 64, 127] as $x => $alpha) {
        imagesetpixel($gd, $x, 0, imagecolorallocatealpha($gd, 200, 100, 50, $alpha));
    }

    return $gd;
}

/** A PNG's chunk. */
function pngChunk(string $kind, string $bytes): string
{
    return pack('N', strlen($bytes)).$kind.$bytes.pack('N', crc32($kind.$bytes));
}

/** The four bytes of one pixel, as hex. */
function pixelHex(PixelMemory $memory, int $x, int $y): string
{
    return bin2hex(HeldMemory::read($memory->address + $y * $memory->stride + $x * 4, 4));
}

it('reads a png with its alpha', function (): void {
    $decoder = gdDecoder();
    imagepng(threePixels(), $path = "{$this->files}/alpha.png");
    $memory = $decoder->decode($path);

    // gd's alpha 64 is 255 - (128 + 1) = 126. Premultiplied, (c * 126 + 127) / 255: 99, 49, 25.
    expect([$memory->width, $memory->height, $memory->stride])->toBe([3, 1, 12])
        ->and($memory->format->equals(FormatSpec::bgra8Premultiplied()))->toBeTrue()
        ->and(pixelHex($memory, 0, 0))->toBe('3264c8ff')
        ->and(pixelHex($memory, 1, 0))->toBe('1931637e')
        ->and(pixelHex($memory, 2, 0))->toBe('00000000');
});

it('reads rows from the top', function (): void {
    $decoder = gdDecoder();
    $gd = imagecreatetruecolor(2, 2);
    imagesetpixel($gd, 1, 0, 0xFF0000);
    imagesetpixel($gd, 0, 1, 0x0000FF);
    imagepng($gd, $path = "{$this->files}/rows.png");
    $memory = $decoder->decode($path);

    expect(pixelHex($memory, 1, 0))->toBe('0000ffff')
        ->and(pixelHex($memory, 0, 1))->toBe('ff0000ff');
});

it('reads a palette png, and the color it makes clear', function (): void {
    $decoder = gdDecoder();
    $gd = imagecreate(2, 1);
    $clear = imagecolorallocate($gd, 255, 0, 0);
    imagesetpixel($gd, 1, 0, imagecolorallocate($gd, 200, 100, 50));
    imagecolortransparent($gd, $clear);
    imagepng($gd, $path = "{$this->files}/palette.png");
    $memory = $decoder->decode($path);

    expect(pixelHex($memory, 0, 0))->toBe('00000000')
        ->and(pixelHex($memory, 1, 0))->toBe('3264c8ff');
});

it('reads a truecolor png with one color that is clear', function (): void {
    $decoder = gdDecoder();
    // Two pixels of 8-bit RGB, red and blue, and a tRNS chunk that names red.
    $path = imageFile('key.png', "\x89PNG\r\n\x1a\n".pngChunk('IHDR', pack('NNCCCCC', 2, 1, 8, 2, 0, 0, 0)).pngChunk('tRNS', pack('nnn', 255, 0, 0))
        .pngChunk('IDAT', gzcompress("\0\xff\0\0\0\0\xff")).pngChunk('IEND', ''));
    $memory = $decoder->decode($path);

    expect(pixelHex($memory, 0, 0))->toBe('00000000')
        ->and(pixelHex($memory, 1, 0))->toBe('ff0000ff');
});

it('reads each kind gd was built to read', function (string $kind, int $off): void {
    $decoder = gdDecoder();
    $write = "image{$kind}";
    if (! function_exists($write)) {
        $this->markTestSkipped("gd was built without {$kind}.");
    }
    $gd = imagecreatetruecolor(16, 16);
    imagefilledrectangle($gd, 0, 0, 15, 15, 0xC86432);
    if (! @$write($gd, $path = "{$this->files}/image.{$kind}")) {
        $this->markTestSkipped("gd has no {$kind} encoder.");
    }
    $memory = $decoder->decode($path);
    [$blue, $green, $red, $alpha] = array_values(unpack('C4', hex2bin(pixelHex($memory, 8, 8))));

    expect([$memory->width, $memory->height, $alpha])->toBe([16, 16, 255])
        ->and(abs($red - 200))->toBeLessThanOrEqual($off)
        ->and(abs($green - 100))->toBeLessThanOrEqual($off)
        ->and(abs($blue - 50))->toBeLessThanOrEqual($off);
})->with(['png' => ['png', 0], 'jpeg' => ['jpeg', 6], 'gif' => ['gif', 8], 'webp' => ['webp', 8], 'bmp' => ['bmp', 0], 'avif' => ['avif', 8]]);

it('takes the kind from the file and not from its name', function (): void {
    $decoder = gdDecoder();
    imagepng(threePixels(), $path = "{$this->files}/named.jpg");

    expect($decoder->decode($path)->width)->toBe(3);
});

it('refuses a file that is no image it reads, and names the file and the decoder', function (string $bytes): void {
    $decoder = gdDecoder();
    $path = imageFile('not.png', $bytes);

    expect(fn () => $decoder->decode($path))->toThrow(ImageException::class, "The gd image decoder reads no image from '{$path}'.");
})->with([
    'empty' => [''],
    'text' => ['This is no image.'],
    'a png signature alone' => ["\x89PNG\r\n\x1a\n"],
    // A kind PHP knows and gd has no function for: a TIFF of one pixel's header.
    'tiff' => ["II*\0\x08\0\0\0\x02\0\x00\x01\x03\0\x01\0\0\0\x01\0\0\0\x01\x01\x03\0\x01\0\0\0\x01\0\0\0\0\0\0\0"],
]);

it('refuses a png cut short, and a path where nothing is', function (): void {
    $decoder = gdDecoder();
    ob_start();
    imagepng(threePixels());
    $png = ob_get_clean();
    $path = imageFile('cut.png', substr($png, 0, intdiv(strlen($png), 2)));

    expect(fn () => $decoder->decode($path))->toThrow(ImageException::class, "reads no image from '{$path}'")
        ->and(fn () => $decoder->decode("{$this->files}/none.png"))->toThrow(ImageException::class, 'reads no image from');
});

it('refuses a side past 65535 pixels', function (): void {
    $decoder = gdDecoder();
    imagepng(imagecreatetruecolor(65536, 1), $path = "{$this->files}/wide.png");

    expect(fn () => $decoder->decode($path))->toThrow(ImageException::class, 'An image of 65536 by 1 pixels cannot be held');
});

it('lets its memory go with the object answered', function (): void {
    $decoder = gdDecoder();
    imagepng(threePixels(), $path = "{$this->files}/alpha.png");
    $memory = $decoder->decode($path);
    $owner = WeakReference::create($memory->owner);

    expect($owner->get())->not->toBeNull();
    unset($memory);
    expect($owner->get())->toBeNull();
});

it('is registered once, under its name and its class, and gives gd by default', function (): void {
    expect(app('images.decoders'))->toBeInstanceOf(ImageDecoderManager::class)
        ->and(app(ImageDecoderManager::class))->toBe(app('images.decoders'))
        ->and(config('images.decoder'))->toBe('gd');
    gdDecoder();
    expect(app('images.decoders')->driver())->toBeInstanceOf(GdImageDecoder::class);
});

it('refuses gd where it cannot be had, and says what is missing', function (): void {
    if (function_exists('mux_gd')) {
        $this->markTestSkipped('It can be had here.');
    }
    $missing = match (true) {
        ! extension_loaded('gd') => 'needs the gd extension, which is not loaded',
        ! extension_loaded('drawlist') => 'needs the drawlist extension, which is not loaded',
        default => 'needs a drawlist extension built with gd.h',
    };

    expect(fn () => app('images.decoders')->driver('gd'))->toThrow(ImageException::class, $missing);
});

it('refuses a name not registered, and no name, and lists those that are', function (): void {
    app('images.decoders')->extend('first', fn () => new FakeDecoder(decodedPixels()));
    expect(fn () => app('images.decoders')->driver('other'))
        ->toThrow(ImageException::class, "No image decoder driver is registered as 'other'. Registered: first, gd.");

    topside(['images' => ['decoder' => null]]);
    expect(fn () => app('images.decoders')->driver())
        ->toThrow(ImageException::class, 'No image decoder driver is named in images.decoder. Registered: gd.');
});

/** The application opening files with a decoder that answers $memory. */
function openingWith(PixelMemory $memory): FakeDecoder
{
    topside(['images' => ['decoder' => 'fake']]);
    $decoder = new FakeDecoder($memory);
    app('images.decoders')->extend('fake', fn () => $decoder);

    return $decoder;
}

it('opens a file with the decoder its config names, once, over the decoder\'s own memory', function (): void {
    $memory = decodedPixels();
    $decoder = openingWith($memory);
    $path = imageFile('any', '');
    $image = Images::open($path);

    expect($image)->toBeInstanceOf(HeldImage::class)
        ->and($image->size())->toBe([3, 2])
        ->and($image->pixels(FormatSpec::bgra8Premultiplied()))->toBe($memory)
        ->and($image->pixels(FormatSpec::bgra8Premultiplied()))->toBe($memory)
        ->and($decoder->decoded)->toBe([realpath($path)]);
});

it('hands the decoder an absolute path', function (): void {
    $decoder = openingWith(decodedPixels());
    $path = imageFile('any', '');
    $from = getcwd();
    chdir($this->files);
    try {
        Images::open('any');
    } finally {
        chdir($from);
    }

    expect($decoder->decoded)->toBe([realpath($path)]);
});

it('refuses what is no file that can be read, and asks no decoder', function (string $name): void {
    $decoder = openingWith(decodedPixels());

    expect(fn () => Images::open($this->files.$name))->toThrow(ImageException::class, "There is no file that can be read at '{$this->files}{$name}'.")
        ->and($decoder->decoded)->toBe([]);
})->with(['nothing there' => '/none.png', 'a directory' => '', 'a null byte' => "/a\0.png"]);

it('refuses pixels of a decoder that an image cannot hold', function (): void {
    openingWith(decodedPixels(65536, 1));
    expect(fn () => Images::open(imageFile('any', '')))->toThrow(ImageException::class, 'An image of 65536 by 1 pixels cannot be held');

    openingWith(decodedPixels(format: new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B16)));
    expect(fn () => Images::open(imageFile('any', '')))->toThrow(ImageException::class, 'An image does not hold');
});

it('keeps what it opened when the file changes, and opens the new one', function (): void {
    gdDecoder();
    $path = imageFile('logo.png', '');
    $gd = imagecreatetruecolor(1, 1);
    imagesetpixel($gd, 0, 0, 0xFF0000);
    imagepng($gd, $path);
    $first = Images::open($path);
    imagesetpixel($gd, 0, 0, 0x0000FF);
    imagepng($gd, $path);

    expect(pixelHex($first->pixels(FormatSpec::bgra8Premultiplied()), 0, 0))->toBe('0000ffff')
        ->and(pixelHex(Images::open($path)->pixels(FormatSpec::bgra8Premultiplied()), 0, 0))->toBe('ff0000ff');
});

it('gives a file in another format, converted once', function (): void {
    gdDecoder();
    imagepng(threePixels(), $path = "{$this->files}/alpha.png");
    $image = Images::open($path);
    $memory = $image->pixels(FormatSpec::rgba8Premultiplied());

    expect(pixelHex($memory, 0, 0))->toBe('c86432ff')
        ->and($image->pixels(FormatSpec::rgba8Premultiplied()))->toBe($memory);
});
