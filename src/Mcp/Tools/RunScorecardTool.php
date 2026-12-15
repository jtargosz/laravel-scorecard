<?php

namespace Jtargosz\Scorecard\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Jtargosz\Scorecard\Engine\ReportBuilder;
use Jtargosz\Scorecard\Report\AgentSummary;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class RunScorecardTool extends Tool
{
    use ReadsArguments;

    protected string $name = 'run_scorecard';

    protected string $title = 'Run Laravel Scorecard';

    protected string $description = 'Scores the app for security, performance and reliability (0-100) and returns the checks to fix, ordered by how many points each fix adds. Each fix has the file and line, why it matters, the steps and a verify command. Read-only.';

    public function handle(Request $request, ReportBuilder $builder): Response
    {
        $limit = (int) ($request->get('limit') ?? AgentSummary::DEFAULT_LIMIT);

        $report = $builder->build(
            $builder->profileFor($this->flag($request, 'production')),
            offline: $this->flag($request, 'offline'),
            baselinePath: $builder->baselinePath(),
        );

        return Response::text($this->json((new AgentSummary)->toArray($report, $limit)));
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'production' => $schema->boolean()
                ->description('Include the checks that only matter on a live server, such as debug mode, caches and drivers.')
                ->default(false),
            'offline' => $schema->boolean()
                ->description('Skip checks that need the network (composer audit).')
                ->default(false),
            'limit' => $schema->integer()
                ->description(sprintf('How many checks to fix to return, 1 to %d.', AgentSummary::MAX_LIMIT))
                ->default(AgentSummary::DEFAULT_LIMIT),
        ];
    }
}
