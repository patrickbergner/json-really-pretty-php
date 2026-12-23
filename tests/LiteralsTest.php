<?php

declare(strict_types=1);

namespace Emontis\JsonReallyPretty\Tests;

use Emontis\JsonReallyPretty\JsonReallyPretty;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LiteralsTest extends TestCase
{
    /** HTML characters stay readable and everything else follows encoding/json of Go. */
    #[DataProvider('strings')]
    public function testStrings(string $in, string $want): void
    {
        self::assertSame($want . "\n", JsonReallyPretty::format($in));
    }

    /** @return iterable<string, array{string, string}> */
    public static function strings(): iterable
    {
        yield 'plain' => ['"hello"', '"hello"'];
        yield 'empty' => ['""', '""'];
        yield 'escaped quote' => ['"say \"hi\""', '"say \"hi\""'];
        yield 'backslash' => ['"a\\\\b"', '"a\\\\b"'];
        yield 'solidus loses its needless escape' => ['"a\/b"', '"a/b"'];
        yield 'html is left alone' => ['"<a>&</a>"', '"<a>&</a>"'];
        yield 'whitespace escapes' => ['"\b\f\n\r\t"', '"\b\f\n\r\t"'];
        yield 'nul' => ['"a\u0000b"', '"a\u0000b"'];
        yield 'other control characters' => ['"\u0001\u001f"', '"\u0001\u001f"'];
        yield 'line and paragraph separators stay escaped' => ['"\u2028\u2029"', '"\u2028\u2029"'];
        yield 'a plain escape becomes its character' => ['"\u0041"', '"A"'];
        yield 'non ascii is written literally' => ['"grüß"', '"grüß"'];
        yield 'a surrogate pair becomes one character' => ['"\ud83d\ude00"', '"😀"'];
        yield 'a lone surrogate stays escaped' => ['"\ud800"', '"\ud800"'];
        yield 'only the lone surrogate does' => ['"\uD800\u0041\ud83d\ude00"', '"\uD800A😀"'];
        yield 'a surrogate pair in the wrong order' => ['"\ude00\ud83d"', '"\ude00\ud83d"'];
        yield 'unescaped line and paragraph separators get escaped' => ["\"\u{2028}\u{2029}\"", '"\u2028\u2029"'];
        yield 'the same next to a lone surrogate' => ["\"\u{2028}\\ud800\u{2029}\"", '"\u2028\ud800\u2029"'];
        yield 'an escaped quote or backslash by number' => ['"\u0022\u005C"', '"\"\\\\"'];
    }

    /** Guards the second place strings are written. */
    public function testKeysAreEscapedLikeValues(): void
    {
        self::assertSame(
            '{ "a\"b": 1, "c\nd": 2, "<e>": 3, "": 4 }' . "\n",
            JsonReallyPretty::format('{"a\"b":1,"c\nd":2,"<e>":3,"":4}'),
        );
    }

    /** Why the library works on the text instead of decoding it: encoding again would rewrite every one of these. */
    #[DataProvider('numbers')]
    public function testNumbersArePreserved(string $number): void
    {
        self::assertSame($number . "\n", JsonReallyPretty::format($number));
    }

    /** @return iterable<string, array{string}> */
    public static function numbers(): iterable
    {
        $numbers = [
            '0', '-0', '1.0', '-0.0', '1.500', '1E+2', '1e-7', '2e3', '0e0',
            '123456789012345678901234567890', '1e-300', '1e308',
            '0.1234567890123456789', '9007199254740993', '-1.5e-10',
        ];
        foreach ($numbers as $number) {
            yield "number {$number}" => [$number];
        }
    }
}
