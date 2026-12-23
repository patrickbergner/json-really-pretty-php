<?php

declare(strict_types=1);

namespace Emontis\JsonReallyPretty\Tests;

/** The documents in testdata/, which are the same as those of the Go library. */
final class Testdata
{
    private const DIRECTORY = __DIR__ . '/testdata/';

    public static function read(string $name): string
    {
        $content = file_get_contents(self::DIRECTORY . $name);
        if ($content === false) {
            throw new \RuntimeException("Cannot read testdata/{$name}");
        }
        return $content;
    }

    /** @return list<string> the names of the files that end in $suffix */
    public static function names(string $suffix): array
    {
        $names = array_filter(scandir(self::DIRECTORY) ?: [], static fn (string $name): bool => str_ends_with($name, $suffix));
        if ($names === []) {
            throw new \RuntimeException("There is no *{$suffix} in testdata/");
        }
        return array_values($names);
    }
}
