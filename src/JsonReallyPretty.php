<?php

declare(strict_types=1);

namespace Emontis\JsonReallyPretty;

use Emontis\JsonReallyPretty\Internal\Scanner;
use Emontis\JsonReallyPretty\Internal\Writer;

/**
 * Rewrites JSON documents with a layout that follows the shape of the data instead of putting every value on its own line.
 *
 * A container collapses onto a single line unless it holds an object somewhere inside it, so a flat record stays readable
 * as one line while anything with real structure below it opens up. The options `maxItems` and `maxWidth` add optional hard
 * caps that fall back to conventional one-member-per-line output.
 *
 * The rewrite is textual rather than a round trip through PHP values: key order, repeated keys and number formatting are
 * preserved exactly as written, which encoding a decoded value again would not do. Strings lose the escapes they do not
 * need and nothing else.
 */
final class JsonReallyPretty
{
    /**
     * Reformats a JSON document in UTF-8.
     *
     * It goes through the text twice and builds no tree of it: first to check the document and measure its objects and
     * arrays, then to copy it value by value, where the measurements tell which containers have to be broken up.
     *
     * @throws SyntaxException if the document cannot be read
     */
    public static function format(string $json, Options $options = new Options()): string
    {
        // Clearer than an error about the first NUL byte
        if (str_starts_with($json, "\xFE\xFF") || str_starts_with($json, "\xFF\xFE")) {
            throw new SyntaxException(1, 1, 'input looks UTF-16 encoded; only UTF-8 is supported');
        }
        // The byte order mark that editors on Windows like to add, which JSON does not allow
        if (str_starts_with($json, "\xEF\xBB\xBF")) {
            $json = substr($json, 3);
        }
        $boxes = new Scanner($json, $options)->scan();
        return new Writer($json, $options, $boxes)->write();
    }
}
