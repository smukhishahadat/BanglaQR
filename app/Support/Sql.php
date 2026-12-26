<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Date-part expressions that work on SQLite, MySQL and PostgreSQL, for use inside selectRaw / groupBy. */
class Sql
{
    /** YYYY-MM-DD */
    public static function date(string $col = 'paid_at'): string
    {
        return "DATE({$col})";
    }

    /** 0-23 */
    public static function hour(string $col = 'paid_at'): string
    {
        return match (DB::getDriverName()) {
            'sqlite' => "CAST(strftime('%H', {$col}) AS INTEGER)",
            'pgsql' => "CAST(EXTRACT(HOUR FROM {$col}) AS INTEGER)",
            default => "HOUR({$col})",
        };
    }

    /** 0 = Sunday ... 6 = Saturday */
    public static function dow(string $col = 'paid_at'): string
    {
        return match (DB::getDriverName()) {
            'sqlite' => "CAST(strftime('%w', {$col}) AS INTEGER)",
            'pgsql' => "CAST(EXTRACT(DOW FROM {$col}) AS INTEGER)",
            default => "(DAYOFWEEK({$col}) - 1)",
        };
    }

    /** YYYY-MM */
    public static function ym(string $col = 'paid_at'): string
    {
        return match (DB::getDriverName()) {
            'sqlite' => "strftime('%Y-%m', {$col})",
            'pgsql' => "to_char({$col}, 'YYYY-MM')",
            default => "DATE_FORMAT({$col}, '%Y-%m')",
        };
    }
}
