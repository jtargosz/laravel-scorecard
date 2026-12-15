<?php

namespace Jtargosz\Scorecard\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Jtargosz\Scorecard\Engine\ReportBuilder;
use Jtargosz\Scorecard\Report\JsonRenderer;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class RunCheckTool extends Tool
{
    use ReadsArguments;

    /** Issues returned at most; the rest are counted in moreIssues. */
    public const MAX_ISSUES = 100;

    protected string $name = 'run_check';

    protected string $title = 'Run one scorecard check';

    protected string $description = 'Runs one check and returns its status (passed, failed or skipped with a reason) and its issues. Use it to confirm a fix. Read-only.';

    public function handle(Request $request, ReportBuilder $builder): Response
    {
        $id = (string) $request->get('check');

        if ($builder->unknownIds([$id]) !== []) {
            return Response::error(sprintf('Unknown check id "%s". Valid ids: %s.', $id, implode(', ', $builder->knownIds())));
        }

        $report = $builder->build(
            $builder->profileFor($this->flag($request, 'production')),
            only: [$id],
            offline: $this->flag($request, 'offline'),
            baselinePath: $builder->baselinePath(),
        );

        $data = (new JsonRenderer)->toArray($report);
        $check = $data['checks'][0];

        // Docs fields the agent already has from run_scorecard or explain_check.
        unset($check['why'], $check['precision']);

        // Bounded, like run_scorecard: a legacy app can have hundreds of issues
        // in one check. New issues come first, so known ones cannot hide them.
        $new = [];
        $known = [];

        foreach (is_array($check['issues'] ?? null) ? $check['issues'] : [] as $issue) {
            if (is_array($issue) && ($issue['baselined'] ?? false) === true) {
                $known[] = $issue;
            } else {
                $new[] = $issue;
            }
        }

        $issues = array_merge($new, $known);
        $check['issues'] = $issues;

        if (count($issues) > self::MAX_ISSUES) {
            $check['issues'] = array_slice($issues, 0, self::MAX_ISSUES);
            $check['moreIssues'] = count($issues) - self::MAX_ISSUES;
            $check['moreNewIssues'] = max(0, count($new) - self::MAX_ISSUES);
        }

        return Response::text($this->json(['profile' => $data['profile'], 'check' => $check, 'notes' => $data['notes']]));
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'check' => $schema->string()
                ->enum(self::checkIds())
                ->description('The check id, for example sql-injection-raw.')
                ->required(),
            'production' => $schema->boolean()
                ->description('Use the production profile. Needed for production-only checks.')
                ->default(false),
            'offline' => $schema->boolean()
                ->description('Skip the check if it needs the network.')
                ->default(false),
        ];
    }
}
