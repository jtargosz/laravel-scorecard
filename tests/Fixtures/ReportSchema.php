<?php

namespace Jtargosz\Scorecard\Tests\Fixtures;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;

final class ReportSchema
{
    public const PATH = __DIR__.'/../../resources/schema/report-v1.schema.json';

    /**
     * @return string|null validation errors, null when the report is valid
     */
    public static function errors(string $json): ?string
    {
        $data = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        $result = (new Validator)->validate($data, (string) file_get_contents(self::PATH));

        if ($result->isValid()) {
            return null;
        }

        return (string) json_encode(
            (new ErrorFormatter)->format($result->error()),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
        );
    }
}
