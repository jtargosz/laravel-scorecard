<?php

namespace Jtargosz\Scorecard\Compat;

use Composer\Autoload\ClassLoader;
use Composer\InstalledVersions;
use Illuminate\Contracts\Foundation\Application;
use ReflectionClass;
use Throwable;

/**
 * What Composer installed for the running app. Tests replace it by binding
 * an instance in the container.
 */
final class ComposerInfo
{
    /** @var array<string, string>|null */
    private ?array $classmap = null;

    /**
     * @param  bool|null  $devInstalled  null when Composer did not record it
     * @param  list<string>|null  $packages  installed package names; null asks Composer's InstalledVersions
     */
    public function __construct(
        public readonly ?bool $devInstalled,
        public readonly ?string $classmapPath,
        public readonly ?string $composerJsonPath,
        private readonly ?array $packages = null,
    ) {}

    public function isInstalled(string $package): bool
    {
        if ($this->packages !== null) {
            foreach ($this->packages as $installed) {
                if (strcasecmp($installed, $package) === 0) {
                    return true;
                }
            }

            return false;
        }

        try {
            return InstalledVersions::isInstalled($package);
        } catch (Throwable) {
            // Composer 1 or a custom autoloader.
            return false;
        }
    }

    /**
     * @param  string|null  $projectRoot  the project to read composer.json from, the app when null
     */
    public static function detect(Application $app, ?string $projectRoot = null): self
    {
        $dev = null;

        try {
            $root = InstalledVersions::getRootPackage();
            // Typed as always set, but missing in files written by early Composer 2 releases.
            // @phpstan-ignore function.alreadyNarrowedType
            $dev = array_key_exists('dev', $root) ? (bool) $root['dev'] : null;
        } catch (Throwable) {
            // Composer 1 or a custom autoloader.
        }

        $classmap = null;

        if (class_exists(ClassLoader::class)) {
            $path = dirname((string) (new ReflectionClass(ClassLoader::class))->getFileName()).DIRECTORY_SEPARATOR.'autoload_classmap.php';
            $classmap = is_file($path) ? $path : null;
        }

        $json = ($projectRoot ?? $app->basePath()).DIRECTORY_SEPARATOR.'composer.json';

        return new self($dev, $classmap, is_file($json) ? $json : null);
    }

    /**
     * PSR-4 namespaces of the app itself, such as "App\".
     *
     * @return list<string>
     */
    public function rootNamespaces(): array
    {
        if ($this->composerJsonPath === null) {
            return [];
        }

        $json = json_decode((string) @file_get_contents($this->composerJsonPath), true);
        $psr4 = is_array($json) ? ($json['autoload']['psr-4'] ?? []) : [];

        return array_values(array_filter(
            array_map('strval', array_keys(is_array($psr4) ? $psr4 : [])),
            static fn (string $namespace): bool => $namespace !== ''
        ));
    }

    /**
     * Lowercase names of the packages in require and require-dev.
     *
     * @return list<string>
     */
    public function rootRequirements(): array
    {
        if ($this->composerJsonPath === null) {
            return [];
        }

        $json = json_decode((string) @file_get_contents($this->composerJsonPath), true);

        if (! is_array($json)) {
            return [];
        }

        $packages = [];

        foreach (['require', 'require-dev'] as $section) {
            foreach (array_keys(is_array($json[$section] ?? null) ? $json[$section] : []) as $package) {
                if (str_contains((string) $package, '/')) {
                    $packages[] = strtolower((string) $package);
                }
            }
        }

        return $packages;
    }

    /**
     * The packages in require, without php and extensions, as lowercase name
     * => constraint. These are the ones a package decides about for its users.
     *
     * @return array<string, string>
     */
    public function runtimeRequirements(): array
    {
        if ($this->composerJsonPath === null) {
            return [];
        }

        $json = json_decode((string) @file_get_contents($this->composerJsonPath), true);
        $require = is_array($json) && is_array($json['require'] ?? null) ? $json['require'] : [];
        $packages = [];

        foreach ($require as $package => $constraint) {
            if (str_contains((string) $package, '/') && is_string($constraint)) {
                $packages[strtolower((string) $package)] = $constraint;
            }
        }

        return $packages;
    }

    /**
     * @return array<string, string>|null class => file, null when there is no classmap
     */
    public function classmap(): ?array
    {
        if ($this->classmapPath === null) {
            return null;
        }

        if ($this->classmap === null) {
            $map = (static fn (string $path): mixed => require $path)($this->classmapPath);
            $this->classmap = is_array($map) ? $map : [];
        }

        return $this->classmap;
    }
}
