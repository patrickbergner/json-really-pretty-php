<?php

declare(strict_types=1);

namespace Emontis\JsonReallyPretty\Tests;

use Emontis\JsonReallyPretty\JsonReallyPretty;
use Emontis\JsonReallyPretty\Options;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The expected documents are written without the newline that ends them. */
final class LayoutTest extends TestCase
{
    public function testDefaults(): void
    {
        $options = new Options();

        self::assertSame('    ', $options->indent);
        self::assertSame(0, $options->maxWidth);
        self::assertSame(0, $options->maxItems);
        self::assertTrue($options->spaceInBraces);
        self::assertFalse($options->spaceInBrackets);
        self::assertFalse($options->sortKeys);
        self::assertTrue($options->trailingNewline);
    }

    /** The layout rule that is always in force: a container expands if and only if an object sits somewhere below it. */
    #[DataProvider('structuralRule')]
    public function testStructuralRule(string $in, string $want): void
    {
        self::assertSame($want . "\n", JsonReallyPretty::format($in));
    }

    /** @return iterable<string, array{string, string}> */
    public static function structuralRule(): iterable
    {
        yield 'flat object stays on one line'
            => ['{"a":1,"b":"two","c":true,"d":null}', '{ "a": 1, "b": "two", "c": true, "d": null }'];
        yield 'flat array stays on one line' => ['[1,"two",true,null]', '[1, "two", true, null]'];
        yield 'nested arrays never expand' => ['[1,[2,[3,[4]]]]', '[1, [2, [3, [4]]]]'];
        yield 'an object inside an array expands both' => ['[1,{"a":2}]', <<<'JSON'
            [
                1,
                { "a": 2 }
            ]
            JSON];
        yield 'an empty object still counts as an object' => ['[1,{}]', <<<'JSON'
            [
                1,
                {}
            ]
            JSON];
        yield 'an empty array does not force an expansion' => ['[1,[]]', '[1, []]'];
        yield 'an object deep in an array chain expands every ancestor' => ['{"a":[[{"b":1}]]}', <<<'JSON'
            {
                "a": [
                    [
                        { "b": 1 }
                    ]
                ]
            }
            JSON];
        yield 'an expansion does not spread sideways' => ['{"o":{},"a":[1,2],"b":[[3]]}', <<<'JSON'
            {
                "o": {},
                "a": [1, 2],
                "b": [[3]]
            }
            JSON];
        yield 'an object of scalars nested in an object' => ['{"o":{"a":1,"b":2}}', <<<'JSON'
            {
                "o": { "a": 1, "b": 2 }
            }
            JSON];
        yield 'top level empty object' => ['{}', '{}'];
        yield 'top level empty array' => ['[]', '[]'];
        yield 'top level string' => ['"hi"', '"hi"'];
        yield 'top level true' => ['true', 'true'];
        yield 'top level null' => ['null', 'null'];
        yield 'surrounding whitespace is dropped' => ["\n\t {\"a\": 1}  \n", '{ "a": 1 }'];
    }

    #[DataProvider('options')]
    public function testOptions(string $in, string $want, Options $options): void
    {
        self::assertSame($want, JsonReallyPretty::format($in, $options));
    }

    /** @return iterable<string, array{string, string, Options}> */
    public static function options(): iterable
    {
        yield 'default padding' => ['{"a":[1],"b":2}', "{ \"a\": [1], \"b\": 2 }\n", new Options()];
        yield 'tight braces' => ['{"a":[1],"b":2}', "{\"a\": [1], \"b\": 2}\n", new Options(spaceInBraces: false)];
        yield 'padded brackets' => ['{"a":[1],"b":2}', "{ \"a\": [ 1 ], \"b\": 2 }\n", new Options(spaceInBrackets: true)];
        yield 'sorted keys' => ['{"b":2,"a":1}', "{ \"a\": 1, \"b\": 2 }\n", new Options(sortKeys: true)];
        yield 'tab indent' => ['{"o":{"a":1}}', "{\n\t\"o\": { \"a\": 1 }\n}\n", new Options(indent: "\t")];
        yield 'no trailing newline' => ['{"a":1}', '{ "a": 1 }', new Options(trailingNewline: false)];
        yield 'duplicate keys are kept' => ['{"a":1,"b":2,"a":3}', "{ \"a\": 1, \"b\": 2, \"a\": 3 }\n", new Options()];
        yield 'empty containers' => ['{"a":{},"b":[]}', "{\n    \"a\": {},\n    \"b\": []\n}\n", new Options()];
        yield 'scalar document' => ['  42  ', "42\n", new Options()];
    }

