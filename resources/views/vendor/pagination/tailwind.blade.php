@php
    $pageBase = 'inline-flex h-10 min-w-10 items-center justify-center rounded-full border px-3 text-sm font-bold transition focus-visible:ring-2 focus-visible:ring-rose-400';
    $pageIdle = 'border-rose-200 bg-surface text-slate-700 hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700';
    $pageDisabled = 'cursor-not-allowed border-slate-200 bg-slate-50 text-slate-400';
@endphp

@if ($paginator->hasPages())
    <nav class="flex flex-col items-center justify-between gap-3 sm:flex-row" role="navigation" aria-label="{{ __('Pagination Navigation') }}">
        <p class="text-sm font-medium text-slate-600">
            {!! __('Showing') !!}
            @if ($paginator->firstItem())
                <span class="font-bold text-slate-900">{{ $paginator->firstItem() }}</span>
                {!! __('to') !!}
                <span class="font-bold text-slate-900">{{ $paginator->lastItem() }}</span>
            @else
                {{ $paginator->count() }}
            @endif
            {!! __('of') !!}
            <span class="font-bold text-slate-900">{{ $paginator->total() }}</span>
            {!! __('results') !!}
        </p>

        <div class="flex flex-wrap items-center justify-center gap-1.5">
            @if ($paginator->onFirstPage())
                <span class="{{ $pageBase }} {{ $pageDisabled }}" aria-disabled="true" aria-label="{{ __('pagination.previous') }}">&lsaquo;</span>
            @else
                <a class="{{ $pageBase }} {{ $pageIdle }}" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="{{ __('pagination.previous') }}">&lsaquo;</a>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="px-1 text-sm font-bold text-slate-400" aria-disabled="true">{{ $element }}</span>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span class="{{ $pageBase }} border-rose-600 bg-rose-600 text-white shadow-card" aria-current="page">{{ $page }}</span>
                        @else
                            <a class="{{ $pageBase }} {{ $pageIdle }}" href="{{ $url }}" aria-label="{{ __('Go to page :page', ['page' => $page]) }}">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a class="{{ $pageBase }} {{ $pageIdle }}" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="{{ __('pagination.next') }}">&rsaquo;</a>
            @else
                <span class="{{ $pageBase }} {{ $pageDisabled }}" aria-disabled="true" aria-label="{{ __('pagination.next') }}">&rsaquo;</span>
            @endif
        </div>
    </nav>
@endif
