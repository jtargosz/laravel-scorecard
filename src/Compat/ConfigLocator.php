<?php

namespace Jtargosz\Scorecard\Compat;

/**
 * Finds where a config key is set, so reports can point at a file and an
 * env variable instead of only a key. Reads config/*.php and .env.example,
 * never .env, so no secret value is ever read.
 *
 * Laravel 11+ apps often do not publish config files. Then the env variable
 * comes from a map of the framework defaults.
 */
final class ConfigLocator
{
    /** Env variables of framework config files that apps may not publish. */
    private const ENV = [
        'app.debug' => 'APP_DEBUG',
        'app.key' => 'APP_KEY',
        'app.url' => 'APP_URL',
        'cache.default' => 'CACHE_STORE',
        'cache.prefix' => 'CACHE_PREFIX',
        'queue.default' => 'QUEUE_CONNECTION',
        'hashing.driver' => 'HASH_DRIVER',
        'hashing.bcrypt.rounds' => 'BCRYPT_ROUNDS',
        'hashing.argon.memory' => 'ARGON_MEMORY',
        'hashing.argon.time' => 'ARGON_TIME',
        'session.driver' => 'SESSION_DRIVER',
        'session.http_only' => 'SESSION_HTTP_ONLY',
        'session.same_site' => 'SESSION_SAME_SITE',
        'session.secure' => 'SESSION_SECURE_COOKIE',
        'telescope.enabled' => 'TELESCOPE_ENABLED',
        'debugbar.enabled' => 'DEBUGBAR_ENABLED',
    ];

    /** @var array<string, list<string>|null> */
    private array $files = [];

    public function __construct(
        private string $basePath,
        private string $configPath,
    ) {}

    public function locate(string $key): ConfigLocation
    {
        $segments = explode('.', $key);
        $path = rtrim($this->configPath, '/\\').DIRECTORY_SEPARATOR.$segments[0].'.php';
        $lines = $this->lines($path);

        $file = null;
        $line = null;
        $env = null;
        $foundInFile = false;

        if ($lines !== null) {
            $file = $this->relative($path);
            $index = count($segments) > 1 ? $this->findKey($lines, array_slice($segments, 1)) : null;

            if ($index !== null) {
                $line = $index + 1;
                $env = $this->envOn($lines, $index);
                $foundInFile = true;
            }
        }

        // A published line without env() means the env variable does not apply.
        if (! $foundInFile) {
            $env = self::ENV[$key] ?? (preg_match('/^logging\.channels\.[^.]+\.level$/', $key) === 1 ? 'LOG_LEVEL' : null);
        }

        return new ConfigLocation($key, $file, $line, $env, $env !== null ? $this->envExampleLine($env) : null);
    }

    /**
     * @param  list<string>  $lines
     * @param  list<string>  $segments
     */
    private function findKey(array $lines, array $segments): ?int
    {
        $start = 0;
        $index = null;

        foreach ($segments as $segment) {
            $pattern = '/([\'"])'.preg_quote($segment, '/').'\1\s*=>/';
            $found = null;

            for ($i = $start, $count = count($lines); $i < $count; $i++) {
                if (! $this->isComment($lines[$i]) && preg_match($pattern, $lines[$i]) === 1) {
                    $found = $i;
                    break;
                }
            }

            if ($found === null) {
                return null;
            }

            $index = $found;
            $start = $found + 1;
        }

        return $index;
    }

    /**
     * @param  list<string>  $lines
     */
    private function envOn(array $lines, int $index): ?string
    {
        $pattern = '/\benv\(\s*[\'"]([A-Za-z0-9_]+)[\'"]/';

        $text = $lines[$index];

        // An unfinished entry such as `'key' => env(` continues on the next line.
        if (! str_ends_with(rtrim($text), ',') && isset($lines[$index + 1])) {
            $text .= ' '.$lines[$index + 1];
        }

        return preg_match($pattern, $text, $match) === 1 ? $match[1] : null;
    }

    /**
     * Comment lines of the doc blocks Laravel config files are full of.
     */
    private function isComment(string $line): bool
    {
        $line = ltrim($line);

        foreach (['|', '*', '//', '#', '/*'] as $prefix) {
            if (str_starts_with($line, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function envExampleLine(string $env): ?int
    {
        $lines = $this->lines(rtrim($this->basePath, '/\\').DIRECTORY_SEPARATOR.'.env.example');

        if ($lines === null) {
            return null;
        }

        $pattern = '/^\s*(?:export\s+)?'.preg_quote($env, '/').'\s*=/';

        foreach ($lines as $index => $line) {
            if (preg_match($pattern, $line) === 1) {
                return $index + 1;
            }
        }

        return null;
    }

    /**
     * @return list<string>|null
     */
    private function lines(string $path): ?array
    {
        if (! array_key_exists($path, $this->files)) {
            $lines = is_file($path) ? @file($path, FILE_IGNORE_NEW_LINES) : false;
            $this->files[$path] = $lines === false ? null : array_map(static fn (string $line): string => rtrim($line, "\r"), $lines);
        }

        return $this->files[$path];
    }

    private function relative(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $base = rtrim(str_replace('\\', '/', $this->basePath), '/').'/';

        return stripos($path, $base) === 0 ? substr($path, strlen($base)) : $path;
    }
}
