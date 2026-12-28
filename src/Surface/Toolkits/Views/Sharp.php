<?php

namespace Surface\Toolkits\Views;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Surface\Toolkits\Views\Sharp\Compiler;
use Surface\Toolkits\Views\Sharp\SharpCompileError;
use Surface\Contracts\Toolkits\Exceptions\ViewException;

final class Sharp
{
    /** @var array<string, class-string<Component>> */
    private array $classes = [];

    /** @var array<string, true> */
    private array $compiling = [];

    private Compiler $compiler;

    /**
     * @param list<string> $componentFolders
     */
    public function __construct(
        private readonly string $resources,
        private readonly string $cache,
        ?Compiler $compiler = null,
        private readonly array $componentFolders = ['components', 'layouts'],
    ) {
        $this->compiler = $compiler ?? new Compiler();
    }

    public function refresh(): void
    {
        $this->classes = [];
    }

    /**
     * @return class-string<Component>
     */
    public function view(string $name): string
    {
        if (preg_match('/^[\w-]+(\.[\w-]+)*$/D', $name) !== 1) {
            throw new ViewException("Invalid Sharp view name [{$name}].");
        }

        $relative = str_replace('.', '/', $name).'.sharp.php';
        $fullPath = "{$this->resources}/{$relative}";

        if (!is_file($fullPath)) {
            throw new ViewException("Sharp view [{$name}] not found at [{$fullPath}].");
        }

        return $this->loadFile($relative, $fullPath);
    }

    /**
     * Resolves a PascalCase component tag (e.g. StoryDrawer -> components/story-drawer.sharp.php)
     * across configured component folders, compiles it, and returns its FQCN.
     *
     * @return class-string<Component>
     */
    public function resolveComponent(string $tag, string $inTemplate): string
    {
        $kebab = strtolower((string) preg_replace('/(?<!^)[A-Z]/', '-$0', $tag));

        foreach ($this->componentFolders as $folder) {
            $trimmed = trim($folder, '/');
            $relative = $trimmed === '' ? "{$kebab}.sharp.php" : "{$trimmed}/{$kebab}.sharp.php";
            $fullPath = "{$this->resources}/{$relative}";

            if (is_file($fullPath)) {
                return $this->loadFile($relative, $fullPath);
            }
        }

        $searched = $this->componentFolders === [] ? '(none)' : implode(', ', $this->componentFolders);
        throw new SharpCompileError(
            "Unknown Sharp tag [<{$tag}>] in [{$inTemplate}]; searched component folders: {$searched}.",
        );
    }

    /**
     * Compiles every .sharp.php template under $this->resources.
     *
     * @return list<string> compiled cache file paths
     */
    public function compileAll(): array
    {
        if (!is_dir($this->resources)) {
            return [];
        }

        $compiled = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->resources));

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if (!$file->isFile() || !str_ends_with($file->getFilename(), '.sharp.php')) {
                continue;
            }

            $fullPath = $file->getPathname();
            $relative = ltrim(substr($fullPath, strlen($this->resources)), '/');
            $compiled[] = $this->compileFile($relative, $fullPath)['cacheFile'];
        }

        return $compiled;
    }

    /**
     * @return class-string<Component>
     */
    private function loadFile(string $relative, string $fullPath): string
    {
        if (isset($this->classes[$relative])) {
            return $this->classes[$relative];
        }

        $record = $this->compileFile($relative, $fullPath);

        if (!class_exists($record['fqcn'], false)) {
            require_once $record['cacheFile'];
        }

        return $this->classes[$relative] = $record['fqcn'];
    }

    /**
     * @return array{fqcn: class-string<Component>, cacheFile: string}
     */
    private function compileFile(string $relative, string $fullPath): array
    {
        $source = file_get_contents($fullPath);
        if ($source === false) {
            throw new ViewException("Could not read Sharp template [{$fullPath}].");
        }

        $hash = substr(sha1($relative.':'.$source), 0, 12);
        $base = preg_replace('/[^A-Za-z0-9]/', '_', str_replace('.sharp.php', '', $relative));
        $className = 'Sharp_'.$base.'_'.$hash;
        $cacheFile = "{$this->cache}/{$className}.php";

        if (isset($this->compiling[$relative])) {
            throw new SharpCompileError("Circular Sharp component reference involving [{$relative}].");
        }

        $this->compiling[$relative] = true;
        try {
            $result = $this->compiler->compile(
                $source,
                $className,
                resolveComponent: fn(string $tag, string $template): string => $this->resolveComponent($tag, $template),
                templateName: $relative,
            );
        } finally {
            unset($this->compiling[$relative]);
        }

        if (!is_dir($this->cache)) {
            mkdir($this->cache, 0775, true);
        }

        $this->keep($cacheFile, $result['code']);

        return [
            'fqcn' => $result['fqcn'],
            'cacheFile' => $cacheFile,
        ];
    }

    /**
     * Puts a compiled view in the cache, whole at once: another process of the application may be loading it at
     * this moment. One that is there already as it should be is left alone.
     */
    private function keep(string $file, string $code): void
    {
        if (is_file($file) && file_get_contents($file) === $code) {
            return;
        }

        $beside = $file.'.'.bin2hex(random_bytes(6));

        if (@file_put_contents($beside, $code) !== strlen($code) || !@rename($beside, $file)) {
            if (is_file($beside)) {
                @unlink($beside);
            }

            throw new ViewException("Could not write the compiled Sharp view [{$file}].");
        }
    }
}
