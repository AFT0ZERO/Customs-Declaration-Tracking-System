@props(['label', 'sortKey'])
@php
    $isAsc = request('sort') === $sortKey && request('direction') === 'asc';
    $isDesc = request('sort') === $sortKey && request('direction') === 'desc';
@endphp
<th @if($isAsc) aria-sort="ascending" @elseif($isDesc) aria-sort="descending" @endif>
    <span class="th-sort">
        {{ $label }}
        <span class="sort-group">
            <a href="{{ request()->fullUrlWithQuery(['sort' => $sortKey, 'direction' => 'asc']) }}"
                class="sort-btn {{ $isAsc ? 'active' : '' }}" title="ترتيب تصاعدي" aria-label="ترتيب {{ $label }} تصاعدياً">
                <i class="bi bi-arrow-up"></i>
            </a>
            <a href="{{ request()->fullUrlWithQuery(['sort' => $sortKey, 'direction' => 'desc']) }}"
                class="sort-btn {{ $isDesc ? 'active' : '' }}" title="ترتيب تنازلي" aria-label="ترتيب {{ $label }} تنازلياً">
                <i class="bi bi-arrow-down"></i>
            </a>
        </span>
    </span>
</th>