    /**
     * The empty object forces the root open, so the cap is exercised one member at a time: `    "a": [1, 2]` is exactly 15
     * columns wide.
     */
    #[DataProvider('maxWidth')]
    public function testMaxWidth(string $in, string $want, Options $options): void
    {
        self::assertSame($want . "\n", JsonReallyPretty::format($in, $options));
    }

    /** @return iterable<string, array{string, string, Options}> */
    public static function maxWidth(): iterable
    {
        $in = '{"o":{},"a":[1,2]}';
        $inlined = <<<'JSON'
            {
                "o": {},
                "a": [1, 2]
            }
            JSON;
        $expanded = <<<'JSON'
            {
                "o": {},
                "a": [
                    1,
                    2
                ]
            }
            JSON;

        yield 'zero disables the cap' => [$in, $inlined, new Options(maxWidth: 0)];
        yield 'exactly at the cap' => [$in, $inlined, new Options(maxWidth: 15)];
        yield 'one column over the cap' => [$in, $expanded, new Options(maxWidth: 14)];
        yield 'a cap of one expands everything it can' => [$in, $expanded, new Options(maxWidth: 1)];
        yield 'bracket padding counts towards the width' => [$in, <<<'JSON'
            {
                "o": {},
                "a": [ 1, 2 ]
            }
            JSON, new Options(maxWidth: 17, spaceInBrackets: true)];
        yield 'bracket padding can push a line over the cap'
            => [$in, $expanded, new Options(maxWidth: 16, spaceInBrackets: true)];
        yield 'a narrower indent leaves more room' => [$in, <<<'JSON'
            {
              "o": {},
              "a": [1, 2]
            }
            JSON, new Options(indent: '  ', maxWidth: 13)];
        yield 'a tab counts as four columns'
            => [$in, "{\n\t\"o\": {},\n\t\"a\": [1, 2]\n}", new Options(indent: "\t", maxWidth: 15)];
        yield 'so it breaks where four spaces do'
            => [$in, "{\n\t\"o\": {},\n\t\"a\": [\n\t\t1,\n\t\t2\n\t]\n}", new Options(indent: "\t", maxWidth: 14)];
        yield 'escapes count as they are written' => ['{"o":{},"a":["\u00e4\/\n"]}', <<<'JSON'
            {
                "o": {},
                "a": ["ä/\n"]
            }
            JSON, new Options(maxWidth: 17)];
        yield 'one column less than an escape needs' => ['{"o":{},"a":["\u00e4\/\n"]}', <<<'JSON'
            {
                "o": {},
                "a": [
                    "ä/\n"
                ]
            }
            JSON, new Options(maxWidth: 16)];
        yield 'multi byte characters count as one column each' => ['{"o":{},"ü":["äö"]}', <<<'JSON'
            {
                "o": {},
                "ü": ["äö"]
            }
            JSON, new Options(maxWidth: 15)];
        yield 'one column less and the same line expands' => ['{"o":{},"ü":["äö"]}', <<<'JSON'
            {
                "o": {},
                "ü": [
                    "äö"
                ]
            }
            JSON, new Options(maxWidth: 14)];
        yield 'only the container that overflows expands' => ['{"o":{},"a":[[1,2,3],[4,5,6]]}', <<<'JSON'
            {
                "o": {},
                "a": [
                    [1, 2, 3],
                    [4, 5, 6]
                ]
            }
            JSON, new Options(maxWidth: 25)];
        yield 'a long scalar cannot be wrapped and overflows' => ['{"o":{},"a":"0123456789"}', <<<'JSON'
            {
                "o": {},
                "a": "0123456789"
            }
            JSON, new Options(maxWidth: 5)];
        yield 'empty containers are never expanded' => ['{"o":{},"a":[],"b":{}}', <<<'JSON'
            {
                "o": {},
                "a": [],
                "b": {}
            }
            JSON, new Options(maxWidth: 1)];
        yield 'a scalar document is never expanded' => ['42', '42', new Options(maxWidth: 1)];

        // The comma that follows a value belongs to the line, so a capped line never spills over. `    "arr": [1, 2],` is
        // exactly 18 columns wide with it, 17 without.
        yield 'the trailing comma fits' => ['{"o":{},"arr":[1,2],"z":1}', <<<'JSON'
            {
                "o": {},
                "arr": [1, 2],
                "z": 1
            }
            JSON, new Options(maxWidth: 18)];
        yield 'the trailing comma does not fit' => ['{"o":{},"arr":[1,2],"z":1}', <<<'JSON'
            {
                "o": {},
                "arr": [
                    1,
                    2
                ],
                "z": 1
            }
            JSON, new Options(maxWidth: 17)];
    }

