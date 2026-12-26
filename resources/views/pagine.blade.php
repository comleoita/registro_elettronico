@if ($paginator->hasPages())
    <nav class="pagination-wrapper justify-content-center" aria-label="Pagine">
        <ul class="pagination">
            <li @class(['page-item', 'disabled' => $paginator->onFirstPage()])><a class="page-link text" href="{{ $paginator->previousPageUrl() ?? '#' }}" rel="prev">Precedente</a></li>
            <li class="page-item active"><span class="page-link" aria-current="page">{{ $paginator->currentPage() }}@if (method_exists($paginator, 'lastPage')) di {{ $paginator->lastPage() }}@endif</span></li>
            <li @class(['page-item', 'disabled' => ! $paginator->hasMorePages()])><a class="page-link text" href="{{ $paginator->nextPageUrl() ?? '#' }}" rel="next">Successiva</a></li>
        </ul>
    </nav>
@endif
