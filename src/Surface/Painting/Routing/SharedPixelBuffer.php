<?php

namespace Surface\Painting\Routing;

use Surface\Contracts\Drawing\PixelMemory;

/**
 * Owns a POSIX shared memory object mapped into this process through ext-posi, so a worker process
 * reaches the same bytes: a painter's target, or an image or glyph run sent to it.
 */
final class SharedPixelBuffer
{
    private bool $open = true;

    public function __construct(
        public readonly string $name,
        public readonly int $fd,
        public readonly int $address,
        public readonly int $size,
        public readonly int $pitch,
        private readonly bool $owner,
    ) {}

    public static function create(int $width, int $height, int $bytes_per_pixel = 4): ?self
    {
        $pitch = $width * $bytes_per_pixel;

        return self::allocate(max(4096, $pitch * $height), $pitch);
    }

    /**
     * Makes a new shared memory object of $size bytes and maps it. $pitch is only carried along.
     */
    public static function allocate(int $size, int $pitch): ?self
    {
        if (!function_exists('shm_open') || !function_exists('mmap')) {
            return null;
        }

        $size = max(1, $size);
        $name = '/vp_'.getmypid().'_'.bin2hex(random_bytes(5));

        $fd = shm_open($name, O_CREAT | O_EXCL | O_RDWR, 0600);

        if ($fd < 0) {
            return null;
        }

        if (posix_ftruncate($fd, $size) !== 0) {
            posix_close($fd);
            shm_unlink($name);

            return null;
        }

        $address = mmap(0, $size, PROT_READ | PROT_WRITE, MAP_SHARED, $fd, 0);

        if ($address === false || $address === 0) {
            posix_close($fd);
            shm_unlink($name);

            return null;
        }

        return new self($name, $fd, $address, $size, $pitch, true);
    }

    public static function attach(string $name, int $size, int $pitch): ?self
    {
        if (!function_exists('shm_open') || !function_exists('mmap')) {
            return null;
        }

        $fd = shm_open($name, O_RDWR, 0);

        if ($fd < 0) {
            return null;
        }

        $address = mmap(0, $size, PROT_READ | PROT_WRITE, MAP_SHARED, $fd, 0);

        if ($address === false || $address === 0) {
            posix_close($fd);

            return null;
        }

        return new self($name, $fd, $address, $size, $pitch, false);
    }

    public function memory(): PixelMemory
    {
        return new PixelMemory($this->address, $this->pitch);
    }

    public function close(): void
    {
        if (!$this->open) {
            return;
        }

        $this->open = false;
        munmap($this->address, $this->size);
        posix_close($this->fd);

        if ($this->owner) {
            shm_unlink($this->name);
        }
    }

    public function __destruct()
    {
        $this->close();
    }
}
