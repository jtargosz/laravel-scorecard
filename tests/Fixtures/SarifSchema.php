<?php

namespace Jtargosz\Scorecard\Tests\Fixtures;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;

/**
 * The official SARIF 2.1.0 schema, downloaded by tests/bin/fetch-sarif-schema.php.
 *
 * It declares draft-04, which opis/json-schema does not read. The schema
 * uses no draft-04-only keywords (boolean exclusiveMinimum and the like),
 * so it is validated as draft-07, with its "id" renamed to "$id".
 */
final class SarifSchema
{
    public const PATH = __DIR__.'/sarif-schema-2.1.0.json';

    /**
     * @return string|null validation errors, null when the log is valid
     */
    public static function errors(string $json): ?string
    {
        $schema = json_decode((string) file_get_contents(self::PATH), true, 512, JSON_THROW_ON_ERROR);
        $schema['$schema'] = 'http://json-schema.org/draft-07/schema#';

        if (isset($schema['id'])) {
            $schema['$id'] = $schema['id'];
            unset($schema['id']);
        }

        $validator = new Validator;
        $validator->setMaxErrors(5);

        $result = $validator->validate(
            json_decode($json, false, 512, JSON_THROW_ON_ERROR),
            (string) json_encode($schema)
        );

        if ($result->isValid()) {
            return null;
        }

        return (string) json_encode((new ErrorFormatter)->format($result->error()), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }
}
