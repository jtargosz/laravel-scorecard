<?php

namespace Jtargosz\Scorecard;

use Composer\InstalledVersions;

final class Scorecard
{
    public const PACKAGE = 'jtargosz/laravel-scorecard';

    public const REPOSITORY_URL = 'https://github.com/jtargosz/laravel-scorecard';

    public static function docsUrl(string $checkId): string
    {
        return self::REPOSITORY_URL.'/blob/main/docs/checks/'.$checkId.'.md';
    }

    public static function version(): string
    {
        if (class_exists(InstalledVersions::class) && InstalledVersions::isInstalled(self::PACKAGE)) {
            $version = InstalledVersions::getPrettyVersion(self::PACKAGE);

            // The root package in a fresh checkout has no tag yet.
            if ($version !== null && ! str_contains($version, 'no-version-set')) {
                return $version;
            }
        }

        return 'dev';
    }
}
