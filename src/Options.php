<?php

declare(strict_types=1);

namespace Emontis\JsonReallyPretty;

/**
 * Controls how {@see JsonReallyPretty::format()} lays out a document.
 *
 * The layout rule that gives the library its name is not optional: a container collapses onto one line unless it holds an
 * object somewhere inside it, so a plain record like { "id": 7, "name": "example" } stays a single line however long it
 * gets, while anything with real structure below it opens up. $maxItems and $maxWidth sit on top of that as hard caps for
 * people who do want a ceiling; both are off by default.
 */
final readonly class Options
{
    /**
     * @param string $indent          one level of indentation in an expanded container
     * @param int    $maxWidth        when greater than zero, expands any container whose one-line form would reach past
     *                                this column. The limit is best effort: a single string literal longer than that
     *                                still overflows its line, because JSON strings cannot be wrapped. A tab in $indent
     *                                counts as four columns.
     * @param int    $maxItems        when greater than zero, expands any container that holds more than this many members
     *                                or elements
     * @param bool   $spaceInBraces   pads inline objects, as { "a": 1 } rather than {"a": 1}
     * @param bool   $spaceInBrackets pads inline arrays, as [ 1, 2 ] rather than [1, 2]
     * @param bool   $sortKeys        emits object members in lexicographic order instead of the order they appear in the
     *                                input. Members with the same key keep theirs.
     * @param bool   $trailingNewline appends a final newline to the output
     */
    public function __construct(
        public string $indent = '    ',
        public int $maxWidth = 0,
        public int $maxItems = 0,
        public bool $spaceInBraces = true,
        public bool $spaceInBrackets = false,
        public bool $sortKeys = false,
        public bool $trailingNewline = true,
    ) {}
}
