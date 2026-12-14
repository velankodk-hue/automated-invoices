<?php

declare(strict_types=1);

/**
 * The same amount as a JSON number or string in the forms sources and agents produce.
 * "JSON 85.0000" is what json_decode makes of a number written with four decimals.
 */
dataset('number formats', [
    'JSON 85.0000' => [static fn (int|float|string $value): float => json_decode(sprintf('%.4F', (float) $value), flags: JSON_THROW_ON_ERROR)],
    'float 85.0' => [static fn (int|float|string $value): float => (float) $value],
    'int 85' => [static fn (int|float|string $value): int => (int) $value],
    'string "85.00"' => [static fn (int|float|string $value): string => number_format((float) $value, 2, '.', '')],
    'string "85.0000"' => [static fn (int|float|string $value): string => sprintf('%.4F', (float) $value)],
]);
