<?php

declare(strict_types=1);

namespace Emontis\JsonReallyPretty\Internal;

use Emontis\JsonReallyPretty\Options;
use Emontis\JsonReallyPretty\SyntaxException;

/**
 * Checks a document and measures its containers.
 *
 * @internal
 */
final class Scanner
{
    /**
     * How deep objects and arrays can nest. Nothing here depends on it, but the Go library, which is recursive, needs a
     * limit, and both are meant to accept the same documents.
     */
    private const MAX_DEPTH = 10000;

    private const NOT_UTF8 = 'input is not valid UTF-8; only UTF-8 is supported';

    /** What cannot stand for itself in a string: the quote that ends it, the backslash and the control characters. */
    private const SPECIAL = "\"\\\x00\x01\x02\x03\x04\x05\x06\x07\x08\x09\x0A\x0B\x0C\x0D\x0E\x0F"
        . "\x10\x11\x12\x13\x14\x15\x16\x17\x18\x19\x1A\x1B\x1C\x1D\x1E\x1F";

    private int $pos = 0;

    /** @var list<Box> in the order in which the containers start */
    private array $boxes = [];

    private readonly int $length;
    private readonly int $firstInvalidByte;
    private readonly bool $needsWidth;

    public function __construct(private readonly string $src, private readonly Options $options)
    {
        $this->length           = \strlen($src);
        $this->firstInvalidByte = Text::firstInvalidByte($src);
        $this->needsWidth       = $options->maxWidth > 0;
    }

    /**
     * Returns the boxes of all containers in the document.
     *
     * @return list<Box>
     *
     * @throws SyntaxException
     */
    public function scan(): array
    {
        $this->value();
        // Without this, a document like `{"a":1} garbage` would be silently truncated on write
        $this->peek();
        if ($this->pos < $this->length) {
            throw $this->fail('unexpected data after top-level JSON value');
        }
        return $this->boxes;
    }

    /** Scans the value that the document consists of. */
    private function value(): void
    {
        /** @var list<Box> $around the containers that have begun and not ended yet, the innermost last */
        $around = [];
        while (true) {
            $c = $this->peek();
            if ($c === '{' || $c === '[') {
                if (\count($around) === self::MAX_DEPTH) {
                    throw $this->fail('exceeded max depth');
                }
                $this->boxes[] = $around[] = $box = new Box($c === '{');
                $this->pos++;
                if ($this->peek() !== $box->closingBracket) {
                    $this->item($box);
                    continue;
                }
            } else {
                $width = $this->scalar($c);
                if ($around === []) {
                    return;
                }
                $box = $around[\count($around) - 1];
                $box->count++;
                $box->width += $width;
            }

            // The container has got another item, or has none at all. If it ends here, it is an item of the one around it,
            // which may end here too, and so on.
            while (($c = $this->peek()) === $box->closingBracket) {
                $this->pos++;
                $this->finish($box);
                array_pop($around);
                if ($around === []) {
                    return;
                }
                $inner = $box;
                $box = $around[\count($around) - 1];
                $box->count++;
                $box->width += $inner->width;
                $box->open = $box->open || $inner->open || $inner->isObject;
            }
            if ($c !== ',') {
                throw $this->unexpected($box->isObject ? 'after object key:value pair' : 'after array element');
            }
            $this->pos++;
            $box->width += 2; // `, `
            $this->item($box);
        }
    }

    /** Scans what an item of $box has in front of its value, which is the key in an object. */
    private function item(Box $box): void
    {
        if (!$box->isObject) {
            return;
        }
        if ($this->peek() !== '"') {
            throw $this->unexpected('looking for beginning of object key string');
        }
        $box->width += $this->text() + 2; // `: `
        if ($this->peek() !== ':') {
            throw $this->unexpected('after object key');
        }
        $this->pos++;
    }

    private function finish(Box $box): void
    {
        if ($box->count > 0 && ($box->isObject ? $this->options->spaceInBraces : $this->options->spaceInBrackets)) {
            $box->width += 2;
        }
        if ($this->options->maxItems > 0 && $box->count > $this->options->maxItems) {
            $box->open = true;
        }
        $box->end  = $this->pos;
        $box->next = \count($this->boxes);
    }

