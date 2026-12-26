<?php

namespace App\Services;

use App\Models\ApiClient;
use App\Models\Dispute;
use App\Models\Merchant;
use App\Models\OfficerProfile;
use App\Models\QrCode;
use App\Models\Refund;
use App\Models\Settlement;
use App\Models\Transaction;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Support\Money;
use App\Support\Sql;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Business analytics for administrators. Every figure is computed from the live tables; nothing is cached or estimated.
 * Payment metrics honour the channel / category / city filters. Merchant-lifecycle, team and partner metrics describe the period only.
 */
class Analytics
{
    public const RANGES = [
        '7d' => 'Last 7 days', '30d' => 'Last 30 days', '90d' => 'Last 90 days', '180d' => 'Last 6 months', '365d' => 'Last 12 months',
        'mtd' => 'This month', 'lastmonth' => 'Last month', 'custom' => 'Custom range',
    ];

    private const SUMS = "count(*) as attempts, sum(case when status = 'success' then 1 else 0 end) as ok, sum(case when status = 'success' then amount else 0 end) as gpv, sum(case when status = 'success' then mdr_amount else 0 end) as mdr";

    private const WEEKDAYS = [6 => 'Sat', 0 => 'Sun', 1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri'];

    // ---------------------------------------------------------------- period and filters

    /** @return array{range:string,from:Carbon,to:Carbon,prevFrom:Carbon,prevTo:Carbon,days:int,gran:string,label:string} */
    public function period(string $range, ?string $from = null, ?string $to = null): array
    {
        $end = now()->endOfDay();
        $last = now()->subMonthNoOverflow();

        [$f, $t] = match ($range) {
            '7d' => [now()->subDays(6)->startOfDay(), $end],
            '90d' => [now()->subDays(89)->startOfDay(), $end],
            '180d' => [now()->subDays(179)->startOfDay(), $end],
            '365d' => [now()->subDays(364)->startOfDay(), $end],
            'mtd' => [now()->startOfMonth(), $end],
            'lastmonth' => [$last->copy()->startOfMonth(), $last->copy()->endOfMonth()],
            'custom' => [Carbon::parse($from ?: now()->subDays(29))->startOfDay(), Carbon::parse($to ?: now())->endOfDay()],
            default => [now()->subDays(29)->startOfDay(), $end],
        };
        $range = array_key_exists($range, self::RANGES) ? $range : '30d';

        if ($f->gt($t)) {
            [$f, $t] = [$t->copy()->startOfDay(), $f->copy()->endOfDay()];
        }
        if ($f->copy()->startOfDay()->diffInDays($t->copy()->startOfDay()) > 729) {
            $f = $t->copy()->subDays(729)->startOfDay();
        }

        $days = (int) $f->copy()->startOfDay()->diffInDays($t->copy()->startOfDay()) + 1;

        return [
            'range' => $range, 'from' => $f, 'to' => $t,
            'prevFrom' => $f->copy()->subDays($days)->startOfDay(), 'prevTo' => $f->copy()->subSecond(),
            'days' => $days,
            'gran' => $days <= 62 ? 'day' : ($days <= 200 ? 'week' : 'month'),
            'label' => $f->format('j M').($f->year !== $t->year ? ' '.$f->year : '').' to '.$t->format('j M Y'),
        ];
    }

    /** @return array{channel:?string,mcc:?string,city:?string} */
    public function filters(?string $channel, ?string $mcc, ?string $city): array
    {
        return [
            'channel' => array_key_exists((string) $channel, config('bangla_qr.channels')) ? $channel : null,
            'mcc' => array_key_exists((string) $mcc, config('bangla_qr.mcc')) ? $mcc : null,
            'city' => filled($city) ? mb_substr(trim($city), 0, 60) : null,
        ];
    }

    // ---------------------------------------------------------------- everything

    public function build(array $p, array $f): array
    {
        $daily = $this->daily($p, $f);
        $refundDaily = $this->refundDaily($p, $f);
        $trend = $this->trend($daily, $refundDaily, $p);

        $cur = $this->totals($daily, $refundDaily, $p['from'], $p['to']);
        $prev = $this->totals($daily, $refundDaily, $p['prevFrom'], $p['prevTo']);
        $cur['merchants'] = $this->distinct($f, $p['from'], $p['to'], 'merchant_id');
        $prev['merchants'] = $this->distinct($f, $p['prevFrom'], $p['prevTo'], 'merchant_id');

        $customers = $this->customers($p, $f);
        $service = $this->service($p, $f, $cur);
        $mix = $this->mix($p, $f);
        $merchants = $this->merchants($p, $f, $mix['merchantRows']);
        $team = $this->team($p);

        $data = [
            'period' => $p, 'filters' => $f, 'cur' => $cur, 'prev' => $prev, 'trend' => $trend,
            'mix' => $mix, 'merchants' => $merchants, 'customers' => $customers, 'service' => $service, 'team' => $team,
            'partners' => $this->partners($p), 'heat' => $this->heat($p, $f),
        ];
        $data['kpis'] = $this->kpis($data);
        $data['insights'] = $this->insights($data);

        return $data;
    }

    // ---------------------------------------------------------------- payments

    private function txBase(array $f): Builder
    {
        return Transaction::query()
            ->when($f['channel'], fn ($q, $v) => $q->where('channel', $v))
            ->when($f['mcc'] || $f['city'], fn ($q) => $q->whereIn('merchant_id', Merchant::query()
                ->when($f['mcc'], fn ($m, $v) => $m->where('mcc', $v))->when($f['city'], fn ($m, $v) => $m->where('city', $v))->select('id')));
    }

    /** One row per day over the current and previous period together. @return Collection<string,object> */
    private function daily(array $p, array $f): Collection
    {
        return $this->txBase($f)->whereBetween('paid_at', [$p['prevFrom'], $p['to']])
            ->selectRaw(Sql::date().' as d, '.self::SUMS)->groupBy('d')->get()->keyBy('d');
    }

    private function refundDaily(array $p, array $f): Collection
    {
        return $this->refundBase($f)->whereBetween('created_at', [$p['prevFrom'], $p['to']])
            ->selectRaw(Sql::date('created_at').' as d, count(*) as n, sum(amount) as amount, sum(mdr_returned) as mdr')->groupBy('d')->get()->keyBy('d');
    }

    private function refundBase(array $f): Builder
    {
        return Refund::query()->whereIn('status', [Refund::APPROVED, Refund::REFUNDED])
            ->when($f['channel'] || $f['mcc'] || $f['city'], fn ($q) => $q->whereIn('transaction_id', $this->txBase($f)->select('id')));
    }

    /** @return array{gpv:float,ok:int,attempts:int,mdr:float,returned:float,refundAmount:float,refundCount:int,revenue:float,rate:float,avg:float,take:float,refundRate:float} */
    private function totals(Collection $daily, Collection $refunds, Carbon $from, Carbon $to): array
    {
        $t = ['gpv' => 0.0, 'ok' => 0, 'attempts' => 0, 'mdr' => 0.0, 'returned' => 0.0, 'refundAmount' => 0.0, 'refundCount' => 0];
        [$a, $b] = [$from->format('Y-m-d'), $to->format('Y-m-d')];

        foreach ($daily as $d => $r) {
            if ($d >= $a && $d <= $b) {
                $t['gpv'] += (float) $r->gpv;
                $t['ok'] += (int) $r->ok;
                $t['attempts'] += (int) $r->attempts;
                $t['mdr'] += (float) $r->mdr;
            }
        }
        foreach ($refunds as $d => $r) {
            if ($d >= $a && $d <= $b) {
                $t['returned'] += (float) $r->mdr;
                $t['refundAmount'] += (float) $r->amount;
                $t['refundCount'] += (int) $r->n;
            }
        }

        $t['revenue'] = round($t['mdr'] - $t['returned'], 2);
        $t['rate'] = $t['attempts'] ? round($t['ok'] / $t['attempts'] * 100, 2) : 0.0;
        $t['avg'] = $t['ok'] ? $t['gpv'] / $t['ok'] : 0.0;
        $t['take'] = $t['gpv'] > 0 ? $t['revenue'] / $t['gpv'] * 100 : 0.0;
        $t['refundRate'] = $t['gpv'] > 0 ? $t['refundAmount'] / $t['gpv'] * 100 : 0.0;

        return $t;
    }

    private function distinct(array $f, Carbon $from, Carbon $to, string $col): int
    {
        return (int) $this->txBase($f)->successful()->whereBetween('paid_at', [$from, $to])->distinct()->count($col);
    }

    /**
     * Current and previous period rolled up into day / week / month buckets, aligned so bucket i of one lines up with bucket i of the other.
     * Partial weeks or months at the ends of the range are included as they are.
     */
    private function trend(Collection $daily, Collection $refunds, array $p): array
    {
        $zero = fn () => ['gpv' => 0.0, 'ok' => 0, 'attempts' => 0, 'mdr' => 0.0, 'returned' => 0.0];
        $cur = [];
        $prev = [];
        $labels = [];

        for ($d = $p['from']->copy()->startOfDay(); $d->lte($p['to']); $d->addDay()) {
            $k = $this->bucketKey($d, $p['gran']);
            if (! isset($cur[$k])) {
                $cur[$k] = $zero();
                $prev[$k] = $zero();
                $labels[$k] = $this->bucketLabel($d, $p['gran']);
            }
            $this->addDay($cur[$k], $daily[$d->format('Y-m-d')] ?? null, $refunds[$d->format('Y-m-d')] ?? null);
            $pd = $d->copy()->subDays($p['days'])->format('Y-m-d');
            $this->addDay($prev[$k], $daily[$pd] ?? null, $refunds[$pd] ?? null);
        }

        $rows = [];
        $series = fn (array $buckets, callable $fn) => array_values(array_map($fn, $buckets));
        foreach ($cur as $k => $c) {
            $rows[] = $c + ['key' => $k, 'label' => $labels[$k], 'revenue' => round($c['mdr'] - $c['returned'], 2),
                'rate' => $c['attempts'] ? round($c['ok'] / $c['attempts'] * 100, 2) : 0.0, 'prevGpv' => $prev[$k]['gpv']];
        }

        return [
            'labels' => array_values($labels),
            'rows' => $rows,
            'gpv' => ['cur' => $series($cur, fn ($b) => $b['gpv']), 'prev' => $series($prev, fn ($b) => $b['gpv'])],
            'ok' => ['cur' => $series($cur, fn ($b) => $b['ok']), 'prev' => $series($prev, fn ($b) => $b['ok'])],
            'revenue' => ['cur' => $series($cur, fn ($b) => round($b['mdr'] - $b['returned'], 2)), 'prev' => $series($prev, fn ($b) => round($b['mdr'] - $b['returned'], 2))],
            'rate' => ['cur' => $series($cur, fn ($b) => $b['attempts'] ? round($b['ok'] / $b['attempts'] * 100, 2) : 0.0),
                'prev' => $series($prev, fn ($b) => $b['attempts'] ? round($b['ok'] / $b['attempts'] * 100, 2) : 0.0)],
        ];
    }

    private function addDay(array &$bucket, ?object $tx, ?object $refund): void
    {
        if ($tx) {
            $bucket['gpv'] += (float) $tx->gpv;
            $bucket['ok'] += (int) $tx->ok;
            $bucket['attempts'] += (int) $tx->attempts;
            $bucket['mdr'] += (float) $tx->mdr;
        }
        if ($refund) {
            $bucket['returned'] += (float) $refund->mdr;
        }
    }

    private function bucketKey(Carbon $d, string $gran): string
    {
        return match ($gran) {
            'week' => $d->copy()->startOfWeek(Carbon::MONDAY)->format('Y-m-d'),
            'month' => $d->format('Y-m'),
            default => $d->format('Y-m-d'),
        };
    }

    private function bucketLabel(Carbon $d, string $gran): string
    {
        return match ($gran) {
            'week' => 'w/c '.$d->copy()->startOfWeek(Carbon::MONDAY)->format('j M'),
            'month' => $d->format("M 'y"),
            default => $d->format('j M'),
        };
    }

    // ---------------------------------------------------------------- headline numbers

    private function kpis(array $d): array
    {
        [$c, $p, $tr] = [$d['cur'], $d['prev'], $d['trend']];
        $vs = 'vs previous period';
        $approved = Merchant::where('status', Merchant::APPROVED)
            ->when($d['filters']['mcc'], fn ($q, $v) => $q->where('mcc', $v))->when($d['filters']['city'], fn ($q, $v) => $q->where('city', $v))->count();
        $disputes = $d['service']['disputes'];

        return [
            ['key' => 'gpv', 'label' => 'Payment volume (GPV)', 'value' => Money::compact($c['gpv']), 'delta' => Money::delta(Money::change($c['gpv'], $p['gpv']), '%', $vs),
                'spark' => $tr['gpv']['cur'], 'hint' => number_format($c['ok']).' successful payments'],
            ['key' => 'revenue', 'label' => 'Net revenue (MDR)', 'value' => Money::compact($c['revenue']), 'delta' => Money::delta(Money::change($c['revenue'], $p['revenue']), '%', $vs),
                'spark' => $tr['revenue']['cur'], 'hint' => 'Take rate '.number_format($c['take'], 2).'% of volume'],
            ['key' => 'txns', 'label' => 'Transactions', 'value' => number_format($c['ok']), 'delta' => Money::delta(Money::change($c['ok'], $p['ok']), '%', $vs),
                'spark' => $tr['ok']['cur'], 'hint' => number_format($c['attempts']).' attempts'],
            ['key' => 'rate', 'label' => 'Success rate', 'value' => number_format($c['rate'], 1).'%',
                'delta' => Money::delta($p['attempts'] ? round($c['rate'] - $p['rate'], 1) : null, ' pts', $vs), 'spark' => $tr['rate']['cur'], 'hint' => number_format($c['attempts'] - $c['ok']).' failed'],
            ['key' => 'ticket', 'label' => 'Average ticket', 'value' => '৳'.number_format($c['avg']), 'delta' => Money::delta(Money::change($c['avg'], $p['avg']), '%', $vs), 'spark' => [], 'hint' => 'per successful payment'],
            ['key' => 'merchants', 'label' => 'Active merchants', 'value' => number_format($c['merchants']), 'delta' => Money::delta(Money::change($c['merchants'], $p['merchants']), '%', $vs),
                'spark' => [], 'hint' => $approved ? 'of '.number_format($approved).' approved ('.round($c['merchants'] / $approved * 100).'%)' : 'no approved merchants'],
            ['key' => 'refunds', 'label' => 'Refund rate', 'value' => number_format($c['refundRate'], 2).'%', 'delta' => Money::delta(Money::change($c['refundRate'], $p['refundRate']), '%', $vs, false),
                'spark' => [], 'hint' => Money::compact($c['refundAmount']).' across '.number_format($c['refundCount']).' refund'.($c['refundCount'] === 1 ? '' : 's')],
            ['key' => 'disputes', 'label' => 'Disputes opened', 'value' => number_format($disputes['opened']), 'delta' => Money::delta(Money::change($disputes['opened'], $disputes['prevOpened']), '%', $vs, false),
                'spark' => [], 'hint' => $disputes['rate'] === null ? 'no customer payments to compare' : number_format($disputes['rate'], 2).'% of customer payments'],
        ];
    }

    // ---------------------------------------------------------------- mix

    private function mix(array $p, array $f): array
    {
        $window = [$p['from'], $p['to']];
        $names = config('bangla_qr.channels');

        $channelRows = $this->txBase($f)->whereBetween('paid_at', $window)->selectRaw('channel, '.self::SUMS)->groupBy('channel')->orderByDesc('gpv')->get();
        $gpvTotal = (float) $channelRows->sum('gpv');
        $channels = $channelRows->map(fn ($r) => [
            'label' => $names[$r->channel] ?? $r->channel, 'gpv' => (float) $r->gpv, 'ok' => (int) $r->ok, 'attempts' => (int) $r->attempts,
            'share' => $gpvTotal > 0 ? (float) $r->gpv / $gpvTotal * 100 : 0.0,
            'rate' => $r->attempts ? $r->ok / $r->attempts * 100 : 0.0, 'avg' => $r->ok ? (float) $r->gpv / $r->ok : 0.0,
        ])->values()->all();

        $merchantRows = $this->txBase($f)->successful()->whereBetween('paid_at', $window)
            ->selectRaw('merchant_id, count(*) as ok, sum(amount) as gpv, sum(mdr_amount) as mdr')->groupBy('merchant_id')->orderByDesc('gpv')->get();
        $info = Merchant::whereIn('id', $merchantRows->pluck('merchant_id'))->get(['id', 'business_name', 'merchant_code', 'city', 'mcc'])->keyBy('id');
        $rows = $merchantRows->map(fn ($r) => [
            'id' => $r->merchant_id, 'name' => $info[$r->merchant_id]->business_name ?? 'Unknown', 'city' => $info[$r->merchant_id]->city ?? '—',
            'mcc' => $info[$r->merchant_id]->mcc ?? null, 'gpv' => (float) $r->gpv, 'ok' => (int) $r->ok, 'mdr' => (float) $r->mdr,
        ])->all();

        $group = function (callable $key, callable $label) use ($rows, $gpvTotal) {
            $acc = [];
            foreach ($rows as $r) {
                $k = $label($key($r));
                $acc[$k] = ($acc[$k] ?? 0.0) + $r['gpv'];
            }
            arsort($acc);

            return collect($acc)->take(8)->map(fn ($v, $k) => ['label' => $k, 'gpv' => $v, 'share' => $gpvTotal > 0 ? $v / $gpvTotal * 100 : 0.0])->values()->all();
        };
        $mccNames = config('bangla_qr.mcc');

        return [
            'gpvTotal' => $gpvTotal,
            'channels' => $channels,
            'categories' => $group(fn ($r) => $r['mcc'], fn ($v) => $mccNames[$v] ?? 'Other'),
            'cities' => $group(fn ($r) => $r['city'], fn ($v) => $v ?: 'Unknown'),
            'sources' => $this->sources($f, $window, $gpvTotal),
            'merchantRows' => $rows,
        ];
    }

    /** Where payments came from. A payment on a partner-created QR counts as the partner; otherwise a customer-portal payment; otherwise the PSP / switch. */
    private function sources(array $f, array $window, float $total): array
    {
        $base = fn () => $this->txBase($f)->successful()->whereBetween('paid_at', $window);
        $apiQrs = QrCode::whereNotNull('api_client_id')->select('id');

        $partner = (float) $base()->whereIn('qr_code_id', $apiQrs)->sum('amount');
        $portal = (float) $base()->whereNotNull('customer_id')->where(fn ($q) => $q->whereNull('qr_code_id')->orWhereNotIn('qr_code_id', QrCode::whereNotNull('api_client_id')->select('id')))->sum('amount');
        $other = max(0.0, $total - $partner - $portal);

        return collect([['label' => 'PSP / switch', 'gpv' => $other], ['label' => 'Customer portal', 'gpv' => $portal], ['label' => 'Partner API QR', 'gpv' => $partner]])
            ->map(fn ($s) => $s + ['share' => $total > 0 ? $s['gpv'] / $total * 100 : 0.0])->all();
    }

    // ---------------------------------------------------------------- merchants

    private function merchants(array $p, array $f, array $rows): array
    {
        $scope = fn () => Merchant::query()->when($f['mcc'], fn ($q, $v) => $q->where('mcc', $v))->when($f['city'], fn ($q, $v) => $q->where('city', $v));
        $cohort = fn () => $scope()->whereBetween('created_at', [$p['from'], $p['to']]);
        $live = [Merchant::APPROVED, Merchant::SUSPENDED];

        $created = $cohort()->count();
        $pct = fn (int $n) => $created ? round($n / $created * 100, 1) : 0.0;
        $submitted = $cohort()->where('status', '!=', Merchant::DRAFT)->count();
        $approved = $cohort()->whereIn('status', $live)->count();
        $transacting = $cohort()->whereIn('status', $live)->whereHas('transactions', fn ($q) => $q->successful())->count();
        $viaDashboard = $cohort()->whereNotNull('onboarded_by')->count();

        $total = array_sum(array_column($rows, 'gpv'));
        $running = 0.0;
        $pareto = 0;
        foreach ($rows as $r) {
            $running += $r['gpv'];
            $pareto++;
            if ($total > 0 && $running / $total >= 0.8) {
                break;
            }
        }
        $top = array_slice($rows, 0, 10);
        foreach ($top as $i => $r) {
            $top[$i]['share'] = $total > 0 ? $r['gpv'] / $total * 100 : 0.0;
        }

        $recent = fn ($q) => $q->successful()->where('paid_at', '>=', now()->subDays(30));

        return [
            'funnel' => [
                ['label' => 'Applications created', 'n' => $created, 'pct' => $created ? 100.0 : 0.0],
                ['label' => 'Submitted for review', 'n' => $submitted, 'pct' => $pct($submitted)],
                ['label' => 'Approved', 'n' => $approved, 'pct' => $pct($approved)],
                ['label' => 'Took a first payment', 'n' => $transacting, 'pct' => $pct($transacting)],
            ],
            'rejected' => $cohort()->where('status', Merchant::REJECTED)->count(),
            'viaDashboard' => $viaDashboard, 'selfRegistered' => $created - $viaDashboard,
            'top' => $top,
            'top1' => $rows ? ($total > 0 ? $rows[0]['gpv'] / $total * 100 : 0.0) : 0.0,
            'top1Name' => $rows[0]['name'] ?? null,
            'top10' => array_sum(array_column($top, 'share')),
            'pareto' => $pareto, 'payingMerchants' => count($rows),
            'dormant' => $scope()->where('status', Merchant::APPROVED)->whereDoesntHave('transactions', $recent)->count(),
            'neverPaid' => $scope()->where('status', Merchant::APPROVED)->whereDoesntHave('transactions', fn ($q) => $q->successful())->count(),
            'cohorts' => $this->cohorts(),
        ];
    }

    /** Of the merchants whose first payment fell in each of the last six months, the share still taking payments k months later. */
    private function cohorts(): array
    {
        $months = collect(range(5, 0))->map(fn ($i) => now()->startOfMonth()->subMonthsNoOverflow($i));
        $start = $months->first();

        $firsts = Transaction::successful()->selectRaw('merchant_id, min(paid_at) as first_at')->groupBy('merchant_id')
            ->havingRaw('min(paid_at) >= ?', [$start->toDateTimeString()])->get()
            ->map(fn ($r) => ['id' => $r->merchant_id, 'ym' => Carbon::parse($r->first_at)->format('Y-m')]);

        $active = Transaction::successful()->where('paid_at', '>=', $start)->whereIn('merchant_id', $firsts->pluck('id'))
            ->selectRaw('merchant_id, '.Sql::ym().' as ym')->groupBy('merchant_id', 'ym')->get()
            ->groupBy('ym')->map(fn ($g) => $g->pluck('merchant_id')->flip());

        $rows = [];
        foreach ($months as $i => $m) {
            $ids = $firsts->where('ym', $m->format('Y-m'))->pluck('id');
            $cells = [];
            for ($k = 0; $k <= 5 - $i; $k++) {
                $ym = $m->copy()->addMonthsNoOverflow($k)->format('Y-m');
                $n = $ids->filter(fn ($id) => isset($active[$ym][$id]))->count();
                $cells[] = $ids->count() ? round($n / $ids->count() * 100) : null;
            }
            $rows[] = ['label' => $m->format("M 'y"), 'size' => $ids->count(), 'cells' => $cells];
        }

        return ['rows' => $rows, 'offsets' => range(0, 5)];
    }

    // ---------------------------------------------------------------- customers (people who pay)

    private function customers(array $p, array $f): array
    {
        $q = fn (Carbon $a, Carbon $b) => $this->txBase($f)->successful()->whereNotNull('customer_id')->whereBetween('paid_at', [$a, $b]);

        $active = (int) $q($p['from'], $p['to'])->distinct()->count('customer_id');
        $payments = (int) $q($p['from'], $p['to'])->count();
        $spend = (float) $q($p['from'], $p['to'])->sum('amount');
        $repeaters = $q($p['from'], $p['to'])->select('customer_id')->groupBy('customer_id')->havingRaw('count(*) >= 2')->get()->count();
        $new = Transaction::successful()->whereNotNull('customer_id')->selectRaw('customer_id, min(paid_at) as first_at')->groupBy('customer_id')
            ->havingRaw('min(paid_at) between ? and ?', [$p['from']->toDateTimeString(), $p['to']->toDateTimeString()])->get()->count();

        return [
            'active' => $active, 'prevActive' => (int) $q($p['prevFrom'], $p['prevTo'])->distinct()->count('customer_id'),
            'new' => $new, 'payments' => $payments,
            'repeatRate' => $active ? round($repeaters / $active * 100, 1) : 0.0,
            'perPayer' => $active ? round($payments / $active, 1) : 0.0,
            'spendPerPayer' => $active ? $spend / $active : 0.0,
            'signups' => User::where('role', User::CUSTOMER)->whereBetween('created_at', [$p['from'], $p['to']])->count(),
            'total' => User::where('role', User::CUSTOMER)->count(),
        ];
    }

    // ---------------------------------------------------------------- service quality and risk

    private function service(array $p, array $f, array $cur): array
    {
        $hours = fn (Collection $rows, string $from, string $to) => $rows->isEmpty() ? null
            : round($rows->avg(fn ($r) => abs(Carbon::parse($r->{$from})->diffInMinutes(Carbon::parse($r->{$to})))) / 60, 1);

        $decided = Refund::whereNotNull('decided_at')->whereBetween('decided_at', [$p['from'], $p['to']])->get(['created_at', 'decided_at']);
        $opened = Dispute::whereBetween('created_at', [$p['from'], $p['to']])->count();
        $customerPayments = (int) $this->txBase($f)->successful()->whereNotNull('customer_id')->whereBetween('paid_at', [$p['from'], $p['to']])->count();
        $closed = Dispute::whereIn('status', [Dispute::RESOLVED, Dispute::REJECTED])->whereNotNull('handled_at')->whereBetween('handled_at', [$p['from'], $p['to']])->get(['created_at', 'handled_at']);

        $paid = Settlement::where('status', Settlement::PAID)->whereBetween('paid_at', [$p['from'], $p['to']])->get(['paid_at', 'period_end', 'net_amount']);
        $lags = $paid->filter(fn ($s) => $s->period_end)->map(fn ($s) => abs($s->period_end->diffInHours($s->paid_at)) / 24);

        $owed = (float) Transaction::successful()->whereNull('settlement_id')->sum('net_amount')
            + (float) Settlement::whereIn('status', [Settlement::PENDING, Settlement::APPROVED, Settlement::HELD])->sum('net_amount')
            - (float) Refund::whereIn('status', [Refund::APPROVED, Refund::REFUNDED])->whereNull('settlement_id')->sum('merchant_debit');

        return [
            'refundDecisionHours' => $hours($decided, 'created_at', 'decided_at'),
            'refundsOpen' => Refund::where('status', Refund::REQUESTED)->count(),
            'disputes' => [
                'opened' => $opened,
                'prevOpened' => Dispute::whereBetween('created_at', [$p['prevFrom'], $p['prevTo']])->count(),
                'open' => Dispute::whereIn('status', Dispute::ACTIVE)->count(),
                'rate' => $customerPayments ? $opened / $customerPayments * 100 : null,
                'resolveHours' => $hours($closed, 'created_at', 'handled_at'),
            ],
            'settlements' => [
                'paidCount' => $paid->count(), 'paidNet' => (float) $paid->sum('net_amount'),
                'lagDays' => $lags->isEmpty() ? null : round($lags->avg(), 1),
                'awaitingApproval' => Settlement::where('status', Settlement::PENDING)->count(),
                'held' => Settlement::where('status', Settlement::HELD)->count(),
                'payable' => max(0.0, $owed),
            ],
        ];
    }

    // ---------------------------------------------------------------- team

    private function team(array $p): array
    {
        $window = [$p['from'], $p['to']];

        $officers = User::where('role', User::OFFICER)->orderBy('name')->get()->map(function (User $u) use ($window) {
            $own = fn () => Merchant::where('onboarded_by', $u->id);
            $apps = $own()->whereBetween('created_at', $window)->count();
            $approvals = $own()->whereIn('status', [Merchant::APPROVED, Merchant::SUSPENDED])->whereBetween('reviewed_at', $window)->count();

            return [
                'name' => $u->name, 'employee' => OfficerProfile::where('user_id', $u->id)->value('employee_id') ?? '—',
                'applications' => $apps, 'approvals' => $approvals,
                'rate' => $apps ? min(100, (int) round($approvals / $apps * 100)) : 0,
                'qr' => QrCode::where('issued_by', $u->id)->whereBetween('created_at', $window)->count(),
                'gpv' => (float) Transaction::successful()->whereBetween('paid_at', $window)->whereIn('merchant_id', $own()->select('id'))->sum('amount'),
            ];
        })->sortByDesc('approvals')->values()->all();

        $sla = (int) config('bangla_qr.onboarding.sla_hours');
        $decisions = Merchant::whereIn('status', [Merchant::APPROVED, Merchant::REJECTED])->whereNotNull('submitted_at')->whereBetween('reviewed_at', $window)->get(['submitted_at', 'reviewed_at'])
            ->map(fn ($m) => abs($m->submitted_at->diffInMinutes($m->reviewed_at)) / 60);
        $open = Merchant::open()->get(['id', 'status', 'created_at', 'submitted_at']);

        return [
            'officers' => $officers,
            'sla' => [
                'hours' => $sla, 'decided' => $decisions->count(),
                'avgHours' => $decisions->isEmpty() ? null : round($decisions->avg(), 1),
                'withinPct' => $decisions->isEmpty() ? null : (int) round($decisions->filter(fn ($h) => $h <= $sla)->count() / $decisions->count() * 100),
                'queue' => $open->count(), 'overdue' => $open->filter(fn ($m) => $m->isOverdue())->count(),
            ],
        ];
    }

    // ---------------------------------------------------------------- partners

    private function partners(array $p): array
    {
        $window = [$p['from'], $p['to']];

        return ApiClient::orderBy('name')->get()->map(function (ApiClient $c) use ($window) {
            $created = $c->qrCodes()->whereBetween('created_at', $window)->count();
            $deliveries = $c->deliveries()->whereBetween('created_at', $window);

            return [
                'name' => $c->name, 'active' => $c->is_active, 'qr' => $created,
                'paid' => $c->qrCodes()->whereBetween('created_at', $window)->where('status', QrCode::USED)->count(),
                'gpv' => (float) Transaction::successful()->whereBetween('paid_at', $window)->whereIn('qr_code_id', $c->qrCodes()->select('id'))->sum('amount'),
                'webhooks' => (clone $deliveries)->count(),
                'webhookOk' => (clone $deliveries)->where('status', 'delivered')->count(),
            ];
        })->sortByDesc('gpv')->values()->all();
    }

    // ---------------------------------------------------------------- when people pay

    private function heat(array $p, array $f): array
    {
        $rows = $this->txBase($f)->successful()->whereBetween('paid_at', [$p['from'], $p['to']])
            ->selectRaw(Sql::dow().' as dow, '.Sql::hour().' as hr, count(*) as n, sum(amount) as gpv')->groupBy('dow', 'hr')->get();

        $cells = [];
        $max = 0;
        $peak = null;
        foreach ($rows as $r) {
            $cells[(int) $r->dow][(int) $r->hr] = ['n' => (int) $r->n, 'gpv' => (float) $r->gpv];
            if ($r->n > $max) {
                $max = (int) $r->n;
                $peak = self::WEEKDAYS[(int) $r->dow].' '.str_pad((string) (int) $r->hr, 2, '0', STR_PAD_LEFT).':00';
            }
        }

        return ['cells' => $cells, 'max' => $max, 'peak' => $peak, 'days' => self::WEEKDAYS];
    }

    // ---------------------------------------------------------------- what stands out

    /** @return list<array{0:string,1:string,2:string}> [tone ok|warn|bad, text, link route or ''] */
    private function insights(array $d): array
    {
        [$c, $p] = [$d['cur'], $d['prev']];
        $out = [];

        if ($c['attempts'] === 0) {
            return [['warn', 'No payments in this period with the current filters.', '']];
        }

        $change = Money::change($c['gpv'], $p['gpv']);
        if ($change !== null) {
            $out[] = [$change >= 0 ? 'ok' : 'warn', 'Payment volume is '.($change >= 0 ? 'up ' : 'down ').number_format(abs($change), 1).'% on the previous period ('.Money::compact($c['gpv']).' against '.Money::compact($p['gpv']).').', ''];
        }

        if ($p['attempts'] && $c['rate'] - $p['rate'] <= -1.0) {
            $out[] = ['bad', 'Success rate fell '.number_format(abs($c['rate'] - $p['rate']), 1).' points to '.number_format($c['rate'], 1).'%.', ''];
        } elseif ($c['rate'] < 95) {
            $out[] = ['warn', 'Success rate is '.number_format($c['rate'], 1).'%, below the 95% a healthy acquirer aims for.', ''];
        }

        if ($d['mix']['channels']) {
            $top = $d['mix']['channels'][0];
            $out[] = ['ok', $top['label'].' carries '.number_format($top['share']).'% of volume.', ''];
        }

        $m = $d['merchants'];
        if ($m['top1'] >= 25) {
            $out[] = ['warn', $m['top1Name'].' alone is '.number_format($m['top1']).'% of volume. Losing them would hurt.', ''];
        } elseif ($m['payingMerchants'] >= 10 && $m['top10'] >= 70) {
            $out[] = ['warn', 'The ten biggest merchants account for '.number_format($m['top10']).'% of volume.', ''];
        }
        if ($m['dormant'] > 0) {
            $out[] = ['warn', number_format($m['dormant']).' approved merchant'.($m['dormant'] === 1 ? ' has' : 's have').' taken no payment in 30 days.', ''];
        }

        if ($c['refundRate'] >= 3) {
            $out[] = ['bad', 'Refunds are '.number_format($c['refundRate'], 1).'% of volume.', ''];
        }
        if ($d['service']['disputes']['open'] > 0) {
            $out[] = ['warn', number_format($d['service']['disputes']['open']).' customer dispute'.($d['service']['disputes']['open'] === 1 ? ' is' : 's are').' still open.', 'admin.disputes.index'];
        }
        if ($d['team']['sla']['overdue'] > 0) {
            $out[] = ['bad', number_format($d['team']['sla']['overdue']).' application'.($d['team']['sla']['overdue'] === 1 ? ' is' : 's are').' past the '.$d['team']['sla']['hours'].'-hour onboarding SLA.', 'admin.merchants.index'];
        }

        return $out;
    }
}
