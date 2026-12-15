<?php

namespace Jtargosz\Scorecard\Compat;

use PhpParser\Lexer\Emulative;
use PhpParser\Parser;
use PhpParser\ParserFactory;

/**
 * Creates a parser with nikic/php-parser 4 or 5. Laravel 9 and 10 apps
 * often have version 4 locked through psysh or PHPUnit.
 */
final class PhpParserFactory
{
    /**
     * @param  bool  $withPositions  also record the byte offsets of each node
     *                               (startFilePos, endFilePos), to read its source text
     */
    public static function create(bool $withPositions = false): Parser
    {
        $factory = new ParserFactory;

        // Static analysis runs against version 5, where this is always true.
        // Version 5 always records the offsets.
        // @phpstan-ignore function.alreadyNarrowedType
        if (method_exists($factory, 'createForNewestSupportedVersion')) {
            return $factory->createForNewestSupportedVersion();
        }

        // Version 4 records the offsets only when its lexer is asked to.
        $lexer = null;

        if ($withPositions) {
            // @phpstan-ignore argument.type
            $lexer = new Emulative(['usedAttributes' => ['comments', 'startLine', 'endLine', 'startFilePos', 'endFilePos']]);
        }

        // Version 4: the PHP 7+ parser also reads PHP 8 code.
        // @phpstan-ignore method.notFound
        return $factory->create(constant(ParserFactory::class.'::PREFER_PHP7'), $lexer);
    }
}
