# JSON Really Pretty (jrp) PHP Library

A PHP library that lays out a JSON document by the *shape* of the data instead
of putting every single value on its own line.

This is a port of the Golang library
[json-really-pretty-go](https://github.com/patrickbergner/json-really-pretty-go),
the formatting engine behind [jrp](https://github.com/patrickbergner/json-really-pretty-cli),
the JSON Really Pretty CLI. The output is the same, byte for byte. There is also
a port for Java at [json-really-pretty-java](https://github.com/patrickbergner/json-really-pretty-java).

## Why this exists

Every common pretty printer, `JSON_PRETTY_PRINT` included, treats JSON as a list
of members: one member, one line. That is fine for a small nested config, and
terrible for everything else. A file of 200 flat records turns into 1400 lines
of scroll, and a value you could have read at a glance is smeared over five
lines:

```json
{
    "id": 1,
    "name": "alpha",
    "scores": [
        10,
        20,
        30
    ],
    "active": true
}
```

Compact output (`json_encode()` without flags) has the opposite problem: it fits
on one line, but nothing is readable.

`JsonReallyPretty::format()` picks the middle. The rule is a single one:

> A container is written on one line **unless it holds an object somewhere
> inside it.**

So a plain record stays a single line however long it gets, while anything with
real structure below it opens up and shows that structure. The same data:

```json
[
    { "id": 1, "name": "alpha", "scores": [10, 20, 30], "active": true },
    { "id": 2, "name": "beta", "scores": [], "active": false },
    { "id": 3, "name": "gamma", "scores": [7], "active": null }
]
```

The result reads like a table where the data is tabular, and like a tree where
the data is a tree — which is normally what you wanted to see in the first
place.

A nested config behaves the same way. Leaf groups collapse, the structure that
carries them stays open:

```json
{
    "service": {
        "name": "gateway",
        "port": 8080,
        "tls": { "enabled": true, "ciphers": ["TLS_AES_128_GCM_SHA256", "TLS_AES_256_GCM_SHA384"] }
    },
    "replicas": 3,
    "hosts": ["a.example.com", "b.example.com", "c.example.com"],
    "labels": { "tier": "edge" },
    "flags": [],
    "limits": { "cpu": "500m", "mem": "512Mi" }
}
```

One more property worth knowing: **the rewrite is textual, not a round trip
through a decoded value.** Key order, repeated keys and number formatting survive
exactly as written — no `1e3` turning into `1000`, no `{}` turning into `[]`,
no lost precision on big integers. Only strings are tidied up: an escape that
JSON does not need becomes the character it stands for, so `gr\u00fc\u00dfe`
reads `grüße` and `https:\/\/` reads `https://`.

## Usage

```bash
composer require emontis/json-really-pretty
```

Requires PHP 8.4 or newer and nothing else.

```php
use Emontis\JsonReallyPretty\JsonReallyPretty;
use Emontis\JsonReallyPretty\Options;

echo JsonReallyPretty::format($json);
echo JsonReallyPretty::format($json, new Options(maxWidth: 100, sortKeys: true));

// a value instead of a document
echo JsonReallyPretty::format(json_encode($value, JSON_THROW_ON_ERROR));
```

The input has to be JSON in UTF-8, with or without a byte order mark, and nest
no deeper than 10,000 levels. For anything else `format()` throws a
`SyntaxException`, whose message starts with the line and column of the problem:

```
3212:13: invalid character '"' after object key:value pair
```

They are also available as `$e->jsonLine` and `$e->jsonColumn`, and the rest as
`$e->description`. The exception is a `\JsonException`, so a `catch` that is
there for `json_decode()` or `json_encode()` covers it.

The library is plain PHP and formats about 10 MB per second, or 20 MB with the
JIT compiler of OPcache. That is plenty for config files and API responses, but
for huge files the [CLI](https://github.com/patrickbergner/json-really-pretty-cli)
is the better choice.

## Options

`Options` is immutable. All of its constructor's parameters are optional:

| Parameter | Default | Description |
| --- | --- | --- |
| `indent` | `'    '` | The string used for one level of indentation in an expanded container, e.g. `'    '` or `"\t"`. |
| `maxWidth` | `0` | Expand containers whose one-line form would pass this column. `0` disables. |
| `maxItems` | `0` | Expand containers holding more than this many members or elements. `0` disables. |
| `spaceInBraces` | `true` | Write inline objects as `{ "a": 1 }` instead of `{"a": 1}`. |
| `spaceInBrackets` | `false` | Write inline arrays as `[ 1, 2 ]` instead of `[1, 2]`. |
| `sortKeys` | `false` | Sort object keys instead of keeping the input order. |
| `trailingNewline` | `true` | Append a final newline to the output. |

### The two caps

The structural rule above is always in force and is not configurable — it is
what the library is for. `maxWidth` and `maxItems` sit *on top* of it as optional
ceilings for callers who do want a limit, and both are off by default.

- `maxWidth: 40` expands anything whose single line would reach past column 40,
  so a long record falls back to conventional one-member-per-line output while
  its short neighbors stay inline. The cap is best effort: a single string
  literal longer than the limit still overflows, because JSON strings cannot be
  wrapped. A tab in `indent` counts as four columns.
- `maxItems: 3` expands anything with more than three members or elements,
  regardless of how short the line would be.

Both are measured over the whole subtree, so a container that is approved for
one line keeps everything below it on that line too.

### Style options

`spaceInBraces` and `spaceInBrackets` only affect *inline* containers. Turning
both off (`{"a": 1}` and `[1, 2]`) still keeps objects and arrays visually
distinct at a glance, since the bracket characters differ.

`sortKeys` is the only option that changes the data's presentation order;
without it the input order is preserved byte for byte. Members with the same key
stay in the order they are in.

## Development

```bash
composer install
composer test       # PHPUnit
composer analyze    # PHPStan, level 10
```

`tests/testdata/` holds the same documents as the `testdata/` of the Go library.
