<?php

declare(strict_types=1);

namespace Emontis\JsonReallyPretty\Internal;

use Emontis\JsonReallyPretty\Options;

/**
 * Lays out a document that the {@see Scanner} has approved and measured, so it never has to expect a syntax error.
 *
 * @internal
 */
final class Writer
{
    private int $pos = 0;

    /** The index in $boxes of the next container. */
    private int $box = 0;

    private string $out = '';

    private readonly bool $needsNormalizing;

    /** @param list<Box> $boxes */
    public function __construct(
        private readonly string $src,
        private readonly Options $options,
        private readonly array $boxes,
    ) {
        $this->needsNormalizing = Text::needsNormalizing($src);
    }

    public function write(): string
    {
        // A tab counts as four columns, so maxWidth breaks the same containers with tabs as with the default indentation
        $indentWidth = Text::width($this->options->indent) + 3 * substr_count($this->options->indent, "\t");

        /** @var list<Frame> $frames the containers that have begun and not ended yet, the innermost last */
        $frames = [];
        $frame  = null;
        $col    = 0; // the display column at which the next value starts
        $suffix = 0; // the width of what will follow it on the same line
        while (true) {
            $c = $this->next();
            if ($c === '{' || $c === '[') {
                $frames[] = $frame = $this->begin($frame, $col, $suffix);
            } else {
                $this->out .= $this->scalar();
            }

            while ($frame !== null && $frame->begun === $frame->box->count) {
                $this->out .= $frame->after . $frame->box->closingBracket;
                $this->pos  = $frame->box->end;
                $this->box  = $frame->box->next;
                array_pop($frames);
                $frame = $frames === [] ? null : $frames[\count($frames) - 1];
            }
            if ($frame === null) {
                break;
            }

            if ($frame->begun > 0) {
                $this->out .= ',' . $frame->between;
            }
            $col = $indentWidth * \count($frames);
            if ($frame->box->isObject) {
                $col += $this->key($frame);
            }
            $frame->begun++;
            $suffix = $frame->begun === $frame->box->count ? 0 : 1; // the comma
        }
        if ($this->options->trailingNewline) {
            $this->out .= "\n";
        }
        return $this->out;
    }

    /**
     * Writes the start of the next container, up to its first item. $suffix makes a container expand that only fits once
     * its trailing comma is ignored.
     */
    private function begin(?Frame $around, int $col, int $suffix): Frame
    {
        $box     = $this->boxes[$this->box++];
        $options = $this->options;

        // The structural rule comes first and is always in force; the width cap is only consulted when enabled
        $fits   = $options->maxWidth <= 0 || $col + $box->width + $suffix <= $options->maxWidth;
        $inline = $around?->inline === true || $box->count === 0 || !$box->open && $fits;

        // What goes before the first item, between two and after the last
        if ($inline) {
            $between = ' ';
            $padded  = $box->count > 0 && ($box->isObject ? $options->spaceInBraces : $options->spaceInBrackets);
            $before  = $after = $padded ? ' ' : '';
        } else {
            $after  = $around === null ? "\n" : $around->between; // the one around it is expanded as well
            $before = $between = $after . $options->indent;
        }

        $this->out .= $this->src[$this->pos++] . $before;
        $sorted = $box->isObject && $options->sortKeys ? $this->sortedMembers($box->count) : null;
        return new Frame($box, $inline, $between, $after, $sorted);
    }

    /** Writes the key of the next member and the colon after it. Returns their width, or 0 if nobody needs to know. */
    private function key(Frame $frame): int
    {
        if ($frame->sorted !== null) {
            [, $this->pos, $this->box] = $frame->sorted[$frame->begun];
        }
        $this->next();
        $key = $this->scalar();
        $this->out .= $key . ': ';
        return $this->options->maxWidth > 0 ? Text::width($key) + 2 : 0;
    }

    /**
     * Returns the $count members that start at the current position in the order of their keys. The ones with the same key
     * stay in the order they are in.
     *
     * @return list<array{string, int, int}> the key, where the member starts in the document and the index of the first box
     *                                       from there on
     */
    private function sortedMembers(int $count): array
    {
        $members = [];
        $box     = $this->box;
        for ($i = 0; $i < $count; $i++) {
            $this->next();
            $start     = $this->pos;
            $members[] = [Text::decode($this->token()), $start, $box];
            $c = $this->next();
            if ($c === '{' || $c === '[') {
                $this->pos = $this->boxes[$box]->end;
                $box       = $this->boxes[$box]->next;
            } else {
                $this->token();
            }
        }
        usort($members, static fn (array $a, array $b): int => strcmp($a[0], $b[0]));
        return $members;
    }

    /**
     * Moves to the next token and returns its first byte. Commas and colons can be skipped along with the whitespace, as
     * the scanner has made sure that they are where they belong.
     */
    private function next(): string
    {
        $c = $this->src[$this->pos];
        if ($c === ' ' || $c === ',' || $c === ':' || $c === "\n" || $c === "\r" || $c === "\t") {
            $this->pos += strspn($this->src, " ,:\n\r\t", $this->pos);
            $c = $this->src[$this->pos];
        }
        return $c;
    }

    /** Moves past the string, number, true, false or null at the current position and returns it as it is written. */
    private function scalar(): string
    {
        $token = $this->token();
        return $this->needsNormalizing && $token[0] === '"' ? Text::normalize($token) : $token;
    }

    /** Moves past the string, number, true, false or null at the current position and returns it as it is in the document. */
    private function token(): string
    {
        $start = $this->pos;
        if ($this->src[$start] === '"') {
            $this->pos++;
            while (true) {
                $this->pos += strcspn($this->src, '"\\', $this->pos);
                if ($this->src[$this->pos] === '"') {
                    break;
                }
                $this->pos += 2;
            }
            $this->pos++;
        } else {
            $this->pos += strcspn($this->src, " \n\r\t,]}", $this->pos);
        }
        return substr($this->src, $start, $this->pos - $start);
    }
}
