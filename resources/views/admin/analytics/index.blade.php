@extends('layouts.app')
@section('title', 'Analytics')
@section('content')
@php
    $m = fn ($v) => \App\Support\Money::compact((float) $v);
    $pct = fn ($v, $d = 1) => number_format((float) $v, $d).'%';
    $filtered = $filters['channel'] || $filters['mcc'] || $filters['city'];
    $rateVals = array_filter(array_merge($trend['rate']['cur'], $trend['rate']['prev']), fn ($v) => $v > 0);
    $rateMin = $rateVals ? max(0, floor(min($rateVals) / 5) * 5 - 5) : 0;
    $by = ['day' => 'day', 'week' => 'week', 'month' => 'month'][$period['gran']];
    $share = fn (array $rows) => array_map(fn ($r) => ['label' => $r['label'], 'text' => $m($r['gpv']).' · '.$pct($r['share'], 0), 'pct' => $r['share']], $rows);
    $sourceRows = $share($mix['sources']);
    $categoryRows = $share($mix['categories']);
    $cityRows = $share($mix['cities']);
    $funnelRows = array_map(fn ($r) => ['label' => $r['label'], 'text' => number_format($r['n']).' · '.$pct($r['pct'], 0), 'pct' => $r['pct']], $merchants['funnel']);
@endphp

<div class="head">
    <div><h1>Business analytics</h1>
        <p>{{ $period['label'] }} · {{ $period['days'] }} day{{ $period['days'] === 1 ? '' : 's' }}, shown by {{ $by }} · compared with {{ $period['prevFrom']->format('j M') }} to {{ $period['prevTo']->format('j M Y') }}</p></div>
    <div class="row"><a class="btn ghost" href="{{ route('admin.analytics.export', $query) }}">Export CSV</a><button class="btn ghost" onclick="window.print()">Print</button></div>
</div>

<div class="card">
    <form class="filters" method="get" id="an-filters">
        <div><label for="range">Period</label><select id="range" name="range">@foreach ($ranges as $k => $label)<option value="{{ $k }}" @selected($period['range'] === $k)>{{ $label }}</option>@endforeach</select></div>
        <div><label for="from">From</label><input id="from" type="date" name="from" value="{{ $period['from']->toDateString() }}" onchange="document.getElementById('range').value='custom'"></div>
        <div><label for="to">To</label><input id="to" type="date" name="to" value="{{ $period['to']->toDateString() }}" onchange="document.getElementById('range').value='custom'"></div>
        <div><label for="channel">Channel</label><select id="channel" name="channel"><option value="">All</option>@foreach ($channelOptions as $k => $v)<option value="{{ $k }}" @selected($filters['channel'] === $k)>{{ $v }}</option>@endforeach</select></div>
        <div><label for="mcc">Category</label><select id="mcc" name="mcc"><option value="">All</option>@foreach ($categoryOptions as $k => $v)<option value="{{ $k }}" @selected($filters['mcc'] === (string) $k)>{{ $v }}</option>@endforeach</select></div>
        <div><label for="city">City</label><select id="city" name="city"><option value="">All</option>@foreach ($cityOptions as $c)<option value="{{ $c }}" @selected($filters['city'] === $c)>{{ $c }}</option>@endforeach</select></div>
        <button class="btn">Apply</button>
        @if ($filtered || $period['range'] !== '30d')<a class="btn ghost" href="{{ route('admin.analytics.index') }}">Reset</a>@endif
    </form>
    <p class="small muted" style="margin:10px 0 0">Channel, category and city filters apply to payment, merchant-volume and customer figures. The team and partner sections always describe the whole period.</p>
</div>

<nav class="an-nav" aria-label="Sections">
    @foreach (['overview' => 'Overview', 'trends' => 'Trends', 'mix' => 'Payment mix', 'merchants' => 'Merchants', 'customers' => 'Customers', 'service' => 'Risk & service', 'team' => 'Team', 'partners' => 'Partners', 'timing' => 'When people pay'] as $id => $label)<a href="#{{ $id }}">{{ $label }}</a>@endforeach
</nav>

