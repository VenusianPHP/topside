<?php

namespace Surface\Typography\Drivers\PHP;

use Surface\Contracts\Typography\TypographyException;

/**
 * The table directory of an OpenType face or collection ('ttcf'). Reused by topside's php face, catalog and shaper.
 */
final class PHPSfnt
{
    /** @param array<int, PHPFontBytes> $tables tag uint32 => table bytes */
    private function __construct(
        public readonly PHPFontBytes $file,
        public readonly int $version,
        private readonly array $tables,
    ) {}

    public static function faceCount(PHPFontBytes $file): int
    {
        $tag = $file->u32(0);
        if (is_null($tag)) {
            throw new TypographyException("The file is {$file->length} bytes, too short for a font file's first 4.");
        }
        if ($tag === PHPFontBytes::tag('ttcf')) {
            $count = $file->u32(8);
            if (is_null($count)) {
                throw new TypographyException("The collection's header does not fit in its {$file->length} bytes.");
            }
            // No faces, more than one for each 32 bytes of the file (a 12-byte face header with one 16-byte table
            // record, and its 4-byte offset), or an offset table that runs past the file, is refused.
            if ($count === 0 || $count > intdiv($file->length, 32) || 12 + $count * 4 > $file->length) {
                throw new TypographyException("The collection says it has {$count} faces, which its {$file->length} bytes cannot hold.");
            }

            return $count;
        }
        if (! self::versionKnown($tag)) {
            throw new TypographyException(sprintf("The file's first 4 bytes, 0x%08X, are no OpenType face's or collection's.", $tag));
        }

        return 1;
    }

    public static function open(PHPFontBytes $file, int $index): self
    {
        $faces = self::faceCount($file);
        if ($index < 0 || $index >= $faces) {
            $noun = $faces === 1 ? 'face' : 'faces';
            throw new TypographyException("The file has {$faces} {$noun}; there is no face {$index}.");
        }
        $start = 0;
        if ($faces > 1 || $file->u32(0) === PHPFontBytes::tag('ttcf')) {
            $offset = $file->u32(12 + $index * 4);
            if (is_null($offset)) {
                throw new TypographyException("The collection's offset of face {$index} lies past its {$file->length} bytes.");
            }
            $start = $offset;
        }
        $version = $file->u32($start);
        $count = $file->u16($start + 4);
        if (is_null($version) || is_null($count)) {
            throw new TypographyException("Face {$index}'s table directory at byte {$start} lies past the file's {$file->length} bytes.");
        }
        if (! self::versionKnown($version)) {
            throw new TypographyException(sprintf("Face %d's first 4 bytes, 0x%08X, are no OpenType face's.", $index, $version));
        }
        if (! $file->fits($start + 12, $count * 16)) {
            throw new TypographyException("Face {$index}'s directory of {$count} tables lies past the file's {$file->length} bytes.");
        }
        $tables = [];
        for ($i = 0; $i < $count; $i++) {
            $record = $start + 12 + $i * 16;
            $tag = $file->u32($record);
            $offset = $file->u32($record + 8);
            $length = $file->u32($record + 12);
            $sub = $file->sub($offset, $length);
            if (is_null($sub)) {
                $name = PHPFontBytes::tagText($tag);
                throw new TypographyException("The '{$name}' table's {$length} bytes at byte {$offset} lie past the file's {$file->length}.");
            }
            if (! isset($tables[$tag])) {
                $tables[$tag] = $sub;
            }
        }

        return new self($file, $version, $tables);
    }

    public function table(string $tag): ?PHPFontBytes
    {
        return $this->tables[PHPFontBytes::tag($tag)] ?? null;
    }

    public function isOtto(): bool
    {
        return $this->version === PHPFontBytes::tag('OTTO');
    }

    private static function versionKnown(int $version): bool
    {
        return $version === 0x00010000
            || $version === PHPFontBytes::tag('OTTO')
            || $version === PHPFontBytes::tag('true');
    }
}
