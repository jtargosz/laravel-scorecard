<?php

namespace Jtargosz\Scorecard\Tests\Feature\Checks;

use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Security\PublicSecretsExposed;
use Jtargosz\Scorecard\Checks\Security\PublicSensitiveFiles;
use Jtargosz\Scorecard\Checks\Status;
use Jtargosz\Scorecard\Tests\TestCase;

class PublicFilesChecksTest extends TestCase
{
    private string $public;

    protected function setUp(): void
    {
        parent::setUp();

        $this->public = $this->temporaryDirectory();
        $this->app->instance('path.public', $this->public);

        // A fresh skeleton.
        $this->putFile('index.php', '<?php');
        $this->putFile('.htaccess', 'RewriteEngine On');
        $this->putFile('favicon.ico', '');
        $this->putFile('robots.txt', '');
        $this->putFile('build/assets/app.js', '');
        $this->putFile('build/assets/app.js.gz', '');
    }

    public function test_a_fresh_public_directory_passes_both(): void
    {
        $this->assertSame(Status::Passed, $this->runCheck(new PublicSecretsExposed)->status);
        $this->assertSame(Status::Passed, $this->runCheck(new PublicSensitiveFiles)->status);
    }

    public function test_both_are_skipped_without_a_public_directory(): void
    {
        $this->app->instance('path.public', $this->public.DIRECTORY_SEPARATOR.'missing');

        $this->assertSame(Status::Skipped, $this->runCheck(new PublicSecretsExposed)->status);
        $this->assertSame(Status::Skipped, $this->runCheck(new PublicSensitiveFiles)->status);
    }

    public function test_env_files_and_git_directories_are_found(): void
    {
        $this->putFile('.env', 'APP_KEY=secret');
        $this->putFile('.env.backup', 'APP_KEY=secret');
        $this->putFile('.env.example', 'APP_KEY=');
        $this->putFile('.git/HEAD', 'ref: refs/heads/main');
        $this->putFile('admin/.env', 'DB_PASSWORD=secret');

        $result = $this->runCheck(new PublicSecretsExposed);

        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame(['.env', '.env.backup', '.git', 'admin/.env'], $this->names($result->issues));
        $this->assertStringEndsWith('.env can be downloaded by anyone.', $result->issues[0]->message);

        foreach ($result->issues as $issue) {
            $this->assertStringNotContainsString('secret', $issue->message);
        }
    }

    public function test_dumps_backups_logs_and_debug_scripts_are_found(): void
    {
        $this->putFile('dump.sql', '');
        $this->putFile('backups/db.sql.gz', '');
        $this->putFile('index.php.bak', '');
        $this->putFile('error_log', '');
        $this->putFile('phpinfo.php', '<?php phpinfo();');
        $this->putFile('tools/adminer-4.8.php', '');
        $this->putFile('site-backup.zip', '');

        $result = $this->runCheck(new PublicSensitiveFiles);

        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame(
            ['backups/db.sql.gz', 'dump.sql', 'error_log', 'index.php.bak', 'phpinfo.php', 'site-backup.zip', 'tools/adminer-4.8.php'],
            $this->names($result->issues)
        );
    }

    public function test_downloads_in_subfolders_and_user_uploads_are_fine(): void
    {
        $this->putFile('downloads/brochure.zip', '');
        $this->putFile('sitemap.xml.gz', '');
        $this->putFile('storage/exports/report.sql', '');

        $this->assertSame(Status::Passed, $this->runCheck(new PublicSensitiveFiles)->status);
    }

    /**
     * File paths relative to the public directory.
     *
     * @param  list<Issue>  $issues
     * @return list<string>
     */
    private function names(array $issues): array
    {
        $prefix = rtrim(str_replace('\\', '/', $this->public), '/').'/';

        return array_map(static fn ($issue): string => str_replace($prefix, '', (string) $issue->file), $issues);
    }

    private function putFile(string $path, string $contents): void
    {
        $full = $this->public.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $path);

        if (! is_dir(dirname($full))) {
            mkdir(dirname($full), 0775, true);
        }

        file_put_contents($full, $contents);
    }
}
