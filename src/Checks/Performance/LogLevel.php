<?php

namespace Jtargosz\Scorecard\Checks\Performance;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Engine\Context;

final class LogLevel extends Check
{
    private const MAX_STACK_DEPTH = 5;

    public function id(): string
    {
        return 'log-level';
    }

    public function title(): string
    {
        return 'Production logs skip debug messages';
    }

    public function category(): Category
    {
        return Category::Performance;
    }

    public function severity(): Severity
    {
        return Severity::Low;
    }

    public function productionOnly(): bool
    {
        return true;
    }

    public function why(): string
    {
        return 'At debug level every debug message is written to the log. That costs disk writes on each request, fills the disk and hides the errors you care about.';
    }

    public function fixSteps(): array
    {
        return [
            'Set LOG_LEVEL=warning (or info) in the production environment.',
        ];
    }

    public function run(Context $context): CheckResult
    {
        $default = $context->config('logging.default');

        if (! is_string($default) || ! is_array($context->config("logging.channels.{$default}"))) {
            return CheckResult::skipped('The default log channel is not configured.');
        }

        $issues = [];
        $this->inspect($context, $default, $issues, 0);

        return $issues === [] ? CheckResult::passed() : CheckResult::failed(...array_values($issues));
    }

    /**
     * @param  array<string, Issue>  $issues  keyed by channel, so each is reported once
     */
    private function inspect(Context $context, string $channel, array &$issues, int $depth): void
    {
        $config = $context->config("logging.channels.{$channel}");

        if (! is_array($config) || $depth > self::MAX_STACK_DEPTH) {
            return;
        }

        $driver = $config['driver'] ?? null;

        if ($driver === 'stack') {
            foreach ((array) ($config['channels'] ?? []) as $child) {
                if (is_string($child)) {
                    $this->inspect($context, $child, $issues, $depth + 1);
                }
            }

            return;
        }

        if ($driver === 'null') {
            return;
        }

        // Laravel logs at debug when a channel has no level.
        $level = strtolower((string) ($config['level'] ?? 'debug'));

        if ($level === 'debug') {
            $issues[$channel] = new Issue(
                sprintf('The log channel "%s" logs at debug level.', $channel),
                configKey: "logging.channels.{$channel}.level"
            );
        }
    }
}