<h2 class="an-sec" id="overview" style="margin-top:0">What stands out</h2>
<div class="card">
    <ul class="insights">
        @foreach ($insights as [$tone, $text, $link])
            <li><span class="dot {{ $tone === 'ok' ? '' : $tone }}"></span><span>{{ $text }} @if ($link)<a href="{{ route($link) }}" class="small">Open</a>@endif</span></li>
        @endforeach
    </ul>
</div>

<div class="kpi-grid">
    @foreach ($kpis as $k)
        <div class="kpi">
            @if ($k['spark'])<span class="spark">{!! \App\Support\Charts::spark($k['spark']) !!}</span>@endif
            <span class="l">{{ $k['label'] }}</span><b>{{ $k['value'] }}</b>
            <small class="{{ $k['delta'][1] }}">{{ $k['delta'][0] }}</small><small>{{ $k['hint'] }}</small>
        </div>
    @endforeach
</div>

<h2 class="an-sec" id="trends">Trends <small>solid is this period, dashed is the previous period</small></h2>
<div class="grid g2">
    <div class="card"><h2>Payment volume</h2>
        <div class="legend-inline"><span><i></i>This period</span><span><i class="p"></i>Previous</span></div>
        {!! \App\Support\Charts::line($trend['labels'], [['name' => 'Previous', 'values' => $trend['gpv']['prev'], 'class' => 'ch-prev'], ['name' => 'This period', 'values' => $trend['gpv']['cur'], 'class' => 'ch-cur', 'area' => true]], ['fmt' => $m, 'title' => 'Payment volume over time']) !!}
    </div>
    <div class="card"><h2>Net revenue (MDR after refunds)</h2>
        <div class="legend-inline"><span><i></i>This period</span><span><i class="p"></i>Previous</span></div>
        {!! \App\Support\Charts::line($trend['labels'], [['name' => 'Previous', 'values' => $trend['revenue']['prev'], 'class' => 'ch-prev'], ['name' => 'This period', 'values' => $trend['revenue']['cur'], 'class' => 'ch-cur', 'area' => true]], ['fmt' => $m, 'title' => 'Net revenue over time']) !!}
    </div>
    <div class="card"><h2>Success rate</h2>
        <div class="legend-inline"><span><i></i>This period</span><span><i class="p"></i>Previous</span></div>
        {!! \App\Support\Charts::line($trend['labels'], [['name' => 'Previous', 'values' => $trend['rate']['prev'], 'class' => 'ch-prev'], ['name' => 'This period', 'values' => $trend['rate']['cur'], 'class' => 'ch-cur']], ['fmt' => fn ($v) => number_format($v, 1).'%', 'min' => $rateMin, 'max' => 100, 'title' => 'Success rate over time']) !!}
    </div>
    <div class="card"><h2>Successful payments</h2>
        <div class="legend-inline"><span><i></i>This period</span><span><i class="p"></i>Previous</span></div>
        {!! \App\Support\Charts::line($trend['labels'], [['name' => 'Previous', 'values' => $trend['ok']['prev'], 'class' => 'ch-prev'], ['name' => 'This period', 'values' => $trend['ok']['cur'], 'class' => 'ch-cur', 'area' => true]], ['fmt' => fn ($v) => number_format($v), 'title' => 'Successful payments over time']) !!}
    </div>
</div>

