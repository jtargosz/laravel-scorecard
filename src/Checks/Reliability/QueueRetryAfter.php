<?php

namespace Jtargosz\Scorecard\Checks\Reliability;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Engine\Context;

final class QueueRetryAfter extends Check
{
    /** Horizon and Laravel defaults. */
    private const DEFAULT_TIMEOUT = 60;

    private const DEFAULT_RETRY_AFTER = 90;

    public function id(): string
    {
        return 'queue-retry-after';
    }

    public function title(): string
    {
        return 'Queue jobs time out before they are retried';
    }

    public function category(): Category
    {
        return Category::Reliability;
    }

    public function severity(): Severity
    {
        return Severity::Medium;
    }

    public function why(): string
    {
        return 'When a worker timeout is not shorter than retry_after, a slow job is handed to a second worker while the first one still runs it. The job runs twice, for example charging a customer twice.';
    }

    public function fixSteps(): array
    {
        return [
            'Keep retry_after of each queue connection in config/queue.php a few seconds above the longest timeout of its Horizon supervisors, for example timeout 60 and retry_after 90.',
        ];
    }

    public function run(Context $context): CheckResult
    {
        $horizon = $context->config('horizon');

        if (! is_array($horizon)) {
            return CheckResult::skipped('Horizon is not installed.');
        }

        $supervisors = $this->supervisors($context, $horizon);

        if ($supervisors === []) {
            return CheckResult::skipped('Horizon has no supervisors for this environment.');
        }

        $issues = [];

        foreach ($supervisors as $name => $supervisor) {
            $connection = (string) ($supervisor['connection'] ?? 'redis');
            $timeout = (int) ($supervisor['timeout'] ?? self::DEFAULT_TIMEOUT);
            $retryAfter = (int) $context->config("queue.connections.{$connection}.retry_after", self::DEFAULT_RETRY_AFTER);

            if ($timeout >= $retryAfter) {
                $issues[] = new Issue(
                    sprintf(
                        'Horizon supervisor "%s" has timeout %d, but retry_after of the "%s" queue connection is %d.',
                        $name,
                        $timeout,
                        $connection,
                        $retryAfter
                    ),
                    configKey: "queue.connections.{$connection}.retry_after"
                );
            }
        }

        return $issues === [] ? CheckResult::passed() : CheckResult::failed(...$issues);
    }

    /**
     * Supervisors Horizon starts here: those of the current environment,
     * each merged over its defaults.
     *
     * @param  array<string, mixed>  $horizon
     * @return array<string, array<string, mixed>>
     */
    private function supervisors(Context $context, array $horizon): array
    {
        $environments = (array) ($horizon['environments'] ?? []);
        $environment = $context->app->environment();
        $current = $environments[$environment] ?? ($context->isProduction() ? ($environments['production'] ?? []) : []);
        $defaults = (array) ($horizon['defaults'] ?? []);
        $supervisors = [];

        foreach ((array) $current as $name => $config) {
            if (is_array($config)) {
                $supervisors[(string) $name] = array_replace((array) ($defaults[$name] ?? []), $config);
            }
        }

        return $supervisors;
    }
}
