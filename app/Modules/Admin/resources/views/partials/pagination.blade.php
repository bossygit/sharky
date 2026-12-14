@if ($paginator->hasPages())
    <nav class="pager" aria-label="Pagination">
        <span class="muted">{{ $paginator->firstItem() }} à {{ $paginator->lastItem() }} sur {{ $paginator->total() }}</span>
        <ul>
            <li>
                @if ($paginator->onFirstPage())
                    <span data-page aria-disabled="true">Précédent</span>
                @else
                    <a href="{{ $paginator->previousPageUrl() }}" rel="prev">Précédent</a>
                @endif
            </li>
            @foreach ($elements as $element)
                @if (is_string($element))
                    <li><span data-page aria-disabled="true">{{ $element }}</span></li>
                @else
                    @foreach ($element as $page => $url)
                        <li>
                            @if ($page === $paginator->currentPage())
                                <span data-page aria-current="page">{{ $page }}</span>
                            @else
                                <a href="{{ $url }}" aria-label="Page {{ $page }}">{{ $page }}</a>
                            @endif
                        </li>
                    @endforeach
                @endif
            @endforeach
            <li>
                @if ($paginator->hasMorePages())
                    <a href="{{ $paginator->nextPageUrl() }}" rel="next">Suivant</a>
                @else
                    <span data-page aria-disabled="true">Suivant</span>
                @endif
            </li>
        </ul>
    </nav>
@endif
