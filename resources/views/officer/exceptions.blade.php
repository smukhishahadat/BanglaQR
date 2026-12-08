@extends('layouts.app')
@section('title', 'Exceptions')
@section('content')
<div class="head">
    <div><h1>Exceptions</h1><p>Merchants and payments that need a second look. Suspend from the merchant page if activity looks abusive.</p></div>
    <div class="row">
        @foreach ([7, 14, 30] as $d)
            <a class="btn sm {{ $days === $d ? '' : 'ghost' }}" href="{{ route('officer.exceptions.index', ['days' => $d]) }}">{{ $d }} days</a>
        @endforeach
    </div>
</div>
@include('officer.partials.exceptions')
<p class="muted small">Thresholds live in <span class="mono">config/bangla_qr.php</span> under <span class="mono">risk</span>.</p>
@endsection
