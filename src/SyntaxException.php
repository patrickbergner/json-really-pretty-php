<?php

declare(strict_types=1);

namespace Emontis\JsonReallyPretty;

/**
 * Tells where and why a document could not be read.
 *
 * It is a \JsonException, so what catches the exceptions of json_decode() and json_encode() catches this one as well.
 */
final class SyntaxException extends \JsonException
{
    /**
     * @param int    $jsonLine    the line of the offending character, counted from 1. The $line that every exception has
     *                            is the one in the PHP code.
     * @param int    $jsonColumn  its column, counted from 1 in characters, not bytes
     * @param string $description what is wrong there. The message has the position in front of it.
     */
    public function __construct(
        public readonly int $jsonLine,
        public readonly int $jsonColumn,
        public readonly string $description,
    ) {
        parent::__construct("{$jsonLine}:{$jsonColumn}: {$description}", JSON_ERROR_SYNTAX);
    }
}
