@if ($paginator->hasPages())
    <nav class="pagination-wrapper justify-content-center" aria-label="Pagine">
        <ul class="pagination">
            <li @class(['page-item', 'disabled' => $paginator->onFirstPage()])>@if ($x = $paginator->previousPageUrl())<a class="page-link text" href="{{ $x }}" rel="prev">Precedente</a>@else<span class="page-link text" aria-disabled="true">Precedente</span>@endif</li>
            <li class="page-item active"><span class="page-link" aria-current="page">{{ $paginator->currentPage() }}@if (method_exists($paginator, 'lastPage')) di {{ $paginator->lastPage() }}@endif</span></li>
            <li @class(['page-item', 'disabled' => ! $paginator->hasMorePages()])>@if ($x = $paginator->nextPageUrl())<a class="page-link text" href="{{ $x }}" rel="next">Successiva</a>@else<span class="page-link text" aria-disabled="true">Successiva</span>@endif</li>
        </ul>
    </nav>
@endif
