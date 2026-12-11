<?php

declare(strict_types=1);

namespace App\Support\Database;

use BackedEnum;
use Illuminate\Support\Facades\DB;

/**
 * CHECK constraints for migrations. Laravel's schema builder has none, so they are added
 * with ALTER TABLE. Enum lists come from the PHP enum, so the database and the code can't
 * drift apart: a migration that adds a case must re-create the constraint.
 */
final class Check
{
    /**
     * @param  class-string<BackedEnum>  $enum
     */
    public static function in(string $table, string $column, string $enum): void
    {
        $values = array_map(
            static fn (BackedEnum $case): string => DB::getPdo()->quote((string) $case->value),
            $enum::cases(),
        );

        // Compared as bytes: the column's collation ignores case, so 'Queued' would pass otherwise.
        self::add($table, $column, sprintf('CAST(`%s` AS BINARY) IN (%s)', $column, implode(', ', $values)));
    }

    /**
     * Named {table}_{name}_check. MySQL lets NULL pass a CHECK, so nullable columns need nothing extra.
     */
    public static function add(string $table, string $name, string $expression): void
    {
        DB::statement(sprintf('ALTER TABLE `%s` ADD CONSTRAINT `%s_%s_check` CHECK (%s)', $table, $table, $name, $expression));
    }

    public static function currency(string $table, string $column = 'currency'): void
    {
        // 'c' = case-sensitive: the column's collation would otherwise accept "eur".
        self::add($table, $column, sprintf("REGEXP_LIKE(`%s`, '^[A-Z]{3}$', 'c')", $column));
    }
}
