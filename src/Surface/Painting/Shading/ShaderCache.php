<?php

namespace Surface\Painting\Shading;

use Closure;
use ReflectionClass;
use Surface\Contracts\Painting\Shading\ShaderStage;
use Surface\Contracts\Painting\Shading\ShaderSource;
use Surface\Contracts\Painting\Shading\NamesItsBuild;

/**
 * What shaders compiled to, kept in a folder so the next boot compiles nothing it has compiled
 * before. An entry is named by a hash of the source, the language asked for, and the build and code
 * of each compiler on the way, so a change to any of them is another entry and none goes stale.
 *
 * An entry is written beside its place and moved there, so a painter on another thread or in another
 * process never reads half of one. An entry that does not match its own checksum is compiled again.
 */
final class ShaderCache
{
    private bool $logged = false;

    /**
     * @param string|null $folder null or empty to keep nothing
     * @param Closure(string): void $log
     */
    public function __construct(
        private readonly ?string $folder,
        private readonly Closure $log,
    ) {}

    /**
     * The name an entry is kept by, or null when it cannot be: there is no folder, or a compiler on
     * the way does not name its build.
     *
     * @param list<ShaderCompileStep> $steps
     */
    public function name(ShaderSource $source, string $to, array $steps): ?string
    {
        if (is_null($this->folder) || ($this->folder === '') || empty($steps)) {
            return null;
        }

        $made_by = [];

        foreach ($steps as $step) {
            if (!($step->compiler instanceof NamesItsBuild)) {
                return null;
            }

            $file = (new ReflectionClass($step->compiler))->getFileName();
            $made_by[] = [$step->driver, $step->conversion->to, $step->compiler->build(), ($file === false) ? '' : hash_file('sha256', $file)];
        }

        return hash('sha256', serialize([$source->language, $source->stage->value, $source->entry, $source->bindings, $source->group, $source->code, $to, $made_by]));
    }

    public function read(string $name): ?ShaderSource
    {
        $file = $this->file($name);
        $kept = is_file($file) ? (string) file_get_contents($file) : '';
        $body = substr($kept, 64);

        if (($body === '') || !hash_equals(hash('sha256', $body), substr($kept, 0, 64))) {
            return null;
        }

        [$language, $stage, $code, $entry, $bindings, $group] = unserialize($body, ['allowed_classes' => false]);

        return new ShaderSource($language, ShaderStage::from($stage), $code, $entry, $bindings, $group);
    }

    /**
     * Keeps an entry. A folder that cannot be written is logged once, and shaders go on compiling.
     */
    public function write(string $name, ShaderSource $compiled): void
    {
        $body = serialize([$compiled->language, $compiled->stage->value, $compiled->code, $compiled->entry, $compiled->bindings, $compiled->group]);
        $kept = hash('sha256', $body).$body;
        $written = is_dir($this->folder)
            || (!file_exists($this->folder) && @mkdir($this->folder, 0755, true))
            || is_dir($this->folder);
        $beside = $this->file($name).'.'.bin2hex(random_bytes(6));
        $written = $written && is_writable($this->folder)
            && (@file_put_contents($beside, $kept) === strlen($kept))
            && @rename($beside, $this->file($name));

        if (!$written) {
            if (is_file($beside)) {
                @unlink($beside);
            }

            if (!$this->logged) {
                $this->logged = true;
                ($this->log)("Compiled shaders are not kept for the next boot: the folder config.painting.shader-cache names, [{$this->folder}], cannot be written.");
            }
        }
    }

    private function file(string $name): string
    {
        return "{$this->folder}/{$name}.shader";
    }
}
