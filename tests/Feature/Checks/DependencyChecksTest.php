<?php

namespace Jtargosz\Scorecard\Tests\Feature\Checks;

use DateTimeImmutable;
use Illuminate\Support\Facades\Artisan;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Reliability\AbandonedDependencies;
use Jtargosz\Scorecard\Checks\Security\FrameworkEol;
use Jtargosz\Scorecard\Checks\Security\PhpEol;
use Jtargosz\Scorecard\Checks\Security\VulnerableDependencies;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Checks\Status;
use Jtargosz\Scorecard\Compat\ComposerInfo;
use Jtargosz\Scorecard\Dependencies\Advisory;
use Jtargosz\Scorecard\Dependencies\AuditResult;
use Jtargosz\Scorecard\Dependencies\ComposerAudit;
use Jtargosz\Scorecard\Dependencies\ProcessComposerAudit;
use Jtargosz\Scorecard\Dependencies\SupportPolicy;
use Jtargosz\Scorecard\Engine\Context;
use Jtargosz\Scorecard\Engine\Profile;
use Jtargosz\Scorecard\Engine\Runner;
use Jtargosz\Scorecard\Tests\Fixtures\FakeComposerAudit;
use Jtargosz\Scorecard\Tests\TestCase;

class DependencyChecksTest extends TestCase
{
    public function test_no_advisories_passes(): void
    {
        $this->fakeAudit(AuditResult::of([]));

        $this->assertSame(Status::Passed, $this->runCheck(new VulnerableDependencies)->status);
    }

    public function test_advisories_are_grouped_per_package(): void
    {
        $this->fakeAudit(AuditResult::of([
            new Advisory('acme/lib', 'Low thing', 'CVE-2026-1', null, 'low'),
            new Advisory('acme/lib', 'XSS in the renderer', 'CVE-2026-2', null, 'high'),
            new Advisory('other/pkg', 'Unknown severity'),
        ]));

        $check = new VulnerableDependencies;
        $result = $this->runCheck($check);

        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame(Severity::High, $check->severity());
        $this->assertSame([
            'acme/lib has 2 security advisories, the most severe high: XSS in the renderer (CVE-2026-2).',
            'other/pkg has 1 security advisory: Unknown severity.',
        ], array_map(fn ($issue) => $issue->message, $result->issues));
        $this->assertSame('composer.lock', $result->issues[0]->file);
        $this->assertSame('acme/lib', $result->issues[0]->snippet);
    }

    public function test_a_critical_advisory_makes_the_check_critical(): void
    {
        $this->fakeAudit(AuditResult::of([new Advisory('acme/lib', 'RCE', 'CVE-2026-9', null, 'critical')]));

        $check = new VulnerableDependencies;
        $this->runCheck($check);

        $this->assertSame(Severity::Critical, $check->severity());
    }

    public function test_a_critical_advisory_caps_the_overall_score(): void
    {
        $this->fakeAudit(AuditResult::of([new Advisory('acme/lib', 'RCE', 'CVE-2026-9', null, 'critical')]));

        Artisan::call('scorecard', ['--format' => 'json', '--only' => 'vulnerable-dependencies,app-key-set']);
        $report = json_decode(Artisan::output(), true);

        $this->assertSame('critical', collect($report['checks'])->firstWhere('id', 'vulnerable-dependencies')['severity']);
        $this->assertLessThanOrEqual(49, $report['scores']['overall']);
    }

    public function test_a_failed_audit_skips_both_checks_with_the_reason(): void
    {
        $this->fakeAudit(AuditResult::failed('There is no composer.lock to audit.'));

        foreach ([new VulnerableDependencies, new AbandonedDependencies] as $check) {
            $result = $this->runCheck($check);

            $this->assertSame(Status::Skipped, $result->status);
            $this->assertSame('There is no composer.lock to audit.', $result->reason);
        }
    }

