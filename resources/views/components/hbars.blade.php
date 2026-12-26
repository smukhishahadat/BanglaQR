@props(['rows', 'empty' => 'Nothing to show for this period.'])
@forelse ($rows as $i => $r)
    <div class="hbar">
        <div class="hbar-h"><span>{{ $r['label'] }}</span><b>{{ $r['text'] }}</b></div>
        <div class="track" style="display:block"><i style="width: {{ max(0, min(100, $r['pct'])) }}%;background: {{ $r['color'] ?? \App\Support\Charts::color($i) }}"></i></div>
        @isset($r['sub'])<div class="sub">{{ $r['sub'] }}</div>@endisset
    </div>
@empty
    <div class="empty">{{ $empty }}</div>
@endforelse
