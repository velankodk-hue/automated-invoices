<?php

declare(strict_types=1);

namespace App\Support;

use App\Ingestion\Data\LocationData;
use App\Models\ItemLocation;

/**
 * A route in one line: "Hotel Kämp → Keilaranta 13, Espoo · 3 stops". Each end is the first
 * part of its address; when that part is a street with a number, the town (postcode left out)
 * is added so it can be told apart.
 */
final class RouteSummary
{
    /**
     * @param  iterable<ItemLocation|LocationData>  $locations  in sequence order
     * @param  string  $separator  between the two ends; the invoice text uses " - " because
     *                             e-conomic's PDF font has no arrow
     */
    public static function short(iterable $locations, bool $withStops = true, string $separator = ' → '): string
    {
        $list = array_values([...$locations]);

        if ($list === []) {
            return '';
        }

        $route = self::place($list[0]->address);

        if (count($list) > 1) {
            $route .= $separator.self::place($list[count($list) - 1]->address);
        }

        $stops = count($list) - 2;

        if ($withStops && $stops > 0) {
            $route .= ' · '.trans_choice(':count stop|:count stops', $stops, ['count' => $stops]);
        }

        return $route;
    }

    public static function place(string $address): string
    {
        $parts = array_values(array_filter(array_map(trim(...), explode(',', $address)), static fn (string $part): bool => $part !== ''));

        if ($parts === []) {
            return trim($address);
        }

        $place = $parts[0];

        if (preg_match('/\d/', $place) === 1 && isset($parts[1])) {
            $town = trim((string) preg_replace('/\b[A-Z]{0,2}-?\d[\dA-Z\s]*\b/u', '', $parts[1]));

            if ($town !== '') {
                $place .= ', '.$town;
            }
        }

        return $place;
    }
}
