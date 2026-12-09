@if ($paginator->hasPages())
    <nav class="crm-pagination" role="navigation" aria-label="Navigasi halaman">
        <div class="pagination-controls">
            @if ($paginator->onFirstPage())
                <span class="pagination-link" aria-disabled="true" aria-label="Halaman sebelumnya">‹</span>
            @else
                <a class="pagination-link" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Halaman sebelumnya">‹</a>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="pagination-ellipsis" aria-hidden="true">{{ $element }}</span>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span class="pagination-link" aria-current="page" aria-label="Halaman {{ $page }}">{{ $page }}</span>
                        @else
                            <a class="pagination-link" href="{{ $url }}" aria-label="Ke halaman {{ $page }}">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a class="pagination-link" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Halaman berikutnya">›</a>
            @else
                <span class="pagination-link" aria-disabled="true" aria-label="Halaman berikutnya">›</span>
            @endif
        </div>
    </nav>
@endif
