<?php

namespace Jtargosz\Scorecard\Checks\Performance;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Engine\Context;

final class QueueDriver extends Check
{
    private const QUEUED = [
        'Illuminate\Contracts\Queue\ShouldQueue',
        'Illuminate\Contracts\Queue\ShouldQueueAfterCommit',
    ];

    private const EXAMPLES = 3;

    public function id(): string
    {
        return 'queue-driver';
    }

    public function title(): string
    {
        return 'Queued work runs outside the web request';
    }

    public function category(): Category
    {
        return Category::Performance;
    }

    public function severity(): Severity
    {
        return Severity::Medium;
    }

    public function productionOnly(): bool
    {
        return true;
    }

    public function why(): string
    {
        return 'With the sync queue driver, jobs, mails and listeners marked ShouldQueue run inside the request. Users wait for them, and a failing job turns the page into an error.';
    }

    public function fixSteps(): array
    {
        return [
            'Set QUEUE_CONNECTION to database, redis or sqs in production. For database, create the jobs table first (`php artisan queue:table` on Laravel 9-10, included on Laravel 11+).',
            'Run a worker with `php artisan queue:work` under a process manager such as Supervisor, or use Horizon.',
        ];
    }

    public function run(Context $context): CheckResult
    {
        $connection = (string) $context->config('queue.default');
        $driver = $context->config("queue.connections.{$connection}.driver");

        if (! is_string($driver)) {
            return CheckResult::skipped(sprintf('The queue connection "%s" is not configured.', $connection));
        }

        if ($driver !== 'sync') {
            return CheckResult::passed();
        }

        $queued = $this->queuedClasses($context);

        if ($queued === []) {
            return CheckResult::passed();
        }

        return CheckResult::failed(new Issue(
            sprintf(
                'The default queue connection "%s" uses the sync driver, so %d queued %s run inside the web request, for example %s.',
                $connection,
                count($queued),
                count($queued) === 1 ? 'class' : 'classes',
                implode(', ', array_slice($queued, 0, self::EXAMPLES))
            ),
            configKey: 'queue.default'
        ));
    }

    /**
     * @return list<string>
     */
    private function queuedClasses(Context $context): array
    {
        $classes = [];

        foreach ($context->code()->phpFiles() as $file) {
            foreach ($file->classes as $class) {
                if (array_intersect($class['implements'], self::QUEUED) !== []) {
                    $classes[] = $class['name'];
                }
            }
        }

        sort($classes);

        return $classes;
    }
}