<h2 class="an-sec" id="mix">Payment mix</h2>
<div class="grid g2">
    <div class="card"><h2>By channel</h2>
        @if ($mix['channels'])
        <div class="donut-wrap">
            {!! \App\Support\Charts::donut(array_map(fn ($c) => ['label' => $c['label'], 'value' => $c['gpv']], $mix['channels']), $m($mix['gpvTotal']), 'Volume by channel') !!}
            <ul class="legend">@foreach ($mix['channels'] as $i => $c)<li><i style="background:{{ \App\Support\Charts::color($i) }}"></i><span>{{ $c['label'] }}</span><span class="spacer"></span><b>{{ $pct($c['share'], 0) }}</b></li>@endforeach</ul>
        </div>
        <div class="tw" style="margin-top:12px"><table>
            <thead><tr><th>Channel</th><th class="num">Volume</th><th class="num">Payments</th><th class="num">Success</th><th class="num">Avg ticket</th></tr></thead>
            <tbody>@foreach ($mix['channels'] as $c)<tr><td>{{ $c['label'] }}</td><td class="num">{{ $m($c['gpv']) }}</td><td class="num">{{ number_format($c['ok']) }}</td><td class="num">{{ $pct($c['rate']) }}</td><td class="num">৳{{ number_format($c['avg']) }}</td></tr>@endforeach</tbody>
        </table></div>
        @else <div class="empty">No payments in this period.</div> @endif
    </div>
    <div class="card"><h2>Where payments come from</h2>
        <x-hbars :rows="$sourceRows" />
        <p class="small muted" style="margin-bottom:0">A payment on a partner-created QR counts as <b>Partner API QR</b>; otherwise a payment made in the customer portal counts as <b>Customer portal</b>; the rest arrive through the PSP or switch.</p>
    </div>
    <div class="card"><h2>By merchant category</h2>
        <x-hbars :rows="$categoryRows" />
    </div>
    <div class="card"><h2>By city</h2>
        <x-hbars :rows="$cityRows" />
    </div>
</div>

<h2 class="an-sec" id="merchants">Merchants</h2>
<div class="grid g2">
    <div class="card"><h2>Onboarding funnel <small class="muted" style="font-weight:400">applications created in this period</small></h2>
        <x-hbars :rows="$funnelRows" />
        <p class="small muted" style="margin-bottom:0">{{ number_format($merchants['viaDashboard']) }} lodged by officers and staff, {{ number_format($merchants['selfRegistered']) }} self-registered. {{ number_format($merchants['rejected']) }} rejected.</p>
    </div>
    <div class="card"><h2>Concentration</h2>
        <div class="statgrid" style="margin-bottom:12px">
            <div><span>Largest merchant</span><b>{{ $pct($merchants['top1'], 0) }}</b><small>{{ $merchants['top1Name'] ?? '—' }}</small></div>
            <div><span>Top 10 together</span><b>{{ $pct($merchants['top10'], 0) }}</b><small>of {{ $m($mix['gpvTotal']) }}</small></div>
            <div><span>Merchants for 80% of volume</span><b>{{ number_format($merchants['payingMerchants'] ? $merchants['pareto'] : 0) }}</b><small>of {{ number_format($merchants['payingMerchants']) }} paying</small></div>
        </div>
        <div class="tw"><table>
            <thead><tr><th>Merchant</th><th>City</th><th class="num">Volume</th><th class="num">Share</th></tr></thead>
            <tbody>@forelse ($merchants['top'] as $r)<tr><td><a href="{{ route('admin.merchants.show', $r['id']) }}">{{ $r['name'] }}</a></td><td>{{ $r['city'] }}</td><td class="num">{{ $m($r['gpv']) }}</td><td class="num">{{ $pct($r['share'], 1) }}</td></tr>
                @empty<tr><td colspan="4" class="empty">No payments in this period.</td></tr>@endforelse</tbody>
        </table></div>
    </div>
    <div class="card"><h2>Retention by first-payment month <small class="muted" style="font-weight:400">share of each cohort still taking payments</small></h2>
        <table class="cohort">
            <thead><tr><th>Cohort</th><th>Merchants</th>@foreach ($merchants['cohorts']['offsets'] as $o)<th>{{ $o === 0 ? 'Month 0' : '+'.$o }}</th>@endforeach</tr></thead>
            <tbody>@foreach ($merchants['cohorts']['rows'] as $row)
                <tr><td>{{ $row['label'] }}</td><td class="n">{{ $row['size'] }}</td>
                    @foreach ($merchants['cohorts']['offsets'] as $o)
                        @php $v = $row['cells'][$o] ?? null; @endphp
                        @if ($v === null) <td class="n">·</td>
                        @else <td title="{{ $v }}% of {{ $row['size'] }} merchants" style="background: rgba(0,107,78,{{ round(0.08 + $v / 100 * 0.82, 2) }});color: {{ $v >= 55 ? '#fff' : 'var(--text)' }}">{{ $v }}%</td> @endif
                    @endforeach</tr>
            @endforeach</tbody>
        </table>
        <p class="small muted" style="margin-bottom:0">Always the last six calendar months, whatever period is selected.</p>
    </div>
    <div class="card"><h2>Dormant merchants</h2>
        <div class="statgrid">
            <div><span>No payment in 30 days</span><b>{{ number_format($merchants['dormant']) }}</b><small>approved merchants</small></div>
            <div><span>Never took a payment</span><b>{{ number_format($merchants['neverPaid']) }}</b><small>approved merchants</small></div>
        </div>
        <p class="small muted" style="margin-bottom:0">These are the first calls for an acquiring officer: help them start, or find out why they stopped.</p>
    </div>
