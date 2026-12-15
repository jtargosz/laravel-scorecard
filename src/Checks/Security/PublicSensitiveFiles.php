<?php

namespace Jtargosz\Scorecard\Checks\Security;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Engine\Context;
use Symfony\Component\Finder\Finder;

final class PublicSensitiveFiles extends Check
{
    /** Never meant to be public, wherever they are. */
    private const ANYWHERE = [
        '*.sql', '*.sql.gz', '*.sql.zip', '*.sqlite', '*.sqlite3', '*.db',
        '*.bak', '*.backup', '*.old', '*.orig', '*.swp', '*~',
        '*.log', 'error_log',
        'phpinfo.php', 'info.php', 'adminer*.php',
    ];

    /**
     * Archives are flagged only in the public root, where backups get
     * dropped. Downloads in subfolders and precompressed assets are fine.
     */
    private const ROOT_ARCHIVES = ['*.zip', '*.tar', '*.tar.gz', '*.tgz', '*.rar', '*.7z'];

    public function id(): string
    {
        return 'public-sensitive-files';
    }

    public function title(): string
    {
        return 'No backups, dumps or debug scripts in the public directory';
    }

    public function category(): Category
    {
        return Category::Security;
    }

    public function severity(): Severity
    {
        return Severity::High;
    }

    public function why(): string
    {
        return 'Database dumps, backups, logs and scripts such as phpinfo.php in public/ can be downloaded or run by anyone. Bots scan for these names all the time.';
    }

    public function fixSteps(): array
    {
        return [
            'Delete the files from public/. Keep backups outside the web root, for example in storage/app or off the server.',
            'If a database dump was exposed, treat the data and the passwords in it as leaked.',
        ];
    }

    public function run(Context $context): CheckResult
    {
        $public = $context->publicPath();

        if (! is_dir($public)) {
            return CheckResult::skipped('There is no public directory.');
        }

        $found = [];

        $anywhere = $this->finder($public)->depth('<= 3')->name(self::ANYWHERE);
        $root = $this->finder($public)->depth(0)->name(self::ROOT_ARCHIVES);

        foreach ([$anywhere, $root] as $finder) {
            foreach ($finder as $file) {
                $found[] = $context->relativePath($file->getPathname());
            }
        }

        $found = array_values(array_unique($found));
        sort($found);

        if ($found === []) {
            return CheckResult::passed();
        }

        return CheckResult::failed(...array_map(
            static fn (string $path): Issue => new Issue($path.' can be downloaded by anyone.', file: $path),
            $found
        ));
    }

    private function finder(string $public): Finder
    {
        // public/storage holds user uploads (storage:link), not app files.
        return (new Finder)
            ->files()
            ->in($public)
            ->ignoreDotFiles(false)
            ->ignoreUnreadableDirs()
            ->exclude('storage');
    }
}
