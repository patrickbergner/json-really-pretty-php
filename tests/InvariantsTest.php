<?php

declare(strict_types=1);

namespace Emontis\JsonReallyPretty\Tests;

use Emontis\JsonReallyPretty\JsonReallyPretty;
use Emontis\JsonReallyPretty\Options;
use Emontis\JsonReallyPretty\SyntaxException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * What has to hold for any document and any options: however the layout comes out, the document still means the same thing,
 * and formatting it again changes nothing.
 */
final class InvariantsTest extends TestCase
{
    private const DOCUMENTS = [
        '{}', '[]', 'null', '"x"', '-1.5e3',
        '{"a":1,"b":[1,2,{"c":{}}],"":null}',
        '[[],[[]],[{}],{"k":[[1,2],[3]]}]',
        '{"dup":1,"dup":{"x":[1,2,3]},"z":"grüß"}',
        '["\ud83d\ude00","\u2028","\/"]',
    ];

    #[DataProvider('documentsWithOptions')]
    public function testKeepsTheDataAndIsStable(string $json, Options $options): void
    {
        $this->check($json, $options);
    }

    /** @return iterable<string, array{string, Options}> */
    public static function documentsWithOptions(): iterable
    {
        foreach (self::documents() as $name => $json) {
            foreach (self::optionSets() as $optionsName => $options) {
                yield "{$name}, {$optionsName}" => [$json, $options];
            }
        }
    }

    /** Damages documents at random. Whatever is still JSON has to be accepted, and nothing else. */
    public function testRandomChanges(): void
    {
        $random     = new Randomizer(new Mt19937(1));
        $documents  = array_values(self::documents());
        $optionSets = array_values(self::optionSets());
        $snippets   = [
            '{', '}', '[', ']', ',', ':', '"', '\\', '0', '1', '-', '.', 'e', '+', 't', 'true', 'nul', ' ', "\n", "\r\n", "\0",
            "\x1F", "\x7F", "\x80", "\xC3", "\xFF", "\xED\xA0\x80", "\xC0\x80", '\u', '\u00e4', '\x', '/', "'", "\u{A0}", 'ü', '😀',
        ];
        $valid = 0;
        for ($i = 0; $i < 3000; $i++) {
            $json = $documents[$random->getInt(0, \count($documents) - 1)];
            for ($changes = $random->getInt(1, 2); $changes > 0; $changes--) {
                $snippet = $random->getInt(0, 2) === 0 ? '' : $snippets[$random->getInt(0, \count($snippets) - 1)];
                $json    = substr_replace($json, $snippet, $random->getInt(0, \strlen($json)), $random->getInt(0, 2));
            }
            $options = $optionSets[$random->getInt(0, \count($optionSets) - 1)];
            if (json_validate($json)) {
                $valid++;
                $this->check($json, $options);
                continue;
            }
            if (json_last_error() === JSON_ERROR_UTF16) {
                continue; // half of a surrogate pair, which PHP refuses although it is JSON
            }
            try {
                JsonReallyPretty::format($json, $options);
                self::fail('Accepted what is no JSON: ' . $json);
            } catch (SyntaxException) {
            }
        }
        self::assertGreaterThan(300, $valid);
    }

    private function check(string $json, Options $options): void
    {
        $once = JsonReallyPretty::format($json, $options);

        self::assertTrue(json_validate($once), $once);
        $got  = self::tokens($once);
        $want = self::tokens($json);
        if ($options->sortKeys) {
            sort($got, SORT_STRING);
            sort($want, SORT_STRING);
        }
        self::assertSame($want, $got);
        self::assertSame($once, JsonReallyPretty::format($once, $options));
    }

    /**
     * Lists what a document consists of. Unlike a decoded value it keeps repeated keys, their order and the way numbers are
     * written.
     *
     * @return list<string>
     */
    private static function tokens(string $json): array
    {
        preg_match_all('~"(?:[^"\\\\]|\\\\.)*+"|[][{}]|[^][{}",:\s]++~', $json, $matches);
        return array_map(
            static fn (string $token): string => $token[0] === '"' ? 'string ' . serialize(json_decode($token)) : $token,
            $matches[0],
        );
    }

    /** @return array<string, string> */
    private static function documents(): array
    {
        $names = Testdata::names('.in.json');
        return array_combine($names, array_map(Testdata::read(...), $names)) + array_combine(self::DOCUMENTS, self::DOCUMENTS);
    }

    /**
     * Every option, on its own and in combination.
     *
     * @return array<string, Options>
     */
    private static function optionSets(): array
    {
        return [
            'default'         => new Options(),
            'width 1'         => new Options(maxWidth: 1),
            'width 40'        => new Options(maxWidth: 40),
            'width 200'       => new Options(maxWidth: 200),
            'items 1'         => new Options(maxItems: 1),
            'items 3'         => new Options(maxItems: 3),
            'sort keys'       => new Options(sortKeys: true),
            'tight braces'    => new Options(spaceInBraces: false),
            'padded brackets' => new Options(spaceInBrackets: true),
            'tab indent'      => new Options(indent: "\t"),
            'no indent'       => new Options(indent: ''),
            'no trailing nl'  => new Options(trailingNewline: false),
            'everything on'   => new Options(
                indent: '  ',
                maxWidth: 30,
                maxItems: 2,
                spaceInBraces: true,
                spaceInBrackets: true,
                sortKeys: true,
                trailingNewline: true,
            ),
        ];
    }
}
