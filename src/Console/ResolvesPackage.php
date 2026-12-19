<?php

namespace Jtargosz\Scorecard\Console;

use Jtargosz\Scorecard\Compat\PackageLayout;

/**
 * The --package and --root options shared by the scorecard commands.
 */
trait ResolvesPackage
{
    /**
     * @return array{0: string|null, 1: string|null} the package directory, null for an app, and an error message
     */
    private function package(): array
    {
        $root = $this->option('root');
        $root = is_string($root) && $root !== '' ? $root : null;

        if (! $this->option('package')) {
            return [null, $root !== null ? '--root needs --package.' : null];
        }

        if ($this->option('production')) {
            return [null, '--package and --production cannot be used together: a package has no production profile.'];
        }

        $resolved = PackageLayout::resolveRoot($root);

        if ($resolved === null) {
            return [null, sprintf(
                'There is no composer.json in %s. Run the command in the package directory or pass --root=<directory>.',
                $root ?? 'the current directory'
            )];
        }

        return [$resolved, null];
    }
}
