@if ($paginator->hasPages())
    <nav class="pager" aria-label="Pagination">
        <a class="btn ghost sm" href="{{ $paginator->previousPageUrl() ?? '#' }}" @if($paginator->onFirstPage()) aria-disabled="true" @endif>Previous</a>
        @if (method_exists($paginator, 'lastPage'))
            <span>Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }} &middot; {{ number_format($paginator->total()) }} records</span>
        @else
            <span>Page {{ $paginator->currentPage() }}</span>
        @endif
        <a class="btn ghost sm" href="{{ $paginator->nextPageUrl() ?? '#' }}" @if(! $paginator->hasMorePages()) aria-disabled="true" @endif>Next</a>
    </nav>
@endif
