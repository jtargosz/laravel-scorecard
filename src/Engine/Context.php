<?php

namespace Jtargosz\Scorecard\Engine;

use Closure;
use DateTimeImmutable;
use Illuminate\Contracts\Foundation\Application;

final class Context
{
    private Closure $clock;

    /**
     * @param  array<string, mixed>  $options  command options
     * @param  (Closure(): DateTimeImmutable)|null  $clock
     */
    public function __construct(
        public readonly Application $app,
        public readonly Profile $profile = Profile::Development,
        public readonly array $options = [],
        ?Closure $clock = null,
    ) {
        $this->clock = $clock ?? static fn (): DateTimeImmutable => new DateTimeImmutable;
    }

    public function isProduction(): bool
    {
        return $this->profile === Profile::Production;
    }

    public function config(string $key, mixed $default = null): mixed
    {
        return $this->app->make('config')->get($key, $default);
    }

    public function now(): DateTimeImmutable
    {
        return ($this->clock)();
    }

    /**
     * Path relative to the project root with forward slashes, so reports look
     * the same on Windows and Linux. Paths outside the project stay absolute.
     */
    public function relativePath(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $base = rtrim(str_replace('\\', '/', $this->app->basePath()), '/').'/';

        if (stripos($path, $base) === 0) {
            return substr($path, strlen($base));
        }

        return $path;
    }
}
