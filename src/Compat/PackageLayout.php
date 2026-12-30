<?php

namespace Jtargosz\Scorecard\Compat;

/**
 * Where the code of a Composer package lives: what its composer.json
 * autoloads, plus the folders Laravel packages conventionally use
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
     * Directories and single files to scan, relative to the root, without
     * duplicates. The root of the package is "".
     *
     * @return list<string>
     */
    public function paths(): array
    {
        $paths = [];

        // A package without an autoload section keeps its code in src/ by convention.
        foreach ([...($this->autoloadPaths() ?: ['src']), ...self::CONVENTIONAL] as $path) {
            $paths[$path] = true;
        }

        return array_values(array_filter(
            array_map('strval', array_keys($paths)),
            fn (string $path): bool => file_exists($this->root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $path))
        ));
    }

    /**
     * @return list<string>
     */
    private function autoloadPaths(): array
    {
        $autoload = $this->composer()['autoload'] ?? null;

        if (! is_array($autoload)) {
            return [];
        }

        $entries = [];

        // PSR-4 and PSR-0 map a namespace to a directory or a list of them.
        foreach (['psr-4', 'psr-0'] as $standard) {
            foreach (is_array($autoload[$standard] ?? null) ? $autoload[$standard] : [] as $target) {
                foreach (is_array($target) ? $target : [$target] as $directory) {
                    $entries[] = $directory;
                }
            }
        }

        // Classmap entries are directories or single files, "files" entries are files.
        foreach (['classmap', 'files'] as $type) {
            foreach (is_array($autoload[$type] ?? null) ? $autoload[$type] : [] as $entry) {
                $entries[] = $entry;
            }
        }

        $normalized = [];

        foreach ($entries as $entry) {
            $path = self::normalize($entry);

            if ($path !== null) {
                $normalized[$path] = true;
            }
        }

        return array_map('strval', array_keys($normalized));
    }

    /**
     * "./src/", "src\\Http" and "src" as "src" and "src/Http", and the root of
     * the package as ""; null for an absolute path or one that leaves it.
     */
    private static function normalize(mixed $path): ?string
    {
        if (! is_string($path) || preg_match('~^([a-zA-Z]:|[/\\\\])~', $path) === 1) {
            return null;
        }

        $segments = array_values(array_filter(
            explode('/', str_replace('\\', '/', $path)),
            static fn (string $segment): bool => $segment !== '' && $segment !== '.'
        ));

        return in_array('..', $segments, true) ? null : implode('/', $segments);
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
