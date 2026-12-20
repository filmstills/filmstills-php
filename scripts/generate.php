<?php

// Generates src/Types.php from openapi.json.
//
// php scripts/generate.php            rewrite the file
// php scripts/generate.php --check    fail when it is out of date
// php scripts/generate.php --fetch    download the live API description first

declare(strict_types=1);

const SPEC = __DIR__.'/../openapi.json';
const OUT = __DIR__.'/../src/Types.php';
const SPEC_URL = 'https://filmstills.io/docs/api/openapi.json';

$options = $_SERVER['argv'] ?? [];

if (in_array('--fetch', $options, true)) {
    $live = file_get_contents(SPEC_URL, context: stream_context_create(['http' => ['user_agent' => 'filmstills-php-codegen', 'timeout' => 30]]));
    // Objects, not arrays: an empty {} must stay {}.
    $json = json_encode(json_decode((string) $live, flags: JSON_THROW_ON_ERROR), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    // Two spaces, as in the other clients.
    file_put_contents(SPEC, preg_replace_callback('/^ +/m', fn ($m) => str_repeat(' ', intdiv(strlen($m[0]), 2)), $json)."\n");
}

/** @param array<string, mixed> $schema */
function type(array $schema): string
{
    if (isset($schema['$ref'])) {
        return basename($schema['$ref']);
    }
    if (isset($schema['anyOf'])) {
        return implode('|', array_map(type(...), $schema['anyOf']));
    }

    // The API may add values at any time, so an enum in an answer is just a string.
    return implode('|', array_map(fn (string $kind) => match ($kind) {
        'integer' => 'int',
        'number' => 'int|float',
        'boolean' => 'bool',
        'array' => 'list<'.type($schema['items']).'>',
        'object' => isset($schema['properties']) ? shape($schema) : 'array<string, mixed>',
        default => $kind,
    }, (array) $schema['type']));
}

/** @param array<string, mixed> $schema */
function shape(array $schema): string
{
    $fields = [];
    foreach ($schema['properties'] as $name => $value) {
        $fields[] = $name.(in_array($name, $schema['required'] ?? [], true) ? '' : '?').': '.type($value);
    }

    return 'array{'.implode(', ', $fields).'}';
}

$spec = json_decode((string) file_get_contents(SPEC), true, flags: JSON_THROW_ON_ERROR);

$types = '';
foreach ($spec['components']['schemas'] as $name => $schema) {
    if ($name !== 'Error') {
        $types .= " * @phpstan-type {$name} ".shape($schema)."\n";
    }
}

$text = <<<PHP
<?php

declare(strict_types=1);

namespace Filmstills;

/**
 * Types of the answers, for PHPStan and editors. Generated from openapi.json by scripts/generate.php: do not edit.
 *
{$types} */
final class Types
{
    public const API_VERSION = '{$spec['info']['version']}';
}

PHP;

if (! is_file(OUT) || file_get_contents(OUT) !== $text) {
    if (in_array('--check', $options, true)) {
        fwrite(STDERR, "src/Types.php is out of date: run composer generate\n");
        exit(1);
    }
    file_put_contents(OUT, $text);
    echo "wrote src/Types.php\n";
}
