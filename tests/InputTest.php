<?php

declare(strict_types=1);

namespace Emontis\JsonReallyPretty\Tests;

use Emontis\JsonReallyPretty\JsonReallyPretty;
use Emontis\JsonReallyPretty\SyntaxException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What is accepted, and what is said about the rest. */
final class InputTest extends TestCase
{
    #[DataProvider('byteOrderMarks')]
    public function testAcceptsAByteOrderMark(string $in): void
    {
        self::assertSame("{ \"a\": 1 }\n", JsonReallyPretty::format($in));
    }

    /** @return iterable<string, array{string}> */
    public static function byteOrderMarks(): iterable
    {
        yield 'before an object' => ["\xEF\xBB\xBF{\"a\":1}"];
        yield 'before whitespace' => ["\xEF\xBB\xBF  \n{\"a\":1}\n"];
    }

    #[DataProvider('errors')]
    public function testErrors(string $in, string $want): void
    {
        $this->expectException(SyntaxException::class);
        $this->expectExceptionMessage($want);

        JsonReallyPretty::format($in);
    }

    /** @return iterable<string, array{string, string}> */
    public static function errors(): iterable
    {
        yield 'empty input' => ['', 'unexpected end of JSON input'];
        yield 'whitespace only' => ["  \n\t", 'unexpected end of JSON input'];
        yield 'utf-8 bom only' => ["\xEF\xBB\xBF", 'unexpected end of JSON input'];
        yield 'truncated object' => ['{"a":', 'unexpected end of JSON input'];
        yield 'truncated array' => ['[1,2', 'unexpected end of JSON input'];
        yield 'unterminated string' => ['"unterminated', 'unexpected end of JSON input'];
        yield 'unterminated escape' => ['"\\', 'unexpected end of JSON input'];
        yield 'truncated literal' => ['tru', 'unexpected end of JSON input'];
        yield 'lone minus sign' => ['-', 'unexpected end of JSON input'];
        yield 'trailing document' => ['{"a":1} {"b":2}', 'unexpected data after top-level JSON value'];
        yield 'two objects' => ['{}{}', 'unexpected data after top-level JSON value'];
        yield 'leading zero splits the document' => ['01', 'unexpected data after top-level JSON value'];
        yield 'trailing garbage' => ['{"a":1} nope', 'unexpected data after top-level JSON value'];
        yield 'trailing comma in object' => ['{"a":1,}', "invalid character '}'"];
        yield 'trailing comma in array' => ['[1,2,]', "invalid character ']'"];
        yield 'single quoted key' => ["{'a':1}", "invalid character '\\'' looking for beginning of object key string"];
        yield 'unquoted key' => ['{a:1}', "invalid character 'a'"];
        yield 'numeric key' => ['{1:2}', "invalid character '1' looking for beginning of object key string"];
        yield 'nan' => ['NaN', "invalid character 'N'"];
        yield 'infinity' => ['Infinity', "invalid character 'I'"];
        yield 'misspelled literal' => ['{"a": tru}', "invalid character '}' in literal true (expecting 'e')"];
        yield 'missing colon' => ['{"a" 1}', "invalid character '1' after object key"];
        yield 'missing comma in object' => ['{"a":1 "b":2}', "invalid character '\"' after object key:value pair"];
        yield 'missing comma in array' => ['[1 2]', "invalid character '2' after array element"];
        yield 'mismatched brackets' => ['[1}', "invalid character '}' after array element"];
        yield 'no digit after the point' => ['[1.]', "invalid character ']' after decimal point in numeric literal"];
        yield 'no digit in the exponent' => ['[1e+]', "invalid character ']' in exponent of numeric literal"];
        yield 'line feed in a string' => ["\"a\nb\"", "invalid character '\\n' in string literal"];
        yield 'unknown escape' => ['"\x"', "invalid character 'x' in string escape code"];
        yield 'bad unicode escape' => ['"\u12g4"', "invalid character 'g' in \\u hexadecimal character escape"];
        yield 'no-break space' => ["\u{A0}[1]", "invalid character '\\u00a0' looking for beginning of value"];
        yield 'latin-1 in a string' => ["\"M\xFCller\"", 'not valid UTF-8'];
        yield 'latin-1 in a key' => ["{\"\xE4\":1,\"\xF6\":2}", 'not valid UTF-8'];
        yield 'latin-1 outside of strings' => ["[\xFC]", 'not valid UTF-8'];
        yield 'truncated utf-8' => ["\"\xC3\"", 'not valid UTF-8'];
        yield 'overlong form' => ["\"\xC0\x80\"", 'not valid UTF-8'];
        yield 'another overlong form' => ["\"\xE0\x80\x80\"", 'not valid UTF-8'];
        yield 'half of a surrogate pair' => ["\"\xED\xA0\x80\"", 'not valid UTF-8'];
        yield 'beyond the last character' => ["\"\xF4\x90\x80\x80\"", 'not valid UTF-8'];
        yield 'utf-16 le bom' => ["\xFF\xFE{\x00", 'only UTF-8 is supported'];
        yield 'utf-16 be bom' => ["\xFE\xFF\x00{", 'only UTF-8 is supported'];

        // How a character is quoted
        yield 'a printable character' => ['ü', "invalid character 'ü'"];
        yield 'a backslash' => ['\\', "invalid character '\\\\'"];
        yield 'a control character' => ["\x01", "invalid character '\\x01'"];
        yield 'a control character with a name' => ["\v", "invalid character '\\v'"];
        yield 'delete' => ["\x7F", "invalid character '\\x7f'"];
        yield 'a character beyond the first 65536' => ["\u{E0001}", "invalid character '\\U000e0001'"];
    }