    public function test_offline_skips_the_audit(): void
    {
        $audit = $this->fakeAudit(AuditResult::of([new Advisory('acme/lib', 'X')]));

        $runs = (new Runner)->run([new VulnerableDependencies, new AbandonedDependencies], new Context($this->app, Profile::Development, ['offline' => true]));

        $this->assertSame([Status::Skipped, Status::Skipped], [$runs[0]->result->status, $runs[1]->result->status]);
        $this->assertSame(Runner::OFFLINE, $runs[0]->result->reason);
        $this->assertSame(0, $audit->calls);
    }

    public function test_the_audit_runs_once_per_run_and_gets_the_composer_option(): void
    {
        $audit = $this->fakeAudit(AuditResult::of([]));

        Artisan::call('scorecard', ['--composer' => '/opt/composer.phar', '--only' => 'vulnerable-dependencies,abandoned-dependencies']);

        $this->assertSame(1, $audit->calls);
        $this->assertSame('/opt/composer.phar', $audit->composer);
    }

    public function test_abandoned_lists_only_packages_the_app_requires(): void
    {
        $dir = $this->temporaryDirectory();
        file_put_contents($dir.'/composer.json', '{"require": {"php": "^8.2", "Fruitcake/Laravel-Cors": "^2.0"}, "require-dev": {"swiftmailer/swiftmailer": "^6.0"}}');
        $this->app->instance(ComposerInfo::class, new ComposerInfo(false, null, $dir.'/composer.json'));

        $this->fakeAudit(AuditResult::of([], [
            'fruitcake/laravel-cors' => null,
            'swiftmailer/swiftmailer' => 'symfony/mailer',
            'transitive/dependency' => null,
        ]));

        $result = $this->runCheck(new AbandonedDependencies);

        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame([
            'fruitcake/laravel-cors is abandoned and has no suggested replacement.',
            'swiftmailer/swiftmailer is abandoned, use symfony/mailer instead.',
        ], array_map(fn ($issue) => $issue->message, $result->issues));
    }

    public function test_process_audit_runs_composer_and_reads_its_output(): void
    {
        $dir = $this->temporaryDirectory();
        file_put_contents($dir.'/composer.lock', '{}');

        // A stand-in for composer.phar that checks its arguments and, like
        // Composer, exits with 1 when it finds advisories.
        file_put_contents($dir.'/fake-composer.phar', <<<'PHP'
<?php
$expected = ['audit', '--locked', '--format=json', '--no-interaction', '--no-ansi'];
if (array_slice($argv, 1) !== $expected || ! is_file(getcwd().'/composer.lock')) {
    fwrite(STDERR, "unexpected call\n");
    exit(2);
}
echo json_encode(['advisories' => ['acme/lib' => [['title' => 'Bad', 'cve' => 'CVE-1', 'severity' => 'high']]], 'abandoned' => []]);
exit(1);
PHP);

        $result = (new ProcessComposerAudit)->audit($dir, $dir.'/fake-composer.phar');

        $this->assertNull($result->failure);
        $this->assertSame('Bad (CVE-1)', $result->advisories[0]->describe());
    }

    public function test_process_audit_reports_composer_errors(): void
    {
        $dir = $this->temporaryDirectory();
        file_put_contents($dir.'/composer.lock', '{}');
        file_put_contents($dir.'/broken.phar', '<?php fwrite(STDERR, "The lock file is not up to date\\nmore\\n"); exit(1);');

        $result = (new ProcessComposerAudit)->audit($dir, $dir.'/broken.phar');

        $this->assertSame('composer audit failed: The lock file is not up to date', $result->failure);
    }

    public function test_process_audit_needs_a_lock_file(): void
    {
        $result = (new ProcessComposerAudit)->audit($this->temporaryDirectory(), 'composer');

        $this->assertSame('There is no composer.lock to audit.', $result->failure);
    }

