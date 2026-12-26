<?php

namespace App\Support;

/**
 * Small server-rendered SVG charts. No JavaScript and no external library, so they work offline,
 * print cleanly and can be tested. Values are escaped; every point carries a <title> tooltip.
 */
class Charts
{
    public const PALETTE = ['#006B4E', '#7FC4AB', '#E5334A', '#2B5F9E', '#B7791F', '#5B3FA0', '#4B5753', '#9DB5AB'];

    /**
     * @param  list<string>  $labels
     * @param  list<array{name:string,values:list<float|int>,class?:string,area?:bool}>  $series  drawn in order
     * @param  array{fmt?:callable,min?:float,max?:float,title?:string}  $opt
     */
    public static function line(array $labels, array $series, array $opt = []): string
    {
        $w = 640;
        $h = 230;
        [$l, $r, $t, $b] = [48, 14, 14, 28];
        $fmt = $opt['fmt'] ?? fn ($v) => (string) round($v);
        $n = count($labels);

        $all = array_merge([0], ...array_map(fn ($s) => array_map('floatval', $s['values']), $series));
        $min = (float) ($opt['min'] ?? 0);
        $max = (float) ($opt['max'] ?? self::niceMax(max($all)));
        if ($max <= $min) {
            $max = $min + 1;
        }

        $x = fn (int $i) => $n > 1 ? $l + ($w - $l - $r) * $i / ($n - 1) : $l + ($w - $l - $r) / 2;
        $y = fn (float $v) => $t + ($h - $t - $b) * (1 - ($v - $min) / ($max - $min));

        $svg = '<svg viewBox="0 0 '.$w.' '.$h.'" role="img" aria-label="'.e($opt['title'] ?? 'Trend chart').'" class="chart-svg" preserveAspectRatio="xMidYMid meet">';

        foreach ([0, 0.25, 0.5, 0.75, 1] as $f) {
            $v = $min + ($max - $min) * $f;
            $yy = round($y($v), 1);
            $svg .= '<line class="ch-grid" x1="'.$l.'" x2="'.($w - $r).'" y1="'.$yy.'" y2="'.$yy.'"/>'
                .'<text class="ch-axis" x="'.($l - 6).'" y="'.($yy + 3).'" text-anchor="end">'.e($fmt($v)).'</text>';
        }

        $step = max(1, (int) ceil($n / 6));
        foreach ($labels as $i => $label) {
            if ($i % $step === 0) {
                $svg .= '<text class="ch-axis" x="'.round($x($i), 1).'" y="'.($h - 8).'" text-anchor="middle">'.e($label).'</text>';
            }
        }

        foreach ($series as $s) {
            $vals = array_values(array_map('floatval', $s['values']));
            if ($vals === []) {
                continue;
            }
            $class = $s['class'] ?? 'ch-cur';
            $pts = [];
            foreach ($vals as $i => $v) {
                $pts[] = round($x($i), 1).','.round($y($v), 1);
            }

            if (! empty($s['area']) && count($vals) > 1) {
                $svg .= '<polygon class="ch-area" points="'.round($x(0), 1).','.round($y($min), 1).' '.implode(' ', $pts).' '.round($x(count($vals) - 1), 1).','.round($y($min), 1).'"/>';
            }
            $svg .= count($vals) > 1
                ? '<polyline class="'.$class.'" points="'.implode(' ', $pts).'"/>'
                : '<circle class="ch-dot" cx="'.round($x(0), 1).'" cy="'.round($y($vals[0]), 1).'" r="3.5"/>';

            if ($class === 'ch-cur') {
                foreach ($vals as $i => $v) {
                    $svg .= '<circle class="ch-hit" cx="'.round($x($i), 1).'" cy="'.round($y($v), 1).'" r="'.($n > 60 ? 3 : 6).'"><title>'.e(($labels[$i] ?? '').': '.$fmt($v)).'</title></circle>';
                }
            }
        }

        return $svg.'</svg>';
    }

    /** @param list<array{label:string,value:float|int}> $slices */
    public static function donut(array $slices, string $centre = '', string $title = 'Share'): string
    {
        $total = array_sum(array_column($slices, 'value'));
        $svg = '<svg viewBox="0 0 42 42" role="img" aria-label="'.e($title).'" class="donut-svg">'
            .'<circle cx="21" cy="21" r="15.9155" fill="none" stroke="#EDF2EF" stroke-width="6"/>';

        if ($total > 0) {
            $offset = 25.0;
            foreach ($slices as $i => $s) {
                $pct = $s['value'] / $total * 100;
                if ($pct <= 0) {
                    continue;
                }
                $svg .= '<circle cx="21" cy="21" r="15.9155" fill="none" stroke="'.self::PALETTE[$i % count(self::PALETTE)].'" stroke-width="6" '
                    .'stroke-dasharray="'.round($pct, 3).' '.round(100 - $pct, 3).'" stroke-dashoffset="'.round($offset, 3).'"><title>'.e($s['label'].': '.round($pct, 1).'%').'</title></circle>';
                $offset -= $pct;
            }
        }
        if ($centre !== '') {
            $svg .= '<text x="21" y="22.5" text-anchor="middle" class="donut-centre">'.e($centre).'</text>';
        }

        return $svg.'</svg>';
    }

    /** @param list<float|int> $values */
    public static function spark(array $values, int $w = 96, int $h = 28): string
    {
        $values = array_values(array_map('floatval', $values));
        if (count($values) < 2) {
            return '';
        }

        $min = min($values);
        $max = max($values);
        $span = ($max - $min) ?: 1;
        $n = count($values);
        $pts = [];
        foreach ($values as $i => $v) {
            $pts[] = round(2 + ($w - 4) * $i / ($n - 1), 1).','.round(2 + ($h - 4) * (1 - ($v - $min) / $span), 1);
        }

        return '<svg viewBox="0 0 '.$w.' '.$h.'" class="spark-svg" aria-hidden="true"><polyline class="ch-cur" points="'.implode(' ', $pts).'"/></svg>';
    }

    public static function color(int $i): string
    {
        return self::PALETTE[$i % count(self::PALETTE)];
    }

    private static function niceMax(float $v): float
    {
        if ($v <= 0) {
            return 1;
        }
        $p = 10 ** floor(log10($v));
        foreach ([1, 2, 2.5, 5, 10] as $m) {
            if ($v <= $m * $p) {
                return $m * $p;
            }
        }

        return 10 * $p;
    }
}
