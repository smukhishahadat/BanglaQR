@props(['status'])
<span class="badge b-{{ $status }}">{{ ucfirst(str_replace('_', ' ', $status)) }}</span>
