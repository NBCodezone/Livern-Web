{{-- Previous / next links for a paginated list. Needs $page (LengthAwarePaginator). --}}
@if($page->hasPages())
    <nav style="display:flex;justify-content:space-between;align-items:center;margin-top:16px" aria-label="Pages">
        @if($page->onFirstPage())<span></span>@else<a class="button small secondary" href="{{ $page->previousPageUrl() }}">← Newer</a>@endif
        <span class="muted" style="font-size:13px">Page {{ $page->currentPage() }} of {{ $page->lastPage() }}</span>
        @if($page->hasMorePages())<a class="button small secondary" href="{{ $page->nextPageUrl() }}">Older →</a>@else<span></span>@endif
    </nav>
@endif
