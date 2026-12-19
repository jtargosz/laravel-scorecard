<?php

namespace Jtargosz\Scorecard\Compat;

/**
 * Where the code of a Composer package lives: the autoload directories in
 * its composer.json, plus the folders Laravel packages conventionally use
 * for config, migrations, routes and views. Tests and the Testbench
 * workbench are not the package's own code and are left out.
 */
final class PackageLayout
{
    /** Folders of a Laravel package besides its autoload directories. */
    private const CONVENTIONAL = ['config', 'database', 'routes', 'resources/views'];

    /** Never scanned, relative to the package root. */
    public const EXCLUDE = ['vendor', 'node_modules', 'tests', 'workbench', 'build', 'storage', 'bootstrap/cache'];

    /** @var array<string, mixed>|null */
    private ?array $composer = null;

    public function __construct(private string $root) {}

    /**
     * The directory of the package to score: the given one, or the current
     * directory. Null when it has no composer.json.
     */
    public static function resolveRoot(?string $option = null): ?string
    {
        $directory = $option !== null && $option !== '' ? $option : getcwd();
        $real = $directory === false ? false : realpath($directory);

        return $real !== false && is_file($real.DIRECTORY_SEPARATOR.'composer.json') ? $real : null;
    }

    public function exists(): bool
    {
        return is_file($this->root.DIRECTORY_SEPARATOR.'composer.json');
    }

    /**
     * The package name, such as "vendor/name".
     */
    public function name(): ?string
    {
        $name = $this->composer()['name'] ?? null;

        return is_string($name) && $name !== '' ? $name : null;
    }

    /**
     * Directories to scan, relative to the root, without duplicates.
     *
     * @return list<string>
     */
    public function paths(): array
    {
        $paths = [];

        foreach ($this->autoloadDirectories() as $directory) {
            $paths[$directory] = true;
        }

        foreach (self::CONVENTIONAL as $directory) {
            $paths[$directory] = true;
        }

        $existing = array_values(array_filter(
            array_keys($paths),
            fn (string $directory): bool => is_dir($this->root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $directory))
        ));

        // A package without autoload directories keeps its code in src/ by convention.
        return $existing === [] ? ['src'] : $existing;
    }

    /**
     * @return list<string>
     */
    private function autoloadDirectories(): array
    {
        $autoload = $this->composer()['autoload'] ?? null;

        if (! is_array($autoload)) {
            return [];
        }

        $directories = [];

        // PSR-4 maps a namespace to a directory or a list of them.
        foreach (is_array($autoload['psr-4'] ?? null) ? $autoload['psr-4'] : [] as $target) {
            foreach (is_array($target) ? $target : [$target] as $directory) {
                $directories[] = $directory;
            }
        }

        // Classmap entries are directories or single files; a file stands for its folder.
        foreach (is_array($autoload['classmap'] ?? null) ? $autoload['classmap'] : [] as $entry) {
            if (! is_string($entry)) {
                continue;
            }

            $directories[] = str_ends_with($entry, '.php') ? dirname($entry) : $entry;
        }

        $normalized = [];

        foreach ($directories as $directory) {
            $path = self::normalize($directory);

            if ($path !== null) {
                $normalized[$path] = true;
            }
        }

        return array_keys($normalized);
    }

    /**
     * "./src/", "src\\Http" and "src" as "src" and "src/Http"; null for the
     * root itself, an absolute path or one that leaves the package.
     */
    private static function normalize(mixed $directory): ?string
    {
        if (! is_string($directory)) {
            return null;
        }

        $segments = array_values(array_filter(
            explode('/', str_replace('\\', '/', $directory)),
            static fn (string $segment): bool => $segment !== '' && $segment !== '.'
        ));

        if ($segments === [] || in_array('..', $segments, true) || preg_match('~^([a-zA-Z]:|/)~', $directory) === 1) {
            return null;
        }

        return implode('/', $segments);
    }

    /**
     * @return array<string, mixed>
     */
    private function composer(): array
    {
        if ($this->composer === null) {
            $json = json_decode((string) @file_get_contents($this->root.DIRECTORY_SEPARATOR.'composer.json'), true);
            $this->composer = is_array($json) ? $json : [];
        }

        return $this->composer;
    }
}