    #[DataProvider('positions')]
    public function testErrorPositions(string $in, int $line, int $column): void
    {
        try {
            JsonReallyPretty::format($in);
        } catch (SyntaxException $e) {
            self::assertSame([$line, $column], [$e->jsonLine, $e->jsonColumn]);
            self::assertSame("{$line}:{$column}: {$e->description}", $e->getMessage());
            return;
        }
        self::fail('Expected an exception');
    }

    /** @return iterable<string, array{string, int, int}> */
    public static function positions(): iterable
    {
        yield 'first character' => ['x', 1, 1];
        yield 'missing comma' => ["{\n    \"a\": 1\n    \"b\": 2\n}", 3, 5];
        yield 'windows line breaks' => ["[\r\n  1,\r\n  oops\r\n]", 3, 3];
        yield 'columns count characters, not bytes' => ['["äöü" 1]', 1, 8];
        yield 'inside a string' => ["[\"a\", \"b\xFC\"]", 1, 9];
        yield 'inside a literal' => ['[nulx]', 1, 5];
        yield 'after the document' => ["{}\n\n{}", 3, 1];
        yield 'end of the document' => ['{"a":', 1, 6];
        yield 'end after a line break' => ["[1,\n", 2, 1];
        yield 'a byte order mark takes no column' => ["\xEF\xBB\xBFx", 1, 1];
        yield 'utf-16' => ["\xFF\xFE{\x00", 1, 1];

        // Finding the first invalid byte takes several steps in a long document
        yield 'invalid utf-8 after a lot of text' => ['["' . str_repeat('aä', 100_000) . "\xFC\"]", 1, 200_003];
        yield 'an error before invalid utf-8 comes first' => ["[1 2, \"\xFC\"]", 1, 4];
    }

    /** What catches the exceptions of json_decode() and json_encode() has to catch this one too. */
    public function testTheExceptionIsAJsonException(): void
    {
        $this->expectException(\JsonException::class);
        $this->expectExceptionCode(JSON_ERROR_SYNTAX);

        JsonReallyPretty::format('nope');
    }

    // Documents far deeper than anything a golden file would hold

    public function testDeepArraysStayInline(): void
    {
        $json = str_repeat('[', 2000) . '1' . str_repeat(']', 2000);

        self::assertSame($json . "\n", JsonReallyPretty::format($json));
    }

    public function testDeepObjectsExpandOneLevelPerLine(): void
    {
        $json = str_repeat('{"a":', 2000) . '1' . str_repeat('}', 2000);
        $out  = JsonReallyPretty::format($json);

        self::assertTrue(json_validate($out, 2001));
        self::assertSame(2 * 2000 - 1, substr_count($out, "\n")); // every level but the innermost object opens up
    }

    public function testTheNestingLimitIsReported(): void
    {
        $json = str_repeat('[', 10_000) . str_repeat(']', 10_000);
        self::assertSame($json . "\n", JsonReallyPretty::format($json));

        $this->expectException(SyntaxException::class);
        $this->expectExceptionMessageIs('1:10001: exceeded max depth');
        JsonReallyPretty::format(str_repeat('[', 5_000_000));
    }
}
