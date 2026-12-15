@php $dispute = $t->disputes->first(fn ($d) => $d->isActive()); @endphp
@if ($dispute) <span class="badge b-requested">Dispute open</span> @else <x-badge :status="$t->status" /> @endif
