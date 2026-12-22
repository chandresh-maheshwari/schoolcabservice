@php
    $lastPage = max(1, (int) ceil($total / $perPage));
    $first = $total ? ($page - 1) * $perPage + 1 : 0;
    $pageUrl = fn ($number) => route($logRoute, $routeParams + $filters + ['per_page' => $perPage, 'page' => $number]);
    // Match the seven pagination slots used by the module DataTables.
    $start = $lastPage <= 7 || $page <= 4 ? 1 : min($page - 1, $lastPage - 4);
    $end = $lastPage <= 7 || $page >= $lastPage - 3 ? $lastPage : max(5, $page + 1);
@endphp
<div class="dataTables_wrapper logs-pagination">
    <div class="bottom">
        <form class="dataTables_length" method="get" action="{{ route($logRoute, $routeParams) }}">
            @foreach ($filters as $key => $value)
                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
            @endforeach
            <select name="per_page" class="dt-length-select-compact select2-no-init" aria-label="Entries per page" data-select2-off="true" onchange="this.form.submit()">
                @foreach ($pageSizes as $size)
                    <option value="{{ $size }}" @selected($size === $perPage)>{{ $size }}</option>
                @endforeach
            </select>
        </form>
        <div class="dataTables_info" role="status">Showing {{ $first }} to {{ min($page * $perPage, $total) }} of {{ $total }} entries</div>
        <nav class="dataTables_paginate paging_simple_numbers" aria-label="Log pages">
            @if ($page > 1)
                <a class="paginate_button previous" href="{{ $pageUrl($page - 1) }}">Previous</a>
            @else
                <span class="paginate_button previous disabled" aria-disabled="true">Previous</span>
            @endif
            <span class="logs-page-numbers">
            @if ($start > 1)
                <a class="paginate_button" href="{{ $pageUrl(1) }}">1</a>
                @if ($start > 2)<span class="ellipsis">…</span>@endif
            @endif
            @for ($number = $start; $number <= $end; $number++)
                @if ($number === $page)
                    <span class="paginate_button current" aria-current="page">{{ $number }}</span>
                @else
                    <a class="paginate_button" href="{{ $pageUrl($number) }}">{{ $number }}</a>
                @endif
            @endfor
            @if ($end < $lastPage)
                @if ($end < $lastPage - 1)<span class="ellipsis">…</span>@endif
                <a class="paginate_button" href="{{ $pageUrl($lastPage) }}">{{ $lastPage }}</a>
            @endif
            </span>
            @if ($page < $lastPage)
                <a class="paginate_button next" href="{{ $pageUrl($page + 1) }}">Next</a>
            @else
                <span class="paginate_button next disabled" aria-disabled="true">Next</span>
            @endif
        </nav>
    </div>
</div>
