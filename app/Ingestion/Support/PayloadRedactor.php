<?php

declare(strict_types=1);

namespace App\Ingestion\Support;

/**
 * Replaces the values at given dot paths of a payload with "[redacted]". Only values that are
 * there and not empty are replaced, so a redacted payload keeps its shape and nothing is added.
 */
final class PayloadRedactor
{
    public const string MARK = '[redacted]';

    /**
     * @param  array<array-key, mixed>  $payload
     * @param  list<string>  $paths
     * @return array{0: array<array-key, mixed>, 1: bool} the payload and whether anything changed
     */
    public static function redact(array $payload, array $paths): array
    {
        $changed = false;

        foreach ($paths as $path) {
            $payload = self::apply($payload, explode('.', $path), $changed);
        }

        return [$payload, $changed];
    }

    /**
     * Decoded JSON: a node is of any type until checked.
     *
     * @param  list<string>  $segments
     */
    private static function apply(mixed $node, array $segments, bool &$changed): mixed
    {
        if (! is_array($node) || $segments === []) {
            return $node;
        }

        $segment = array_shift($segments);
        $keys = $segment === '*' ? (array_is_list($node) ? array_keys($node) : []) : [$segment];

        foreach ($keys as $key) {
            if (! array_key_exists($key, $node)) {
                continue;
            }

            if ($segments !== []) {
                $node[$key] = self::apply($node[$key], $segments, $changed);

                continue;
            }

            if ($node[$key] !== null && $node[$key] !== '' && $node[$key] !== self::MARK) {
                $node[$key] = self::MARK;
                $changed = true;
            }
        }

        return $node;
    }
}
