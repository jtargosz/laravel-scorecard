<?php

namespace Jtargosz\Scorecard\Checks\Reliability;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Engine\Context;

final class StorageLink extends Check
{
    /** Files that do not need to be served. */
    private const PLACEHOLDERS = ['.', '..', '.gitignore', '.gitkeep'];

    public function id(): string
    {
        return 'storage-link';
    }

    public function title(): string
    {
        return 'Storage links exist';
    }

    public function category(): Category
    {
        return Category::Reliability;
    }

    public function severity(): Severity
    {
        return Severity::Low;
    }

    public function why(): string
    {
        return 'Files on the public disk, such as uploaded avatars, are served through the public/storage link. Without it every such URL returns 404.';
    }

    public function fixSteps(): array
    {
        return [
            'Run `php artisan storage:link` on every server, for example in your deploy script.',
        ];
    }

    public function run(Context $context): CheckResult
    {
        $links = $context->config('filesystems.links');

        if (! is_array($links) || $links === []) {
            return CheckResult::skipped('No storage links are configured.');
        }

        $issues = [];

        foreach ($links as $link => $target) {
            if (! is_string($link) || ! is_string($target) || ! $this->hasFiles($target)) {
                // Nothing to serve yet, so a missing link breaks nothing.
                continue;
            }

            $path = $context->relativePath($link);

            if ($this->isBroken($link)) {
                $issues[] = new Issue(sprintf('The link %s is broken.', $path), file: $path);
            } elseif (! file_exists($link)) {
                $issues[] = new Issue(sprintf('The link %s does not exist.', $path), file: $path);
            } elseif (realpath($link) !== realpath($target)) {
                // realpath() also resolves junctions, which Windows uses for these links.
                $issues[] = new Issue(sprintf('%s does not point to %s.', $path, $context->relativePath($target)), file: $path);
            }
        }

        return $issues === [] ? CheckResult::passed() : CheckResult::failed(...$issues);
    }

    /**
     * A link whose target is gone. On Windows file_exists() is true for such
     * a link to a directory, so the target the link names is checked too.
     */
    private function isBroken(string $link): bool
    {
        if (! is_link($link)) {
            return false;
        }

        if (! file_exists($link)) {
            return true;
        }

        $target = @readlink($link);

        if ($target === false) {
            return false;
        }

        // Windows may name the target with the \\?\ or \??\ prefix of its
        // file API, which file_exists() does not understand.
        $target = (string) preg_replace('~^(\\\\\\\\\?\\\\|\\\\\?\?\\\\)UNC\\\\~', '\\\\\\\\', $target);
        $target = (string) preg_replace('~^(\\\\\\\\\?\\\\|\\\\\?\?\\\\)~', '', $target);

        if (preg_match('~^([a-zA-Z]:[\\\\/]|[\\\\/])~', $target) !== 1) {
            $target = dirname($link).DIRECTORY_SEPARATOR.$target;
        }

        return ! file_exists($target);
    }

    private function hasFiles(string $directory): bool
    {
        $entries = is_dir($directory) ? @scandir($directory) : false;

        return is_array($entries) && array_diff($entries, self::PLACEHOLDERS) !== [];
    }
}
