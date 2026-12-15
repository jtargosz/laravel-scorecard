<?php

namespace Jtargosz\Scorecard\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Jtargosz\Scorecard\Docs\CheckDocs;
use Jtargosz\Scorecard\Engine\CheckRegistry;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[IsIdempotent]
final class ExplainCheckTool extends Tool
{
    use ReadsArguments;

    protected string $name = 'explain_check';

    protected string $title = 'Explain a scorecard check';

    protected string $description = 'Returns the docs of one check in Markdown: why it matters, how to fix it per Laravel version, how to verify the fix and known false positives. Does not run anything.';

    public function handle(Request $request, CheckRegistry $registry): Response
    {
        $id = (string) $request->get('check');

        foreach ($registry->all() as $check) {
            if ($check->id() === $id) {
                return Response::text((new CheckDocs)->page($check));
            }
        }

        return Response::error(sprintf('Unknown check id "%s". Valid ids: %s.', $id, implode(', ', self::checkIds())));
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'check' => $schema->string()
                ->enum(self::checkIds())
                ->description('The check id, for example env-call-outside-config.')
                ->required(),
        ];
    }
}