    #[DataProvider('maxItems')]
    public function testMaxItems(string $in, string $want, int $maxItems): void
    {
        self::assertSame($want . "\n", JsonReallyPretty::format($in, new Options(maxItems: $maxItems)));
    }

    /** @return iterable<string, array{string, string, int}> */
    public static function maxItems(): iterable
    {
        $in = '{"o":{},"a":[1,2,3]}';
        $inlined = <<<'JSON'
            {
                "o": {},
                "a": [1, 2, 3]
            }
            JSON;

        yield 'zero disables the cap' => [$in, $inlined, 0];
        yield 'exactly at the cap' => [$in, $inlined, 3];
        yield 'one element over the cap' => [$in, <<<'JSON'
            {
                "o": {},
                "a": [
                    1,
                    2,
                    3
                ]
            }
            JSON, 2];
        yield 'members count as well as elements' => ['{"o":{},"a":{"x":1,"y":2}}', <<<'JSON'
            {
                "o": {},
                "a": {
                    "x": 1,
                    "y": 2
                }
            }
            JSON, 1];
        yield 'a small container inherits its subtree\'s count' => ['{"o":{},"a":[[1,2,3]]}', <<<'JSON'
            {
                "o": {},
                "a": [
                    [
                        1,
                        2,
                        3
                    ]
                ]
            }
            JSON, 1];
        yield 'the same subtree stays inline under a wider cap' => ['{"o":{},"a":[[1,2,3]]}', <<<'JSON'
            {
                "o": {},
                "a": [[1, 2, 3]]
            }
            JSON, 3];
        yield 'single element chains survive a cap of one' => ['[[[[1]]]]', '[[[[1]]]]', 1];
        yield 'empty containers are never expanded' => ['{"o":{},"a":[],"b":{}}', <<<'JSON'
            {
                "o": {},
                "a": [],
                "b": {}
            }
            JSON, 1];
        yield 'a scalar document is never expanded' => ['42', '42', 1];
    }

    #[DataProvider('sortKeys')]
    public function testSortKeys(string $in, string $want, Options $options = new Options(sortKeys: true)): void
    {
        self::assertSame($want . "\n", JsonReallyPretty::format($in, $options));
    }

    /** @return iterable<string, array{0: string, 1: string, 2?: Options}> */
    public static function sortKeys(): iterable
    {
        yield 'input order is kept by default' => ['{"b":1,"a":2}', '{ "b": 1, "a": 2 }', new Options()];
        yield 'simple case' => ['{"b":1,"a":2}', '{ "a": 2, "b": 1 }'];
        yield 'already sorted' => ['{"a":1,"b":2}', '{ "a": 1, "b": 2 }'];
        yield 'comparison is by byte, so upper case sorts first'
            => ['{"b":1,"A":2,"a":3,"B":4}', '{ "A": 2, "B": 4, "a": 3, "b": 1 }'];
        yield 'digits and punctuation sort by byte too'
            => ['{"_x":1,"10":2,"2":3,"a":4}', '{ "10": 2, "2": 3, "_x": 1, "a": 4 }'];
        yield 'non ascii keys sort after ascii' => ['{"ä":1,"z":2}', '{ "z": 2, "ä": 1 }'];
        yield 'the empty key sorts first' => ['{"a":1,"":2}', '{ "": 2, "a": 1 }'];
        yield 'sorting reaches nested objects' => ['{"b":{"d":1,"c":2},"a":[{"z":1,"y":2}]}', <<<'JSON'
            {
                "a": [
                    { "y": 2, "z": 1 }
                ],
                "b": { "c": 2, "d": 1 }
            }
            JSON];
        yield 'array order is never touched' => ['[3,1,2]', '[3, 1, 2]'];
        yield 'duplicate keys stay in their order' => ['{"b":1,"a":2,"b":3}', '{ "a": 2, "b": 1, "b": 3 }'];
        yield 'keys are compared unescaped' => ['{"\u0062":1,"a\/":2,"a\t":3}', '{ "a\t": 3, "a/": 2, "b": 1 }'];
        yield 'values of every kind move with their keys' => [
            '{"d":"x","c":[{"z":1},[2]],"b":{"y":[3]},"a":-1.5e3}',
            <<<'JSON'
            {
                "a": -1.5e3,
                "b": { "y": [3] },
                "c": [
                    { "z": 1 },
                    [2]
                ],
                "d": "x"
            }
            JSON,
        ];
        yield 'the last member after sorting has no comma to fit in' => ['{"b":[1,2],"a":{}}', <<<'JSON'
            {
                "a": {},
                "b": [1, 2]
            }
            JSON, new Options(maxWidth: 15, sortKeys: true)];
    }

