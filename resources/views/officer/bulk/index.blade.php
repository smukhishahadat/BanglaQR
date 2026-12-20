@extends('layouts.app')
@section('title', 'Bulk upload')
@section('content')
@php $result = session('bulk_result'); @endphp
<div class="head"><div><h1>Bulk upload</h1><p>Create many draft applications from a CSV file.</p></div><a class="btn ghost" href="{{ route('officer.applications.bulk.template') }}">Download template</a></div>

@if ($result)
<div class="card">
    <h2>{{ count($result['created']) }} created, {{ count($result['skipped']) }} skipped</h2>
    @if ($result['created'])
        <div class="flash warn"><b>Copy these passwords now.</b> They are shown once and are not stored anywhere you can read them again. Give each merchant their login securely.</div>
        <div class="tw"><table><thead><tr><th>Application</th><th>Merchant</th><th>Login email</th><th>Password</th></tr></thead>
            <tbody>@foreach ($result['created'] as $c)<tr><td class="mono"><a href="{{ route('officer.onboarding.show', $c['id']) }}">{{ $c['app'] }}</a></td><td>{{ $c['name'] }}</td><td>{{ $c['email'] }}</td><td class="mono">{{ $c['password'] }}</td></tr>@endforeach</tbody></table></div>
    @endif
    @if ($result['skipped'])
        <h3 style="margin:16px 0 6px">Skipped rows</h3>
        @foreach ($result['skipped'] as $s)<div class="small" style="padding:4px 0">Line {{ $s['line'] }}{{ $s['name'] ? ' ('.$s['name'].')' : '' }}: {{ $s['reason'] }}</div>@endforeach
    @endif
</div>
@endif

<div class="card" style="max-width:640px">
    <form method="post" action="{{ route('officer.applications.bulk.store') }}" enctype="multipart/form-data">@csrf
        <div class="f"><label for="file">CSV file</label><input id="file" name="file" type="file" accept=".csv,text/csv" required>
            <div class="hint">Columns: {{ implode(', ', $columns) }}. Up to {{ $max }} rows. Business name, category code (MCC), owner name, phone and email are required.</div></div>
        <button class="btn">Upload</button>
    </form>
    <p class="small muted" style="margin-bottom:0">Each row becomes a draft in <a href="{{ route('officer.onboarding.index') }}">My merchants</a>. Collect documents and record the field check before you submit it to the manager.</p>
</div>
@endsection
