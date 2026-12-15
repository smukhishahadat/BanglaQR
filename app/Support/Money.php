<?php

namespace App\Support;

/** Display helpers for amounts and period-over-period changes. */
class Money
{
    /** ৳48.2M, ৳482.3K, ৳1,250 */
    public static function compact(float $n): string
    {
        $a = abs($n);
        $sign = $n < 0 ? '−' : '';

        return match (true) {
            $a >= 1_000_000 => $sign.'৳'.number_format($a / 1_000_000, 1).'M',
            $a >= 100_000 => $sign.'৳'.number_format($a / 1_000, 1).'K',
            default => $sign.'৳'.number_format($a),
        };
    }

    public static function full(float $n): string
    {
        return '৳'.number_format($n, 2);
    }

    /** Percentage change, or null when there is nothing to compare with. */
    public static function change(float $current, float $previous): ?float
    {
        return $previous > 0 ? round(($current - $previous) / $previous * 100, 1) : null;
    }

    /**
     * @return array{0:string,1:string} [text, css class: up|down|flat]
     */
    public static function delta(?float $value, string $unit, string $vs, bool $upIsGood = true): array
    {
        if ($value === null) {
            return ['No earlier data', 'flat'];
        }
        if (abs($value) < 0.05) {
            return ["No change {$vs}", 'flat'];
        }

        $text = ($value > 0 ? '+' : '−').number_format(abs($value), 1).$unit.' '.$vs;
        $good = ($value > 0) === $upIsGood;

        return [$text, $good ? 'up' : 'down'];
    }
}