    /** Scans a value that starts with $c and is no container. Returns its display width in the output. */
    private function scalar(string $c): int
    {
        return match ($c) {
            '"' => $this->text(),
            '-', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' => $this->number(),
            't' => $this->literal('true'),
            'f' => $this->literal('false'),
            'n' => $this->literal('null'),
            default => throw $this->unexpected('looking for beginning of value'),
        };
    }

    /** Scans a string. Returns its display width in the output, or 0 if nobody needs to know. */
    private function text(): int
    {
        $start = $this->pos++;
        while (true) {
            $this->pos += strcspn($this->src, self::SPECIAL, $this->pos);
            if ($this->pos > $this->firstInvalidByte) {
                $this->pos = $this->firstInvalidByte;
                throw $this->fail(self::NOT_UTF8);
            }
            $c = $this->at();
            if ($c === '"') {
                break;
            }
            if ($c !== '\\') { // also the end of the document
                throw $this->unexpected('in string literal');
            }
            $this->escape();
        }
        $this->pos++;
        return $this->needsWidth ? Text::width(Text::normalize(substr($this->src, $start, $this->pos - $start))) : 0;
    }

    private function escape(): void
    {
        $this->pos++;
        switch ($this->at()) {
            case '"': case '\\': case '/': case 'b': case 'f': case 'n': case 'r': case 't':
                $this->pos++;
                break;
            case 'u':
                $digits = strspn($this->src, '0123456789ABCDEFabcdef', $this->pos + 1, 4);
                $this->pos += 1 + $digits;
                if ($digits < 4) {
                    throw $this->unexpected('in \u hexadecimal character escape');
                }
                break;
            default:
                throw $this->unexpected('in string escape code');
        }
    }

    private function number(): int
    {
        $start = $this->pos;
        if ($this->at() === '-') {
            $this->pos++;
        }
        if ($this->at() === '0') {
            $this->pos++; // no digits can follow a leading zero
        } else {
            $this->digits('in numeric literal');
        }
        if ($this->at() === '.') {
            $this->pos++;
            $this->digits('after decimal point in numeric literal');
        }
        $c = $this->at();
        if ($c === 'e' || $c === 'E') {
            $this->pos++;
            $c = $this->at();
            if ($c === '+' || $c === '-') {
                $this->pos++;
            }
            $this->digits('in exponent of numeric literal');
        }
        return $this->pos - $start;
    }

    /** Moves past the digits at the current position. There has to be one at least. */
    private function digits(string $context): void
    {
        $count = strspn($this->src, '0123456789', $this->pos);
        if ($count === 0) {
            throw $this->unexpected($context);
        }
        $this->pos += $count;
    }

    private function literal(string $want): int
    {
        $length = \strlen($want);
        for ($i = 0; $i < $length; $i++) {
            if ($this->at() !== $want[$i]) {
                throw $this->unexpected("in literal {$want} (expecting '{$want[$i]}')");
            }
            $this->pos++;
        }
        return $length;
    }

    /** Returns the byte at the current position, or an empty string at the end of the document. */
    private function at(): string
    {
        return $this->src[$this->pos] ?? '';
    }

    /** Moves past whitespace and returns the byte after it like {@see at()}. */
    private function peek(): string
    {
        $c = $this->src[$this->pos] ?? '';
        if ($c === ' ' || $c === "\n" || $c === "\r" || $c === "\t") {
            $this->pos += strspn($this->src, " \n\r\t", $this->pos);
            $c = $this->src[$this->pos] ?? '';
        }
        return $c;
    }

    /** Reports the character at the current position, or that there is none anymore. */
    private function unexpected(string $context): SyntaxException
    {
        if ($this->pos >= $this->length) {
            return $this->fail('unexpected end of JSON input');
        }
        if ($this->pos === $this->firstInvalidByte) {
            return $this->fail(self::NOT_UTF8);
        }
        $lead = \ord($this->src[$this->pos]);
        $size = $lead < 0x80 ? 1 : ($lead < 0xE0 ? 2 : ($lead < 0xF0 ? 3 : 4));
        return $this->fail('invalid character ' . Text::quote(substr($this->src, $this->pos, $size)) . ' ' . $context);
    }

    private function fail(string $description): SyntaxException
    {
        $before = substr($this->src, 0, $this->pos);
        $line   = substr($before, (int) strrpos("\n" . $before, "\n"));
        return new SyntaxException(substr_count($before, "\n") + 1, Text::width($line) + 1, $description);
    }
}
