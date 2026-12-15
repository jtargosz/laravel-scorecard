<?php

namespace Jtargosz\Scorecard\Checks\Reliability;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Engine\Context;

final class WritableStorage extends Check
{
    public function id(): string
    {
        return 'writable-storage';
    }

    public function title(): string
    {
        return 'Storage and cache directories are writable';
    }

    public function category(): Category
    {
        return Category::Reliability;
    }

    public function severity(): Severity
    {
        return Severity::High;
    }

    public function why(): string
    {
        return 'Laravel writes compiled views, the framework cache, sessions and logs to these directories. If it cannot, pages fail with 500 errors.';
    }

    public function fixSteps(): array
    {
        return [
            'Create the missing directories: storage/framework/cache, storage/framework/sessions, storage/framework/views, storage/logs and bootstrap/cache.',
            'Give the web server user write access, for example `chown -R www-data:www-data storage bootstrap/cache` and `chmod -R ug+rwX storage bootstrap/cache`.',
            'If the config is cached, run `php artisan config:cache` again afterwards: Laravel resolves the compiled view path when it builds the config, and a cache built before storage/framework/views existed leaves the path empty.',
        ];
    }

    public function run(Context $context): CheckResult
    {
        $app = $context->app;
        $storage = rtrim($app->storagePath(), '/\\');
        $framework = $storage.DIRECTORY_SEPARATOR.'framework'.DIRECTORY_SEPARATOR;

        $required = [$storage, rtrim($app->bootstrapPath(), '/\\').DIRECTORY_SEPARATOR.'cache'];

        // config/view.php uses realpath(storage_path('framework/views')), which is
        // false when the directory is missing; Blade then fails on every view.
        $compiled = self::path($context->config('view.compiled'));
        $views = $compiled ?? $framework.'views';
        $required[] = $views;

        // The file session driver writes into this directory but never creates it.
        if ($context->config('session.driver') === 'file' && $context->routes()->hasSessionRoutes()) {
            $required[] = self::path($context->config('session.files')) ?? $framework.'sessions';
        }

        // Created on demand by some drivers, so only checked when present.
        $optional = [$framework.'cache', $framework.'sessions', $storage.DIRECTORY_SEPARATOR.'logs'];

        $issues = [];
        $checked = [];

        foreach ($required as $directory) {
            if (! $this->firstTime($directory, $checked)) {
                continue;
            }

            if (! is_dir($directory)) {
                $issues[] = $this->issue($context, $directory, 'does not exist');
            } elseif (! is_writable($directory)) {
                $issues[] = $this->issue($context, $directory, 'is not writable');
            }
        }

        foreach ($optional as $directory) {
            if ($this->firstTime($directory, $checked) && is_dir($directory) && ! is_writable($directory)) {
                $issues[] = $this->issue($context, $directory, 'is not writable');
            }
        }

        // The directory exists, but the path is still empty: the config cache
        // was built before the directory existed. Blade then throws "Please
        // provide a valid cache path." on every view.
        if ($compiled === null && is_dir($views)) {
            $issues[] = new Issue(
                'The compiled view path (view.compiled) is empty, so Blade cannot compile any view.',
                configKey: 'view.compiled'
            );
        }

        return $issues === [] ? CheckResult::passed() : CheckResult::failed(...$issues);
    }

    private static function path(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    /**
     * True the first time a directory comes up, so a required directory that
     * is also optional is reported once.
     *
     * @param  array<string, true>  $checked
     */
    private function firstTime(string $directory, array &$checked): bool
    {
        $key = rtrim(str_replace('\\', '/', $directory), '/');

        if (isset($checked[$key])) {
            return false;
        }

        $checked[$key] = true;

        return true;
    }

    private function issue(Context $context, string $directory, string $problem): Issue
    {
        $path = $context->relativePath($directory);

        return new Issue(sprintf('%s %s.', $path, $problem), file: $path);
    }
}
