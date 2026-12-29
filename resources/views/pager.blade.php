@if($paginator->hasPages() || $paginator->currentPage()>1)
    @php
        $page=$paginator->currentPage();
        $full=$paginator instanceof Illuminate\Contracts\Pagination\LengthAwarePaginator;
        $last=$full?$paginator->lastPage():null;
        $start=max(1,min($page-1,($last??$page)-2));
    @endphp
    <nav class="list-pager" aria-label="{{ __('Page navigation') }} · {{ $paginator->getPageName() }}">
        <span class="small text-body-secondary">
            @if(!$paginator->count()){{ __('No results') }}
            @elseif($full){{ number_format($paginator->firstItem()) }}–{{ number_format($paginator->lastItem()) }} {{ __('of') }} {{ number_format($paginator->total()) }}
            @else{{ __('Page') }} {{ $page }}@endif
        </span>
        <div>
            @if($paginator->onFirstPage())<span aria-disabled="true">‹</span>
            @else<a rel="prev" aria-label="{{ __('Previous page') }}" href="{{ $paginator->previousPageUrl() }}">‹</a>@endif
            @if($full)
                @foreach(array_unique([1,...range($start,min($start+2,$last)),$last]) as $number)
                    @if($number===$page)<span aria-current="page">{{ $page }}</span>
                    @else<a aria-label="{{ __('Page') }} {{ $number }}" href="{{ $paginator->url($number) }}">{{ $number }}</a>@endif
                @endforeach
            @elseif($page>2)<a href="{{ $paginator->url(1) }}">{{ __('First') }}</a>@endif
            @if($paginator->hasMorePages())<a rel="next" aria-label="{{ __('Next page') }}" href="{{ $paginator->nextPageUrl() }}">›</a>
            @else<span aria-disabled="true">›</span>@endif
        </div>
    </nav>
@endif
