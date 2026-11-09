@if ($paginator->hasPages())
    <nav class="flex items-center justify-between gap-3 text-sm" aria-label="Pagination">
        <p class="text-neutral-500">Showing {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} of {{ $paginator->total() }}</p>
        <div class="flex gap-2">
            @if ($paginator->onFirstPage())
                <span class="ksg-btn-secondary pointer-events-none opacity-50">Previous</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" class="ksg-btn-secondary" rel="prev">Previous</a>
            @endif
            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" class="ksg-btn-secondary" rel="next">Next</a>
            @else
                <span class="ksg-btn-secondary pointer-events-none opacity-50">Next</span>
            @endif
        </div>
    </nav>
@endif
