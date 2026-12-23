<?php

declare(strict_types=1);

namespace Emontis\JsonReallyPretty\Internal;

/**
 * What there is to know about strings and characters.
 *
 * JSON allows U+2028 and U+2029, the line and the paragraph separator, in a string, but JavaScript long treated them as
 * line breaks, and some editors still do. That is why they come out escaped.
 *
 * @internal
 */
final class Text
{
    /** Everything that can stand for itself does, except for the two separators, which json_encode() escapes unasked. */
    private const FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;

    private const LINE_SEPARATOR = "\u{2028}";

    private const PARAGRAPH_SEPARATOR = "\u{2029}";

    /** An escape sequence, or two in a row that are the halves of a surrogate pair. */
    private const ESCAPE = '\\\\(?:u[dD][89abAB]..\\\\u[dD][c-fC-F]..|u....|.)';

    /**
     * Some valid UTF-8 from the given offset on. The number of repetitions is limited, because where PCRE runs without its
     * JIT compiler, it cannot match a long document at once.
     */
    private const VALID_UTF8 = '~\G(?:[\x00-\x7F]++|[\xC2-\xDF][\x80-\xBF]'
        . '|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}|\xED[\x80-\x9F][\x80-\xBF]'
        . '|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2}){1,50}+~';

    /** Returns the display width of $text, which has to be valid UTF-8: one column per character. */
    public static function width(string $text): int
    {
        return \strlen($text) - (int) preg_match_all('~[\x80-\xBF]~', $text);
    }

    /** Returns the offset of the first byte in $text that is not part of valid UTF-8, PHP_INT_MAX if there is none. */
    public static function firstInvalidByte(string $text): int
    {
        if (preg_match('~~u', $text) === 1) {
            return PHP_INT_MAX;
        }
        $pos = 0;
        while (preg_match(self::VALID_UTF8, $text, $match, 0, $pos) === 1) {
            $pos += \strlen($match[0]);
        }
        return $pos;
    }

    /** Whether $json, a document or a part of it, has strings that {@see normalize()} might change. */
    public static function needsNormalizing(string $json): bool
    {
        return str_contains($json, '\\') || str_contains($json, self::LINE_SEPARATOR) || str_contains($json, self::PARAGRAPH_SEPARATOR);
    }

    /**
     * Returns the string literal $literal in the form it has in the output: everything that can stand for itself does,
     * since the output is meant to be read and a literal & or ü or / should stay legible, and the rest is escaped in one
     * way only. The escape for half of a surrogate pair is kept as it is, because there is no character to write in its
     * place.
     */
    public static function normalize(string $literal): string
    {
        if (!self::needsNormalizing($literal)) {
            return $literal;
        }
        $text = json_decode($literal);
        if (\is_string($text)) {
            return json_encode($text, self::FLAGS);
        }
        // Half of a surrogate pair is all that json_decode() refuses in a string that the scanner has approved
        $pattern = self::ESCAPE . '|' . self::LINE_SEPARATOR . '|' . self::PARAGRAPH_SEPARATOR;
        return self::replace($pattern, $literal, static function (string $escape): string {
            $text = json_decode("\"{$escape}\"");
            return \is_string($text) ? substr(json_encode($text, self::FLAGS), 1, -1) : $escape;
        });
    }

    /**
     * Returns the text that the string literal $literal stands for, so sorting compares the actual keys rather than their
     * escaped form.
     */
    public static function decode(string $literal): string
    {
        $text = json_decode($literal);
        if (\is_string($text)) {
            return $text;
        }
        return self::replace(self::ESCAPE, substr($literal, 1, -1), static function (string $escape): string {
            $text = json_decode("\"{$escape}\"");
            return \is_string($text) ? $text : "\u{FFFD}";
        });
    }

    /**
     * Returns the character $char in quotes, for an error message. If there is nothing to see of it, it gets an escape
     * sequence of Go instead, as the messages are the same as those of the Go library.
     */
    public static function quote(string $char): string
    {
        $size = \strlen($char);
        $code = $size === 1 ? \ord($char) : \ord($char[0]) & 0x7F >> $size;
        for ($i = 1; $i < $size; $i++) {
            $code = $code << 6 | \ord($char[$i]) & 0x3F;
        }
        return "'" . match (true) {
            $char === "'", $char === '\\' => '\\' . $char,
            preg_match('~[\p{L}\p{M}\p{N}\p{P}\p{S} ]~u', $char) === 1 => $char,
            $code >= 0x07 && $code <= 0x0D => '\\' . 'abtnvfr'[$code - 0x07],
            $code < 0x80 => sprintf('\x%02x', $code),
            $code < 0x10000 => sprintf('\u%04x', $code),
            default => sprintf('\U%08x', $code),
        } . "'";
    }

    /** @param \Closure(string): string $replacement */
    private static function replace(string $pattern, string $text, \Closure $replacement): string
    {
        return preg_replace_callback("~{$pattern}~s", static fn (array $match): string => $replacement($match[0]), $text)
            ?? throw new \RuntimeException('Cannot replace the escapes of a string: ' . preg_last_error_msg());
    }
}
