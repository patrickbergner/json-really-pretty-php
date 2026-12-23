<?php

declare(strict_types=1);

namespace Emontis\JsonReallyPretty\Internal;

/**
 * A container that the writer has begun and not finished yet.
 *
 * @internal
 */
final class Frame
{
    /** How many of the members or elements have been begun. */
    public int $begun = 0;

    /**
     * @param bool                                $inline  whether it goes on one line, which settles it for everything inside
     * @param string                              $between what goes between two items, after the comma
     * @param string                              $after   what goes between the last item and the closing bracket
     * @param list<array{string, int, int}>|null  $sorted  see {@see Writer::sortedMembers()}, null if they stay as they are
     */
    public function __construct(
        public readonly Box $box,
        public readonly bool $inline,
        public readonly string $between,
        public readonly string $after,
        public readonly ?array $sorted,
    ) {}
}
