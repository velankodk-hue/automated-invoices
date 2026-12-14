<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * HasUlids, but a ULID in a URL resolves whatever its case: ULIDs are case-insensitive
 * by definition, people copy them in upper case, and the column compares bytes.
 *
 * @mixin Model
 */
trait HasUlidRouteKeys
{
    use HasUlids {
        HasUlids::resolveRouteBindingQuery as resolveUlidRouteBindingQuery;
    }

    /** The stored form of a ULID typed in any case. */
    public static function normalizeUlid(string $ulid): string
    {
        return strtolower(trim($ulid));
    }

    /**
     * @param  Model|Relation<*, *, *>  $query
     * @param  mixed  $value  a route parameter, untyped by the framework
     * @param  string|null  $field
     * @return Builder
     */
    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        return $this->resolveUlidRouteBindingQuery($query, is_string($value) ? self::normalizeUlid($value) : $value, $field);
    }
}
