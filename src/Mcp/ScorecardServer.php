<?php

namespace Jtargosz\Scorecard\Mcp;

use Jtargosz\Scorecard\Mcp\Tools\ExplainCheckTool;
use Jtargosz\Scorecard\Mcp\Tools\RunCheckTool;
use Jtargosz\Scorecard\Mcp\Tools\RunScorecardTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Tool;

/**
 * Local MCP server, started by the agent with `php artisan mcp:start laravel-scorecard`.
 * Registered only when laravel/mcp is installed (Laravel 12.41+). Every tool is read-only.
 */
final class ScorecardServer extends Server
{
    public const HANDLE = 'laravel-scorecard';

    protected string $name = 'Laravel Scorecard';

    /** Version of this MCP interface, not of the package. */
    protected string $version = '1.0.0';

    protected string $instructions = <<<'MARKDOWN'
        Scores this Laravel app for security, performance and reliability (0-100) and says what to fix.
        Call run_scorecard first. Fix the first item of "fixes", it raises the overall score the most,
        then call run_check with its check id to confirm the fix. explain_check returns the full docs of a check.
        Do not silence or disable checks and never print secret values. Pass production=true for server-only checks.
    MARKDOWN;

    /** @var array<int, class-string<Tool>> */
    protected array $tools = [
        RunScorecardTool::class,
        RunCheckTool::class,
        ExplainCheckTool::class,
    ];
}
