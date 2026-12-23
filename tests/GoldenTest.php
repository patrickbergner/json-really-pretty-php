<?php

declare(strict_types=1);

namespace Emontis\JsonReallyPretty\Tests;

use Emontis\JsonReallyPretty\JsonReallyPretty;
use Emontis\JsonReallyPretty\Options;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GoldenTest extends TestCase
{
    #[DataProvider('documents')]
    public function testFormat(string $in, string $want, Options $options): void
    {
        self::assertSame(Testdata::read($want), JsonReallyPretty::format(Testdata::read($in), $options));
    }

    /** @return iterable<string, array{string, string, Options}> */
    public static function documents(): iterable
    {
        yield 'flat record collapses however long it is'
            => ['01-record.in.json', '01-record.want.json', new Options()];
        yield 'max width expands only the container that overflows'
            => ['01-record.in.json', '01-record.tags-inline.want.json', new Options(maxWidth: 120)];
        yield 'max items expands only the container that exceeds it'
            => ['01-record.in.json', '01-record.tags-inline.want.json', new Options(maxItems: 3)];
        yield 'a tight item cap gives traditional output'
            => ['01-record.in.json', '01-record.expanded.want.json', new Options(maxItems: 1)];
        yield 'a nested object expands its ancestors'
            => ['02-nested.in.json', '02-nested.want.json', new Options()];
        yield 'scalars keep their literal form'
            => ['03-scalars.in.json', '03-scalars.want.json', new Options()];
        yield 'arrays of arrays never force an expansion'
            => ['04-matrix.in.json', '04-matrix.want.json', new Options()];
        yield 'a config tree opens only where objects nest'
            => ['05-config.in.json', '05-config.want.json', new Options()];
        yield 'sorting reaches every level of the config tree'
            => ['05-config.in.json', '05-config.sorted.want.json', new Options(sortKeys: true)];
        yield 'brace and bracket padding are independent' => [
            '05-config.in.json',
            '05-config.tight-braces-padded-brackets.want.json',
            new Options(spaceInBraces: false, spaceInBrackets: true),
        ];
        yield 'tab indent'
            => ['05-config.in.json', '05-config.tab.want.json', new Options(indent: "\t")];
        yield 'a width cap expands from the inside out'
            => ['05-config.in.json', '05-config.width-60.want.json', new Options(maxWidth: 60)];
        yield 'an item cap leaves containers at or below it alone'
            => ['05-config.in.json', '05-config.items-2.want.json', new Options(maxItems: 2)];
        yield 'deep nesting indents one level at a time'
            => ['06-deep.in.json', '06-deep.want.json', new Options()];
        yield 'two space indent'
            => ['06-deep.in.json', '06-deep.indent-2.want.json', new Options(indent: '  ')];
        yield 'empty and mixed containers follow the structural rule'
            => ['07-shapes.in.json', '07-shapes.want.json', new Options()];
        yield 'an item cap of one still inlines single element chains'
            => ['07-shapes.in.json', '07-shapes.items-1.want.json', new Options(maxItems: 1)];
        yield 'string escapes survive a round trip'
            => ['08-strings.in.json', '08-strings.want.json', new Options()];
        yield 'keys sort by their decoded text, not their escaped form'
            => ['08-strings.in.json', '08-strings.sorted-items-1.want.json', new Options(maxItems: 1, sortKeys: true)];
        yield 'number literals are copied verbatim'
            => ['09-numbers.in.json', '09-numbers.want.json', new Options()];
        yield 'number literals survive an expansion too'
            => ['09-numbers.in.json', '09-numbers.items-1.want.json', new Options(maxItems: 1)];
        yield 'a list of records gives one record per line'
            => ['10-records.in.json', '10-records.want.json', new Options()];
        yield 'a width cap breaks the records but keeps their short arrays'
            => ['10-records.in.json', '10-records.width-40.want.json', new Options(maxWidth: 40)];
        yield 'an item cap is measured over the whole subtree'
            => ['10-records.in.json', '10-records.items-3.want.json', new Options(maxItems: 3)];
        yield 'sorting and bracket padding combine' => [
            '10-records.in.json',
            '10-records.sorted-padded.want.json',
            new Options(spaceInBrackets: true, sortKeys: true),
        ];
        yield 'without a cap even a very wide line stays inline'
            => ['11-wide.in.json', '11-wide.want.json', new Options()];
        yield 'a tight width cap expands all but the shortest array'
            => ['11-wide.in.json', '11-wide.width-30.want.json', new Options(maxWidth: 30)];
        yield 'a generous width cap changes nothing'
            => ['11-wide.in.json', '11-wide.width-80.want.json', new Options(maxWidth: 80)];
    }

    /** A file that has come over from the Go library needs a case above, or it tests nothing. */
    public function testEveryDocumentIsUsed(): void
    {
        $used = array_column(iterator_to_array(self::documents()), 1);

        self::assertSame([], array_values(array_diff(Testdata::names('.want.json'), $used)));
    }
}