</div>

<h2 class="an-sec" id="customers">Customers <small>people who pay through the customer portal</small></h2>
<div class="card"><div class="statgrid">
    @php [$cd, $ct] = \App\Support\Money::delta(\App\Support\Money::change($customers['active'], $customers['prevActive']), '%', 'vs previous period'); @endphp
    <div><span>Active customers</span><b>{{ number_format($customers['active']) }}</b><small class="{{ $ct === 'up' ? 'up' : '' }}">{{ $cd }}</small></div>
    <div><span>New customers (first payment)</span><b>{{ number_format($customers['new']) }}</b><small>{{ number_format($customers['signups']) }} sign-ups in the period</small></div>
    <div><span>Repeat rate</span><b>{{ $pct($customers['repeatRate']) }}</b><small>paid at least twice</small></div>
    <div><span>Payments per customer</span><b>{{ number_format($customers['perPayer'], 1) }}</b><small>{{ number_format($customers['payments']) }} payments</small></div>
    <div><span>Spend per customer</span><b>৳{{ number_format($customers['spendPerPayer']) }}</b><small>{{ number_format($customers['total']) }} customers in total</small></div>
</div>
<p class="small muted" style="margin:12px 0 0">Payments that arrive through the PSP or switch carry no customer identity, so they are not counted here.</p></div>

<h2 class="an-sec" id="service">Risk &amp; service</h2>
<div class="grid g2">
    <div class="card"><h2>Refunds and disputes</h2><div class="statgrid">
        <div><span>Refund rate</span><b>{{ $pct($cur['refundRate'], 2) }}</b><small>{{ $m($cur['refundAmount']) }} refunded</small></div>
        <div><span>Refund decision time</span><b>{{ $service['refundDecisionHours'] !== null ? $service['refundDecisionHours'].' h' : '—' }}</b><small>{{ number_format($service['refundsOpen']) }} waiting now</small></div>
        <div><span>Disputes opened</span><b>{{ number_format($service['disputes']['opened']) }}</b><small>{{ $service['disputes']['rate'] === null ? 'no customer payments' : $pct($service['disputes']['rate'], 2).' of customer payments' }}</small></div>
        <div><span>Dispute resolution time</span><b>{{ $service['disputes']['resolveHours'] !== null ? $service['disputes']['resolveHours'].' h' : '—' }}</b><small>{{ number_format($service['disputes']['open']) }} open now</small></div>
    </div></div>
    <div class="card"><h2>Settlement</h2><div class="statgrid">
        <div><span>Paid out in period</span><b>{{ $m($service['settlements']['paidNet']) }}</b><small>{{ number_format($service['settlements']['paidCount']) }} batches</small></div>
        <div><span>Payout lag</span><b>{{ $service['settlements']['lagDays'] !== null ? $service['settlements']['lagDays'].' d' : '—' }}</b><small>last payment in a batch to payout</small></div>
        <div><span>Owed to merchants now</span><b>{{ $m($service['settlements']['payable']) }}</b><small>collected, not yet paid out</small></div>
        <div><span>Waiting on accounts</span><b>{{ number_format($service['settlements']['awaitingApproval']) }}</b><small>{{ number_format($service['settlements']['held']) }} on hold</small></div>
    </div></div>
</div>

