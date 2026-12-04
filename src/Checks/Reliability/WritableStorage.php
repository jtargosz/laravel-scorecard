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
        ];
    }

    public function run(Context $context): CheckResult
    {
        $app = $context->app;
        $storage = rtrim($app->storagePath(), '/\\');

        $required = [$storage, rtrim($app->bootstrapPath(), '/\\').DIRECTORY_SEPARATOR.'cache'];

        $compiledViews = $context->config('view.compiled');
        if (is_string($compiledViews) && $compiledViews !== '') {
            $required[] = $compiledViews;
        }

        // Created on demand by some drivers, so only checked when present.
        $optional = [
            $storage.DIRECTORY_SEPARATOR.'framework'.DIRECTORY_SEPARATOR.'cache',
            $storage.DIRECTORY_SEPARATOR.'framework'.DIRECTORY_SEPARATOR.'sessions',
            $storage.DIRECTORY_SEPARATOR.'logs',
        ];

        $issues = [];

        foreach (array_unique($required) as $directory) {
            if (! is_dir($directory)) {
                $issues[] = $this->issue($context, $directory, 'does not exist');
            } elseif (! is_writable($directory)) {
                $issues[] = $this->issue($context, $directory, 'is not writable');
            }
        }

        foreach ($optional as $directory) {
            if (is_dir($directory) && ! is_writable($directory)) {
                $issues[] = $this->issue($context, $directory, 'is not writable');
            }
        }

        return $issues === [] ? CheckResult::passed() : CheckResult::failed(...$issues);
    }

    private function issue(Context $context, string $directory, string $problem): Issue
    {
        $path = $context->relativePath($directory);

        return new Issue(sprintf('%s %s.', $path, $problem), file: $path);
    }
}
