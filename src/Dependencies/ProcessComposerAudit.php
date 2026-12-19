<?php

namespace Jtargosz\Scorecard\Dependencies;

use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Runs `composer audit` and reads its JSON output. Composer exits with a
 * non-zero code when it finds advisories, so the output decides.
 */
final class ProcessComposerAudit implements ComposerAudit
{
    private const TIMEOUT = 120;

    public function audit(string $basePath, ?string $composer = null, bool $package = false): AuditResult
    {
        // An app is audited by its lock file. A package usually has none: its
        // consumers get whatever Composer resolves, which is what is installed
        // in vendor/ after composer update, without the dev packages.
        if ($package) {
            if (! is_file($basePath.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'composer'.DIRECTORY_SEPARATOR.'installed.json')) {
                return AuditResult::failed('Dependencies are not installed. Run composer update first.');
            }
        } elseif (! is_file($basePath.DIRECTORY_SEPARATOR.'composer.lock')) {
            return AuditResult::failed('There is no composer.lock to audit.');
        }

        $command = $this->command($basePath, $composer);

        if ($command === null) {
            return AuditResult::failed('Composer was not found. Pass its path with --composer=/path/to/composer.');
        }

        // Arguments as an array: no shell, no quoting problems on Windows.
        $process = new Process(
            [...$command, 'audit', ...($package ? ['--no-dev'] : ['--locked']), '--format=json', '--no-interaction', '--no-ansi'],
            $basePath,
            ['COMPOSER_NO_INTERACTION' => '1'],
            null,
            self::TIMEOUT
        );

        try {
            $process->run();
        } catch (Throwable $e) {
            return AuditResult::failed(sprintf('composer audit could not run (%s).', get_class($e)));
        }

        $result = AuditResult::fromJson($process->getOutput());

        if ($result->failure !== null && trim($process->getErrorOutput()) !== '') {
            $firstLine = strtok(trim($process->getErrorOutput()), "\n");

            return AuditResult::failed(sprintf('composer audit failed: %s', $firstLine === false ? 'unknown error' : $firstLine));
        }

        return $result;
    }

    /**
     * @return list<string>|null
     */
    private function command(string $basePath, ?string $composer): ?array
    {
        if ($composer !== null && $composer !== '') {
            return $this->invocation($composer);
        }

        // Finds composer, and composer.bat on Windows.
        $found = (new ExecutableFinder)->find('composer');

        if ($found !== null) {
            return [$found];
        }

        $phar = $basePath.DIRECTORY_SEPARATOR.'composer.phar';

        return is_file($phar) ? $this->invocation($phar) : null;
    }

    /**
     * @return list<string>
     */
    private function invocation(string $composer): array
    {
        return str_ends_with(strtolower($composer), '.phar') ? [PHP_BINARY, $composer] : [$composer];
    }
}
