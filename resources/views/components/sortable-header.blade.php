@props([
    'column',
    'title' => null,
    'align' => 'left',
    'defaultDirection' => 'asc',
    'isDefault' => false,
])

@php
    $currentSort = request('sort');
    $currentDirection = strtolower(request('direction', ''));
    $isActive = $currentSort === $column || (!$currentSort && $isDefault);
    $effectiveDirection = $isActive ? ($currentDirection ?: $defaultDirection) : null;
    $nextDirection = $isActive ? ($effectiveDirection === 'asc' ? 'desc' : 'asc') : $defaultDirection;
    $url = request()->fullUrlWithQuery(['sort' => $column, 'direction' => $nextDirection, 'page' => 1]);
@endphp

<th style="padding:12px 16px; font-weight:600; font-size:11px; text-transform:uppercase; letter-spacing:0.05em; white-space:nowrap; text-align:{{ $align }}; color:{{ $isActive ? 'var(--text-main)' : 'var(--text-muted)' }}; user-select:none;">
    <a href="{{ $url }}" style="display:inline-flex; align-items:center; justify-content:{{ $align === 'right' ? 'flex-end' : ($align === 'center' ? 'center' : 'flex-start') }}; gap:5px; color:inherit; text-decoration:none; cursor:pointer;" onmouseover="this.style.color='var(--text-main)'" onmouseout="this.style.color='{{ $isActive ? 'var(--text-main)' : 'var(--text-muted)' }}'" title="Sort by {{ $title ?? $slot }}">
        <span>{{ $title ?? $slot }}</span>
        <span style="display:inline-flex; align-items:center; justify-content:center; width:12px; height:12px; opacity:{{ $isActive ? '1' : '0.4' }}; color:{{ $isActive ? 'var(--accent)' : 'inherit' }}">
            @if ($isActive && $effectiveDirection === 'asc')
                <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <polyline points="18 15 12 9 6 15"></polyline>
                </svg>
            @elseif ($isActive && $effectiveDirection === 'desc')
                <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <polyline points="6 9 12 15 18 9"></polyline>
                </svg>
            @else
                <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M7 15l5 5 5-5M7 9l5-5 5 5"/>
                </svg>
            @endif
        </span>
    </a>
</th>
