<?php

namespace Jtargosz\Scorecard\Checks\Security;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Engine\Context;
use Symfony\Component\Finder\Finder;

final class PublicSecretsExposed extends Check
{
    /** Templates without real values. */
    private const TEMPLATE_SUFFIXES = ['.example', '.sample', '.dist'];

    public function id(): string
    {
        return 'public-secrets-exposed';
    }

    public function title(): string
    {
        return 'No .env or .git files in the public directory';
    }

    public function category(): Category
    {
        return Category::Security;
    }

    public function severity(): Severity
    {
        return Severity::Critical;
    }

    public function why(): string
    {
        return 'Files in public/ can be downloaded by anyone. A .env file holds the app key and the database and API passwords, and a .git directory lets anyone download the source code and its history.';
    }

    public function fixSteps(): array
    {
        return [
            'Delete the files from public/. Keep .env in the project root, one level above public/.',
            'Rotate every secret that was in an exposed .env file: APP_KEY, database passwords and API tokens.',
            'Block dotfiles in the web server, for example `location ~ /\.(?!well-known).* { deny all; }` in nginx.',
        ];
    }

    public function run(Context $context): CheckResult
    {
        $public = $context->publicPath();

        if (! is_dir($public)) {
            return CheckResult::skipped('There is no public directory.');
        }

        $finder = (new Finder)
            ->in($public)
            ->depth('<= 1')
            ->ignoreDotFiles(false)
            ->ignoreVCS(false)
            ->ignoreUnreadableDirs()
            ->exclude('storage')
            ->name(['.env', '.env.*', '.git']);

        $found = [];

        foreach ($finder as $entry) {
            $name = $entry->getFilename();

            foreach (self::TEMPLATE_SUFFIXES as $suffix) {
                if (str_ends_with($name, $suffix)) {
                    continue 2;
                }
            }

            $found[] = $context->relativePath($entry->getPathname());
        }

        sort($found);

        if ($found === []) {
            return CheckResult::passed();
        }

        return CheckResult::failed(...array_map(
            static fn (string $path): Issue => new Issue($path.' can be downloaded by anyone.', file: $path),
            $found
        ));
    }
}
