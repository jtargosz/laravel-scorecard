<?php

namespace Jtargosz\Scorecard\Mcp\Tools;

use Jtargosz\Scorecard\Engine\CheckRegistry;
use Jtargosz\Scorecard\Report\JsonRenderer;
use Laravel\Mcp\Request;

trait ReadsArguments
{
    /**
     * The same flags as the JSON report, so a snippet that is not UTF-8
     * cannot turn the answer into an empty string, but without indentation,
     * which only costs the agent tokens.
     *
     * @param  array<string, mixed>  $data
     */
    private function json(array $data): string
    {
        return json_encode($data, (JsonRenderer::JSON_FLAGS & ~JSON_PRETTY_PRINT) | JSON_THROW_ON_ERROR);
    }

    private function flag(Request $request, string $name): bool
    {
        $value = $request->get($name);

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false;
    }

    /**
     * Ids of the built-in checks, for the input schemas.
     *
     * @return list<string>
     */
    private static function checkIds(): array
    {
        return array_map(static fn (string $class): string => (new $class)->id(), CheckRegistry::BUILT_IN);
    }
}