    public function test_framework_eol(): void
    {
        $major = (int) explode('.', $this->app->version())[0];
        $this->usePolicy(laravel: [$major => '2025-02-04']);

        $next = $major + 1;
        $guide = "https://laravel.com/docs/{$next}.x/upgrade explains the upgrade to Laravel {$next}.";

        $result = $this->runAt('2026-11-30', new FrameworkEol);
        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame("Laravel {$major} stopped getting security fixes on 4 February 2025. {$guide}", $result->issues[0]->message);

        $this->assertSame(Status::Passed, $this->runAt('2025-02-04', new FrameworkEol)->status, 'the last day is still supported');

        // The note before the end points to the same guide.
        $context = $this->contextAt('2025-01-05');
        (new Runner)->run([new FrameworkEol], $context);
        $this->assertSame(["Laravel {$major} stops getting security fixes on 4 February 2025, in 30 days. Plan the upgrade. {$guide}"], $context->notes());
    }

    public function test_versions_newer_than_the_data_are_supported(): void
    {
        $this->usePolicy(laravel: [9 => '2024-02-06'], php: ['7.4' => '2022-11-28']);

        if ((int) explode('.', $this->app->version())[0] === 9) {
            $this->markTestSkipped('Needs a Laravel version that is not in the data.');
        }

        $this->assertSame(Status::Passed, $this->runAt('2030-01-01', new FrameworkEol)->status);
        $this->assertSame(Status::Passed, $this->runAt('2030-01-01', new PhpEol)->status);
    }

    public function test_php_eol_and_the_upgrade_note(): void
    {
        $this->usePolicy(php: ['8.1' => '2025-12-31']);
        $options = ['php_version' => '8.1.34'];

        $result = $this->runAt('2026-11-30', new PhpEol, $options);
        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame('PHP 8.1 stopped getting security fixes on 31 December 2025.', $result->issues[0]->message);

        $context = $this->contextAt('2025-11-01', $options);
        $this->assertSame(Status::Passed, (new Runner)->run([new PhpEol], $context)[0]->result->status);
        $this->assertSame(['PHP 8.1 stops getting security fixes on 31 December 2025, in 60 days. Plan the upgrade.'], $context->notes());

        $context = $this->contextAt('2025-06-01', $options);
        (new Runner)->run([new PhpEol], $context);
        $this->assertSame([], $context->notes(), 'no note more than 120 days ahead');
    }

    public function test_the_shipped_support_data_is_complete(): void
    {
        $policy = SupportPolicy::load();

        foreach ([9, 10, 11, 12, 13] as $major) {
            $this->assertNotNull($policy->laravelSecurityUntil($major), "Laravel {$major}");
        }

        foreach (['8.1', '8.2', '8.3', '8.4', '8.5', '8.6'] as $minor) {
            $this->assertNotNull($policy->phpSecurityUntil($minor), "PHP {$minor}");
        }

        $this->assertSame('2024-02-06', $policy->laravelSecurityUntil(9)?->format('Y-m-d'));
        $this->assertSame('2025-12-31', $policy->phpSecurityUntil('8.1')?->format('Y-m-d'));
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $policy->verifiedAt());
    }

    private function fakeAudit(AuditResult $result): FakeComposerAudit
    {
        $audit = new FakeComposerAudit($result);
        $this->app->instance(ComposerAudit::class, $audit);

        return $audit;
    }

    /**
     * @param  array<int, string>  $laravel
     * @param  array<string, string>  $php
     */
    private function usePolicy(array $laravel = [], array $php = []): void
    {
        $this->app->instance(SupportPolicy::class, new SupportPolicy([
            'verified_at' => '2026-11-30',
            'laravel' => array_map(fn (string $until) => ['released' => '2020-01-01', 'security_until' => $until], $laravel),
            'php' => array_map(fn (string $until) => ['released' => '2020-01-01', 'security_until' => $until], $php),
        ]));
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function contextAt(string $date, array $options = []): Context
    {
        return new Context($this->app, Profile::Development, $options, fn () => new DateTimeImmutable($date.' 15:00:00'));
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function runAt(string $date, Check $check, array $options = []): CheckResult
    {
        return (new Runner)->run([$check], $this->contextAt($date, $options))[0]->result;
    }
}