    #[DataProvider('indents')]
    public function testIndent(string $in, string $indent, string $want): void
    {
        self::assertSame($want, JsonReallyPretty::format($in, new Options(indent: $indent)));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function indents(): iterable
    {
        yield 'two spaces' => ['{"o":{"a":1}}', '  ', "{\n  \"o\": { \"a\": 1 }\n}\n"];
        yield 'eight spaces' => ['{"o":{"a":1}}', '        ', "{\n        \"o\": { \"a\": 1 }\n}\n"];
        yield 'tab' => ['{"o":{"a":1}}', "\t", "{\n\t\"o\": { \"a\": 1 }\n}\n"];
        yield 'empty' => ['{"o":{"a":1}}', '', "{\n\"o\": { \"a\": 1 }\n}\n"];
        yield 'an arbitrary string is repeated per level'
            => ['{"o":{"p":{"a":1}}}', '..', "{\n..\"o\": {\n....\"p\": { \"a\": 1 }\n..}\n}\n"];
        yield 'levels accumulate'
            => ['{"o":{"p":{"a":1}}}', '  ', "{\n  \"o\": {\n    \"p\": { \"a\": 1 }\n  }\n}\n"];
    }

    #[DataProvider('padding')]
    public function testPadding(string $in, bool $braces, bool $brackets, string $want): void
    {
        $options = new Options(spaceInBraces: $braces, spaceInBrackets: $brackets);

        self::assertSame($want . "\n", JsonReallyPretty::format($in, $options));
    }

    /** @return iterable<string, array{string, bool, bool, string}> */
    public static function padding(): iterable
    {
        yield 'neither' => ['{"a":[1]}', false, false, '{"a": [1]}'];
        yield 'braces only' => ['{"a":[1]}', true, false, '{ "a": [1] }'];
        yield 'brackets only' => ['{"a":[1]}', false, true, '{"a": [ 1 ]}'];
        yield 'both' => ['{"a":[1]}', true, true, '{ "a": [ 1 ] }'];
        yield 'padding applies at every inline level' => ['[[1],[2]]', false, true, '[ [ 1 ], [ 2 ] ]'];
        yield 'an empty object is never padded' => ['{}', true, true, '{}'];
        yield 'an empty array is never padded' => ['[]', true, true, '[]'];
        yield 'empty containers inside a padded one' => ['[[],{}]', true, true, "[\n    [],\n    {}\n]"];
        yield 'padding does not apply to expanded containers'
            => ['{"o":{},"a":[1]}', true, true, "{\n    \"o\": {},\n    \"a\": [ 1 ]\n}"];
    }

    #[DataProvider('trailingNewline')]
    public function testTrailingNewline(string $in, string $want): void
    {
        self::assertSame($want, JsonReallyPretty::format($in, new Options(trailingNewline: false)));
        self::assertSame($want . "\n", JsonReallyPretty::format($in));
    }

    /** @return iterable<string, array{string, string}> */
    public static function trailingNewline(): iterable
    {
        yield 'inline object' => ['{"a":1}', '{ "a": 1 }'];
        yield 'expanded object' => ['{"o":{}}', "{\n    \"o\": {}\n}"];
        yield 'array' => ['[1]', '[1]'];
        yield 'scalar' => ['42', '42'];
    }

    /** No member gets lost, whatever a decoder would make of it, and each of them counts for the layout. */
    #[DataProvider('duplicateKeys')]
    public function testDuplicateKeys(string $in, string $want, Options $options = new Options()): void
    {
        self::assertSame($want . "\n", JsonReallyPretty::format($in, $options));
    }

    /** @return iterable<string, array{0: string, 1: string, 2?: Options}> */
    public static function duplicateKeys(): iterable
    {
        yield 'all are kept where they are' => ['{"a":1,"b":2,"a":3}', '{ "a": 1, "b": 2, "a": 3 }'];
        yield 'three of a kind' => ['{"a":1,"a":2,"a":3}', '{ "a": 1, "a": 2, "a": 3 }'];
        yield 'each can force an expansion' => ['{"a":{"x":1},"a":2}', <<<'JSON'
            {
                "a": { "x": 1 },
                "a": 2
            }
            JSON];
        yield 'each counts as an item' => ['{"a":1,"a":2,"a":3}', <<<'JSON'
            {
                "a": 1,
                "a": 2,
                "a": 3
            }
            JSON, new Options(maxItems: 2)];
        yield 'keys that no text can tell apart' => ['{"\ud800":1,"\ud801":2}', '{ "\ud800": 1, "\ud801": 2 }'];
    }
}
