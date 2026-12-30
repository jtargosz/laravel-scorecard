<?php

namespace Jtargosz\Scorecard\Engine;

/**
 * The commands that reports and messages suggest. An app runs them with
 * Artisan. A package has no artisan file, so it runs them with Testbench and
 * --package, or from a Laravel app elsewhere with --root.
 */
final class Invocation
{
    /**
     * @param  string  $name  "scorecard" or "scorecard:baseline"
     * @param  string|null  $package  the directory of the scored package, null for an app
     */
    public static function command(string $name, ?string $package = null): string
    {
        if ($package === null) {
            return 'php artisan '.$name;
        }

        $directory = getcwd();

        if ($directory !== false && realpath($directory) === realpath($package)) {
            return 'vendor/bin/testbench '.$name.' --package';
        }

        return 'php artisan '.$name.' --package --root='.self::quote($package);
    }

    /**
     * An option value, in quotes when a shell would split or change it.
     */
    public static function quote(string $value): string
    {
        return preg_match('/[\s"\']/', $value) === 1 ? '"'.str_replace('"', '\"', $value).'"' : $value;
    }
}