<h2 class="an-sec" id="team">Team</h2>
<div class="grid g2">
    <div class="card"><h2>Acquiring officers</h2>
        <div class="tw"><table>
            <thead><tr><th>Officer</th><th class="num">Applications</th><th class="num">Approved</th><th class="num">Rate</th><th class="num">QR codes</th><th class="num">Their volume</th></tr></thead>
            <tbody>@forelse ($team['officers'] as $o)<tr><td>{{ $o['name'] }}<div class="sub mono">{{ $o['employee'] }}</div></td><td class="num">{{ $o['applications'] }}</td><td class="num">{{ $o['approvals'] }}</td><td class="num">{{ $o['rate'] }}%</td><td class="num">{{ $o['qr'] }}</td><td class="num">{{ $m($o['gpv']) }}</td></tr>
                @empty<tr><td colspan="6" class="empty">No acquiring officers yet.</td></tr>@endforelse</tbody>
        </table></div></div>
    <div class="card"><h2>Onboarding decisions</h2><div class="statgrid">
        <div><span>Average time to decision</span><b>{{ $team['sla']['avgHours'] !== null ? $team['sla']['avgHours'].' h' : '—' }}</b><small>{{ number_format($team['sla']['decided']) }} decided</small></div>
        <div><span>Within the {{ $team['sla']['hours'] }}-hour SLA</span><b>{{ $team['sla']['withinPct'] !== null ? $team['sla']['withinPct'].'%' : '—' }}</b><small>of decisions</small></div>
        <div><span>In the queue now</span><b>{{ number_format($team['sla']['queue']) }}</b><small>{{ number_format($team['sla']['overdue']) }} past SLA</small></div>
    </div></div>
</div>

<h2 class="an-sec" id="partners">Partners</h2>
<div class="card"><div class="tw"><table>
    <thead><tr><th>Partner</th><th class="num">QR codes created</th><th class="num">Paid</th><th class="num">Volume</th><th class="num">Webhooks delivered</th></tr></thead>
    <tbody>@forelse ($partners as $r)<tr><td>{{ $r['name'] }} @unless ($r['active'])<span class="badge b-disabled">Revoked</span>@endunless</td><td class="num">{{ number_format($r['qr']) }}</td><td class="num">{{ number_format($r['paid']) }}</td><td class="num">{{ $m($r['gpv']) }}</td>
        <td class="num">{{ $r['webhooks'] ? number_format($r['webhookOk']).' of '.number_format($r['webhooks']).' ('.round($r['webhookOk'] / $r['webhooks'] * 100).'%)' : '—' }}</td></tr>
        @empty<tr><td colspan="5" class="empty">No API clients yet.</td></tr>@endforelse</tbody>
</table></div></div>

<h2 class="an-sec" id="timing">When people pay <small>successful payments by weekday and hour{{ $heat['peak'] ? ' · busiest: '.$heat['peak'] : '' }}</small></h2>
<div class="card">
    @if ($heat['max'] > 0)
    <div class="heat" role="img" aria-label="Payments by weekday and hour">
        <div class="hl"></div>@for ($h = 0; $h < 24; $h++)<div class="hh">{{ $h % 3 === 0 ? $h : '' }}</div>@endfor
        @foreach ($heat['days'] as $dow => $label)
            <div class="hl">{{ $label }}</div>
            @for ($h = 0; $h < 24; $h++)
                @php $cell = $heat['cells'][$dow][$h] ?? null; @endphp
                <div title="{{ $label }} {{ str_pad((string) $h, 2, '0', STR_PAD_LEFT) }}:00: {{ $cell ? number_format($cell['n']).' payments, '.$m($cell['gpv']) : 'no payments' }}"
                    style="background: {{ $cell ? 'rgba(0,107,78,'.round(0.1 + $cell['n'] / $heat['max'] * 0.85, 2).')' : '#F1F4F2' }}"></div>
            @endfor
        @endforeach
    </div>
    <p class="small muted" style="margin:10px 0 0">Times are in the system timezone ({{ config('app.timezone') }}). Set <span class="mono">APP_TIMEZONE=Asia/Dhaka</span> to read them in Bangladesh time.</p>
    @else <div class="empty">No payments in this period.</div> @endif
</div>
@endsection
