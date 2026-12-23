<?php

declare(strict_types=1);

namespace Emontis\JsonReallyPretty\Internal;

/**
 * What the writer has to know about an object or array before it writes the first character of it. Scalars need no such
 * record: the writer copies them from the document as it comes across them.
 *
 * @internal
 */
final class Box
{
    /** Members or elements. */
    public int $count = 0;

    /**
     * The display width of the fully inline form, including the brackets and every separator inside. The strings are missing
     * in it if there is no limit to compare it with.
     */
    public int $width = 2;

    /**
     * Set if the container cannot go on one line however wide that may be: it has an object somewhere inside, or a
     * container in it, itself included, exceeds Options::$maxItems. Looking at everything inside keeps that limit
     * consistent: whatever is part of an inline container can be inline too.
     */
    public bool $open = false;

    /** The offset after the closing bracket. */
    public int $end = 0;

    /** The index of the first box after this one and those inside it. */
    public int $next = 0;

    public readonly string $closingBracket;

    public function __construct(public readonly bool $isObject)
    {
        $this->closingBracket = $isObject ? '}' : ']';
    }
}
